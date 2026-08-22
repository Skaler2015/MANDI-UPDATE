# MandiUpdate — Phase 1 report

Date: 2026-08-19
Scope: the eleven tasks listed under §62 "First task for the AI developer" in the
project brief. The full frontend was deliberately **not** started, per §62.11.

---

## Headline

Everything that does not depend on a live API response is built, tested and
committed. The one item that could not be completed is the live API request
itself — **outbound access to data.gov.in is blocked in the environment this
code was written in** — so no field name, filter behaviour or response shape is
claimed as verified anywhere in this repository.

The verification is one command away on any host that can reach the endpoint:

```bash
php bin/api_test.php --limit=5 --probe --report=storage/api-tests/report.md
```

---

## 1. Environment inspection

| | |
|---|---|
| Repository | empty (no commits, no files) on branch `claude/mandiupdate-mandi-bhav-portal-jjkyo9` |
| PHP | 8.4.19 CLI, with `curl`, `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, `intl`, `json` |
| MySQL | **not installed** in this environment — schema is written but has not been executed against a live MySQL server |
| Network | egress proxied; `api.data.gov.in` and `data.gov.in` both denied |

## 2–4. Structure, schema, secure configuration

Built as described in `README.md`:

* project structure per brief §51, adapted so that **only `public/` is
  web-exposed** — the admin front controller lives at `public/admin/index.php`
  while application code, config, `.env` and `storage/` sit above the document
  root. A root `.htaccess` is a safety net for hosts pointed at the project root.
* MySQL schema in `database/migrations/` (7 files, applied by `php bin/migrate.php`):
  `users`, `states`, `districts`, `markets`, `commodities`, `mandi_prices`,
  `import_logs`, `import_record_errors`, `api_health_checks`, `api_settings`,
  `seo_pages`, `site_settings`, `price_edit_logs`.
  Indexes follow §45, including the composite
  `(market_id, commodity_id, price_date)` that serves the heaviest read path.
* API key handling per §54: read from `.env` into an in-process store — never
  into `$_ENV`, `$_SERVER` or `getenv()` — never rendered client-side, and masked
  by `Redactor` in logs, admin screens and saved samples. `.env` is git-ignored
  and denied by both `.htaccess` files. There is a test asserting the key cannot
  appear in a displayed URL.

### One deliberate schema decision

The duplicate key of §17 (date + state + district + market + commodity + variety
+ grade) is stored as `record_hash CHAR(40) UNIQUE` — sha1 of those seven values
after case/punctuation folding. A composite `UNIQUE` over the raw varchars would
exceed InnoDB's key-length limit under `utf8mb4`, and folding is what makes
`"SIKAR"`, `"Sikar"` and `"sikar"` one record instead of three. The taxonomy
tables use the same folding via `name_key`.

## 5–10. The live API test — blocked, not skipped

The request was attempted. Evidence, from `php bin/api_test.php --limit=3`:

```
Endpoint      : https://api.data.gov.in/resource/9ef84628-d588-465a-a308-a864a34d0070
Status        : FAILED
HTTP          : 0
Attempts      : 2
Duration      : 1702 ms
URL           : …?api-key=***REDACTED***&format=json&limit=3&offset=0
Error         : cURL error 56: CONNECT tunnel failed, response 403
```

The egress proxy records the denial for both `api.data.gov.in:443` and
`data.gov.in:443` (`gateway answered 403 to CONNECT — policy denial`). This is an
environment restriction, not a code fault; the same binary produced a clean,
logged failure with the key redacted, retried once, and exited without breaking
anything — which is the §41 behaviour the brief asks for.

**Therefore, and in line with §52 and §61, this repository asserts nothing about:**

* the exact field names in the records;
* whether the arrival quantity is present, and in what unit;
* whether `filters[state]` or `filters[state.keyword]` is honoured;
* the envelope's exact key set, or whether `total` is returned;
* whether the resource still responds to this resource id at all.

### How the code copes without those answers

Rather than hard-code a guess, field resolution is **discovery-driven**
(`app/Services/DataGov/FieldMap.php`):

* each canonical field carries a list of *candidate* spellings, compared after
  canonicalisation (lowercase, punctuation stripped, `_x0020_` decoded), so
  `modal_price`, `Modal_Price` and `Modal_x0020_Price` all resolve identically;
* whatever does not match is **reported, not guessed** — the report names the
  unmatched canonical fields, the unrecognised response keys, and any
  near-matches for a human to check;
* a missing *required* field makes the mapping unusable, and the API test exits
  `2` — the importer must not run;
* once a real response confirms the mapping, it is pinned in `config/api.php`,
  after which discovery is bypassed and an upstream rename becomes a loud error.

`config/api.php` ships with `'field_map' => []` — empty on purpose.

The same applies to filters: `filter_field_variants` lists the spellings to
*probe*, and `--probe` reports which one the API actually honours. A filter that
is silently ignored still returns records, so the probe also checks that the
returned values match what was asked for before calling it effective.

## 11. What the API test will produce

`php bin/api_test.php --probe --report=…` (and the admin page at
`/admin/?page=api-test`, admin-only, `noindex`) prints, from the real response:

1. request outcome — HTTP status, attempts, response time, redacted URL;
2. envelope top-level keys, `total`/`count`/`limit`/`offset`/`status`/`message`,
   and any field definitions the envelope declares;
3. **every field name present across the returned records**;
4. the canonical mapping, unmatched fields, ambiguities and suggestions, plus a
   ready-to-paste `field_map` snippet;
5. the first record verbatim;
6. normalisation results, with each rejected record and its reasons;
7. a dry-run insert preview — would-insert / would-update / would-skip counts and
   the taxonomy rows a real run would create — **writing nothing**;
8. filter behaviour per spelling for state, district, market and commodity.

It also writes the whole thing as Markdown, which is the artefact §62.10 asks
for: the API response structure as it actually came back.

---

## What was verified here, and how

`php tests/run_tests.php` — **47 assertions, all passing**, with no network and
no MySQL (HTTP replayed through a fake transport, persistence on in-memory
SQLite):

* **normalisation** — whitespace/casing folding, `NA`/`-`/`Other` treated as
  missing, Devanagari left untouched, `₹`/`Rs`/comma stripping, several date
  layouts, future and pre-2000 dates rejected, `min > max` kept but flagged,
  missing required values rejected *with the raw record attached* for the error
  log (§18: nothing is discarded silently);
* **field discovery** — snake_case, Title_Case and `_x0020_` spellings resolve;
  missing required fields are reported rather than guessed; a pinned mapping wins;
* **response parsing** — envelope, bare array, XML-instead-of-JSON, and an error
  envelope whose keys and message are surfaced;
* **client behaviour** — a 500 is retried then succeeds; a 401 is *not* retried
  (a rejected key will not be retried into a rate limit); timeouts retry to the
  configured ceiling; failures are values, never exceptions; pagination stops on
  a short page and cannot exceed the page ceiling;
* **secret redaction** — registered secrets and unknown `api-key=` parameters are
  both masked, and the displayed URL never contains the key;
* **duplicate rules (§17)** — first import inserts; re-import writes nothing; a
  differently-cased duplicate still matches; a changed price updates in place
  without adding a row; a `null` from the feed does not erase a stored value; a
  manually edited row is never overwritten by the feed (§44); taxonomy rows are
  reused; a dry run writes nothing.

Also exercised end-to-end against a replayed response: the admin templates,
the API test service, the markdown report writer, and the dry-run preview — with
an assertion that the API key appears in none of the rendered output.

The public page and the admin panel were smoke-tested over HTTP (`php -S`):
`/` returns 200 in setup mode, `/admin/` returns 503 with a clear "configure the
database" message rather than a stack trace or a blank page, and no PHP notices
are emitted.

**Not verified:** the MySQL DDL has not been executed (no MySQL server in this
environment). It is written for MySQL 8 / InnoDB / `utf8mb4`; run
`php bin/migrate.php --pretend` to review it, then `php bin/migrate.php`, before
trusting it on production data.

---

## Recommended next steps

1. On a host with network access, run the API test and read the report.
2. Pin the confirmed `field_map` in `config/api.php`.
3. Check the resource's licence/terms on data.gov.in for advertising-supported
   use (§2) — this has not been checked, since the site was unreachable.
4. Then Phase 3: the cron importer, written against confirmed field names, using
   the already-tested `PricePersister`, `ImportLogRepository` and
   `ApiHealthRepository`.
5. Then Phase 4 onward: public pages, SEO, history and charts, search.

## Open questions for the product owner

* **Arrival quantity unit.** The feed does not label it in the record. The
  column exists (`mandi_prices.arrival`) with a separate `arrival_unit` that
  stays `NULL` until the unit is confirmed from the source documentation —
  displaying an unlabelled quantity as "quintal" would be a fabrication.
* **Hindi names.** `name_hi` columns exist on states/districts/markets/
  commodities, but the feed publishes English names. Populating them needs a
  curated translation list, not machine transliteration, if the UI is to show
  Hindi mandi and crop names.
* **Historical depth.** The resource publishes *current* daily prices. History
  therefore accumulates from the day the importer starts running; the 6-month and
  1-year views in §13 will be empty until enough time has passed, unless a
  historical dataset is sourced separately.
