# MandiUpdate

**आज का मंडी भाव, हर मंडी की अपडेट** — an automated Indian mandi (agricultural
market) price portal built on plain PHP 8.2+ and MySQL 8, deployable on ordinary
shared hosting (Hostinger) with no Docker, Node.js or Composer step.

Price data comes from the Government of India open data platform
[data.gov.in](https://data.gov.in), resource
`9ef84628-d588-465a-a308-a864a34d0070` (*Current Daily Price of Various
Commodities from Various Markets*). Nothing is entered by hand, and no price is
ever invented — if the feed has not delivered data, the site says so.

---

## Current status — Phase 1 complete, API verification pending

Development follows the phase plan in the project brief.

| Phase | Scope | State |
|---|---|---|
| 1 | Project structure, database schema, secure API config, admin login | **done** |
| 2 | API connection, API test tooling, importer, normalisation | **done and verified against the live API** |
| 3 | Cron, duplicate protection, import logs, error handling | **done** |
| 4 | Home / state / district / mandi / commodity pages, search | **done** |
| 5 | Sitemaps, robots.txt, schema.org structured data, admin SEO controls | **done** |
| 6 | Price history, trend chart, search, filters | **done** |
| 7 | Caching, performance tuning, security audit, backups, deployment | **done** |

### ✅ The API is verified (2026-08-22)

A live request to data.gov.in now succeeds, and the field mapping in
`config/api.php` is pinned to what the response actually contained:

```
state, district, market, commodity, variety, grade,
arrival_date, min_price, max_price, modal_price
```

Resource id: `9ef84268-d588-465a-a308-a864a43d0070` — *Current Daily Price of
Various Commodities from Various Markets (Mandi)*, Department of Agriculture and
Farmers Welfare (DMI). The id quoted in the original brief
(`9ef84628-…-a864a34d0070`) has two transposed digit pairs and answers
"Meta not found"; the one above is the working id.

Two things the feed does **not** carry, confirmed rather than assumed:

* **`arrival` (आवक)** — no arrival quantity in either mandi dataset. The column
  is therefore hidden unless a row actually has a value, and no unit is claimed.
* **`source_record_id`** — absent, so rows are identified by their logical key.

A sibling dataset, `35985678-0d79-46b4-9ed6-6f13308a1d24` (*Variety-wise Daily
Market Prices Data of Commodity*), holds the same data under Title_Case field
names (`State`, `Min_Price`, …) and starts from 2014. Field discovery handles
that spelling too, so it can be swapped in via `MANDI_RESOURCE_ID` without a
code change.

Verify any deployment for yourself with:

```bash
php bin/api_test.php --limit=5 --probe
php bin/find_resource.php mandi          # if an id ever stops working
```

Still outstanding: confirm the resource's licence terms on data.gov.in for
advertising-supported use, and save the licence URL in the admin SEO page if you
want it asserted in structured data.

## What the site does

**Public pages** (all rendered from MySQL — the government API is never touched
by a visitor request):

| Path | Page |
|---|---|
| `/` | today's prices, state and crop shortcuts, search |
| `/mandi-bhav/` | every mandi's latest prices, paginated (20/50/100) |
| `/states/`, `/commodities/` | directory pages so every mandi and crop is reachable by crawling |
| `/rajasthan/` | one state: districts, popular mandis, popular crops, latest prices |
| `/rajasthan/sikar/` | one district: its mandis and latest prices |
| `/rajasthan/sikar/sikar-mandi/` | one mandi: today's prices per crop, available dates, nearby mandis |
| `/rajasthan/sikar/sikar-mandi/mustard/` | one crop in one mandi: today, day-on-day change, history over 7/15/30/90/180/365 days |
| `/commodity/mustard/` | one crop across every mandi that reports it |
| `/search/?q=` | mandi / district / state / crop search, with type-ahead via `/api/suggest` |
| `/about-us/`, `/contact/`, `/privacy-policy/`, `/terms-and-conditions/`, `/disclaimer/`, `/data-source/` | trust and legal pages |

**SEO** (Phase 5): every page carries a unique title, meta description,
canonical URL, Open Graph and Twitter tags, and breadcrumbs. Structured data is
deliberately conservative — `WebSite` + `SearchAction` on the homepage,
`BreadcrumbList` where breadcrumbs are shown, and `Dataset` on price pages,
with their real date and area coverage. No `Product`, `Offer`, `AggregateRating`
or `Article` is ever emitted, and `license` appears only once an administrator
has confirmed and saved the source licence URL.

`/sitemap.xml` is a generated index over `/sitemaps/states.xml`,
`districts`, `mandis`, `commodities`, `prices` (chunked at 20,000 URLs) and
`static`. Only entities that actually carry price data are listed, and mandi +
crop pages are limited to pairs seen in the last 120 days — no millions of empty
URLs. Output is cached on disk and the cache is dropped automatically whenever
an import writes new prices. `/robots.txt` is generated too, so its `Sitemap:`
line always carries the deployment's real domain.

Titles come from editable templates (`{market} मंडी भाव आज` and friends), and
any single page's title, description or index status can be overridden by path
from the admin panel.

**Price history** (Phase 6): each mandi + crop page shows the day-on-day change,
a trend chart, and a table over 7 / 15 / 30 / 90 / 180 / 365 days. The chart is
inline SVG rendered on the server — no charting library, no JavaScript, nothing
from a CDN — so it appears with the first paint, works with JS disabled, and
carries the same numbers as the table beneath it. The all-prices listing filters
by state and crop; filtered and paginated views are `noindex` and keep the clean
canonical.

Every price page states **the date of the data it is showing** and never claims
to be live. Where a day's figure averages several varieties, the page says so.
Day-on-day change is labelled तेजी / मंदी / स्थिर and is nothing more than the
arithmetic between two dates — there are no forecasts or trading advice
anywhere on the site.

**Language.** The interface is Hindi throughout — headings, labels, table
columns, dates, the trust pages and the admin panel. The *data* is a different
matter: data.gov.in publishes mandi, district, state and crop names in English,
so those appear in English until a Hindi name is supplied. Each taxonomy table
has a `name_hi` column; where it is filled the site shows it, and where it is
empty the page keeps the name exactly as the feed published it rather than
guessing a transliteration. Search matches both scripts either way, and the
source English name stays visible on the page for identification.

```bash
php bin/seed_hindi_names.php              # states + ~120 common crops
php bin/seed_hindi_names.php --unmatched  # list names still without Hindi
```

Districts and mandis are deliberately not in the seed list — there are thousands
and their Hindi spellings vary locally, so they are typed in from the admin
panel (**नाम**) as they are confirmed. Slugs and URLs are always built from the
English name, so adding a Hindi name never moves a page.

**Admin** (`/admin/`, `noindex`, login required): dashboard, import log with
per-run rejected records, API health monitor, the API test page, Hindi name
editor, and SEO controls (site identity, title templates, verification and analytics IDs,
AdSense client, per-page overrides, sitemap cache).

**Performance** (Phase 7): a full-page cache (production only, flushed
automatically whenever an import writes data), `ETag`/`Last-Modified` so repeat
visits get a 304, asset URLs stamped with the file's mtime and served
`immutable` for a year, and gzip. A page is about 20 KB of HTML (≈3 KB gzipped)
plus 12 KB CSS and 2 KB JS — no framework, no web fonts, no chart library.

## Requirements

* PHP **8.2+** with `pdo_mysql`, `curl`, `mbstring`, `json`, `openssl`
* MySQL **8.0+** (or MariaDB 10.6+)
* Apache with `mod_rewrite` (Hostinger default), or Nginx with equivalent rules
* An API key from <https://data.gov.in> (free registration)

No Composer, no Node.js, no build step. Upload and run.

---

## Installation

```bash
git clone https://github.com/Skaler2015/MANDI-UPDATE.git mandiupdate
cd mandiupdate

cp .env.example .env
```

Edit `.env` and fill in at least:

```env
APP_URL=https://your-domain.tld
DB_DATABASE=…
DB_USERNAME=…
DB_PASSWORD=…
MANDI_API_KEY=…          # from data.gov.in
APP_KEY=…                # php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
CRON_SECRET=…            # same generator
```

Then create the schema and the first admin user:

```bash
php bin/migrate.php            # apply migrations
php bin/migrate.php --status   # show what is applied / pending

# No shell on your host? Import database/schema.sql in phpMyAdmin instead —
# it creates every table and records the migrations as applied.

php bin/create_admin.php "Your Name" you@example.com
```

The password is typed at the prompt (never passed as an argument, so it stays
out of shell history and `ps`), and must be at least 12 characters.

### Verify the API before anything else

```bash
php bin/api_test.php --limit=5 --probe --report=storage/api-tests/report.md
```

The same thing is available in the browser at **`/admin/?page=api-test`** for
logged-in admins only. Both report:

1. HTTP status, attempts, response time, and the request URL **with the key redacted**;
2. the response envelope's top-level keys and any field definitions it declares;
3. **the exact field names present in the records**;
4. how those names map onto the application's canonical fields, plus anything unmatched;
5. the first record verbatim;
6. normalisation results, including every rejected record and why;
7. a **dry-run database preview** — what would be inserted, updated or skipped as a duplicate (nothing is written);
8. which filter spelling the API actually honours (`filters[state]` vs `filters[state.keyword]`).

Exit codes: `0` success, `1` the request failed, `2` the request succeeded but a
required field could not be mapped.

Once the mapping is confirmed, pin it in `config/api.php`:

```php
'field_map' => [
    'state'       => 'state',        // use the values the report printed,
    'modal_price' => 'modal_price',  // not these placeholders
    // …
],
```

Pinning turns a silent upstream rename into a loud error instead of a guess.

---

## Deploying on Hostinger

Full checklist: [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) — or in Hindi,
[`docs/DEPLOYMENT-hi.md`](docs/DEPLOYMENT-hi.md), which also covers hosting
plans without SSH (phpMyAdmin import + one-off cron jobs). In short:

1. **Upload** the project *outside* `public_html`, e.g. to `/home/uXXXX/mandiupdate`.
2. **Point the domain's document root at `public/`**
   (hPanel → Websites → Manage → Advanced → *Change website root* → `mandiupdate/public`).
   Only `public/` is then reachable over HTTP; `.env`, `app/`, `config/` and
   `storage/` sit above the web root.
3. If the host will not let you move the document root, upload the project into
   `public_html` anyway — the root `.htaccess` rewrites requests into `public/`
   and denies `.env`, `app/`, `config/`, `storage/`, `bin/` and `database/`.
   Moving the root is still the better option.
4. **Permissions**: `storage/` must be writable by PHP (`chmod 750`, or `775` if
   PHP runs as a different user). Everything else can be read-only.
5. **PHP version**: set 8.2 or newer in hPanel → Advanced → PHP Configuration.
6. **HTTPS**: enable the free SSL certificate; `public/.htaccess` already forces
   HTTPS, and `SESSION_SECURE_COOKIE=true` requires it.

### Cron

hPanel → Advanced → Cron Jobs → *Create new cron job*, "Custom" schedule:

```
# hourly, on the hour — the default cadence
0 * * * * /usr/bin/php /home/uXXXX/mandiupdate/cron/import_mandi_prices.php >> /home/uXXXX/mandiupdate/storage/logs/cron.log 2>&1
```

Other supported cadences (`IMPORT_FREQUENCY_MINUTES` in `.env` must match):

| Frequency | Cron expression |
|---|---|
| 15 minutes | `*/15 * * * *` |
| 30 minutes | `*/30 * * * *` |
| hourly (default) | `0 * * * *` |
| 2 hours | `0 */2 * * *` |
| 6 hours | `0 */6 * * *` |
| once daily, 06:00 IST | `0 6 * * *` |

Do not schedule tighter than 15 minutes: this is a shared government endpoint,
and the client already throttles, retries with exponential backoff and caps
pagination.

If CLI cron is unavailable, use the token-protected web endpoint instead —
prefer the header form so the secret stays out of access logs:

```bash
curl -H "X-Cron-Token: $CRON_SECRET" https://mandiupdate.in/cron/import-mandi-prices.php
```

It is rate-limited per IP, refuses requests without the secret, honours the same
single-run lock and frequency guard as the CLI, and returns the run summary as
JSON.

Two guards stop a mis-set schedule from hammering the government endpoint: an
`flock` lock that refuses overlapping runs, and a frequency guard that skips a
run that is not yet due (`--force` overrides it).

### The 10,000-row query limit

The endpoint is served from Elasticsearch, and it will not answer a request
whose `offset + limit` passes 10,000. With the default page size of 1,000 that
makes the tenth page the last one any single query can reach — a request for
offset 10000 comes back as HTTP 200 carrying *"Result window is too large"*
instead of records.

That caps one query, not the dataset. When a walk is cut short the importer
re-asks the feed one state at a time, and one district at a time inside a state
that is still too large; each query starts again at offset 0. The state names
come from the feed itself — the values seen while walking, plus the states
already in the database — so a spelling only data.gov.in uses is kept rather
than guessed at. Rows a later query has already stored are recognised by their
record hash and counted as skipped, so the overlap costs nothing but the
request.

`MANDI_API_MAX_PAGES` is the ceiling on requests for the whole run, split
queries included; the run stops there and says in the log what it did not reach.
`--no-partition` turns the splitting off and imports only the first 10,000 rows.

---

## Backups

From the admin panel: **System → Backup Database**. From the shell or cron:

```bash
php bin/backup_database.php              # keeps the newest 7
php bin/backup_database.php --keep=14
php bin/backup_database.php --list
```

Backups are gzipped SQL in `storage/backups/` — above the document root,
git-ignored, and given a deny-all `.htaccess` of their own. On hosts where
`exec()` is disabled (most shared plans) the dump is produced in PHP over PDO,
streaming each table with keyset pagination so a large `mandi_prices` cannot
exhaust the memory limit; where `mysqldump` is available it is used instead.

Keep off-site copies as well — a dump that only exists on the server it came
from is not a backup.

Hostinger also provides automatic backups: hPanel → Files → Backups → *Database
backups*. Enable them and check the retention period; on shared plans it is
often shorter than you expect.

Restore:

```bash
gunzip < storage/backups/mandiupdate-2026-08-19.sql.gz | mysql -u USER -p DATABASE
```

---

## Security

* **The API key never leaves the server.** It is read from `.env` into an
  in-process store (never `$_ENV`/`getenv()`, so a stray `phpinfo()` cannot leak
  it), never rendered into HTML or JavaScript, and `Redactor` masks it in logs,
  admin output and saved samples — including keys this process has never seen,
  via an `api-key=` pattern rule.
* All SQL goes through PDO prepared statements with emulation disabled.
* Admin sessions: `HttpOnly`, `SameSite=Lax`, `Secure` over HTTPS, strict mode,
  id regenerated on login, idle timeout.
* CSRF tokens on every admin POST, compared with `hash_equals`.
* Login attempts are rate-limited per IP **and** per email, with a lockout window.
* Passwords use `password_hash()` and are transparently rehashed when PHP's
  default algorithm changes.
* Output escaping via `e()` in every template; the admin panel sends a strict
  Content-Security-Policy and `X-Robots-Tag: noindex`.
* `.env` is git-ignored and denied by both `.htaccess` files.

* A Content-Security-Policy built from what is actually configured: with no
  analytics or ad IDs set it is strict — `'self'` plus a per-request nonce for
  the JSON-LD and analytics blocks — and each configured provider adds only its
  own hosts. AdSense is the one case that forces `'unsafe-inline'`, because its
  tag injects inline script it does not nonce.
* Public search and type-ahead are rate-limited per IP; the cron endpoint is
  rate-limited *before* its secret is compared, so it cannot be used to probe
  tokens.
* Third-party IDs entered in the admin panel are pattern-checked before they
  reach a `<script>` tag.

Audit a deployment with:

```bash
php bin/security_check.php
```

It checks debug flags, secret strength, `.env` permissions, writable storage,
whether application directories sit under the document root, schema state and
whether an admin account exists. Exit code `0` clear, `1` warnings, `2` failures
to fix before going public.

Report a security problem privately rather than in a public issue.

---

## Project layout

```
public/              ← the only web-exposed directory (document root)
  index.php            public front controller (routes, sitemaps, robots.txt)
  admin/index.php      admin front controller (login, dashboard, API test)
  assets/css/          app.css (public), admin.css
  cron/                token-protected HTTP import trigger
  .htaccess
app/
  Core/                Env, Config, Database, Session, Csrf, Auth, Logger,
                       Redactor, RateLimiter, Request, View, Http/
  Models/              repositories (users, taxonomy, prices, import logs, health)
  Services/DataGov/    API client, response parser, field discovery,
                       normalisation, API test service + report writers
  Services/Seo/        SEO settings, schema.org builder, sitemap generator
  Services/Chart/      server-rendered SVG price chart
  Services/Maintenance/ database backup (mysqldump or PDO fallback)
  Services/Import/     importer, duplicate-safe persister (dry-run capable), run lock
  Helpers/             Str, Format, template functions
  Views/               admin/ and public/ templates
config/              app.php, database.php, api.php
database/migrations/ MySQL schema, applied in filename order
bin/                 migrate.php, create_admin.php, api_test.php,
                     backup_database.php, security_check.php, seed_hindi_names.php
app/Controllers/     public page controllers (home, state, district, mandi, …)
cron/                import_mandi_prices.php — the scheduled importer
storage/             logs/, cache/, api-tests/, backups/  (git-ignored)
tests/run_tests.php  offline suite — no network, no MySQL
docs/                phase reports, DEPLOYMENT.md
```

## Tests

```bash
php tests/run_tests.php
```

130 assertions covering normalisation, field discovery, response parsing, retry
and pagination behaviour, secret redaction, the duplicate rules, full importer
round trips, URL building, trend arithmetic, structured data, SEO settings and
overrides, sitemap and robots generation, the SVG chart, listing filters, and
page and query caching, rate limiting, database backups, Hindi name handling,
and every public route
— including that markup from the feed can never render, that an invalid URL
segment never reaches a query, that an empty database still renders, and that a
broken one shows a service page instead of a stack trace.

HTTP is replayed through a fake transport and persistence runs on in-memory
SQLite, so the suite needs neither network access nor a database.

Test fixtures are clearly marked synthetic (`TEST-STATE`, `TEST-MANDI`) and
never touch the production database.

## Data source and attribution

Prices are published by the Government of India on
[data.gov.in](https://data.gov.in) and originate from AGMARKNET reporting.
**Before going to production**, confirm the resource's current licence and terms
on its data.gov.in page — particularly for advertising-supported use — and
attribute exactly as the licence requires, no more.

Prices vary by mandi, quality, variety, grade, arrival and trading conditions.
Users must verify important transactions with the relevant mandi.

## Licence

Not yet chosen. Add one before publishing.
