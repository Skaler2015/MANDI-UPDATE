# Deploying MandiUpdate

A production checklist for Hostinger (or any Apache + PHP 8.2 + MySQL 8 host).
Work top to bottom; `php bin/security_check.php` verifies most of it for you at
the end.

---

## 1. Upload

Put the project **outside** `public_html`, e.g. `/home/uXXXX/mandiupdate`, then
point the domain's document root at `mandiupdate/public`
(hPanel → Websites → Manage → Advanced → *Change website root*).

Only `public/` is then reachable over HTTP. `.env`, `app/`, `config/`,
`database/`, `bin/` and `storage/` — including database dumps — sit above the
web root where no request can reach them.

If the host will not let you move the document root, upload into `public_html`
anyway: the root `.htaccess` rewrites into `public/` and denies the sensitive
directories. Moving the root is still the better option; the security check
flags the fallback.

## 2. Configure

```bash
cp .env.example .env
chmod 640 .env          # never world-readable on shared hosting
```

Fill in at least:

| Key | Notes |
|---|---|
| `APP_ENV` | `production` — this is also what turns page caching on |
| `APP_DEBUG` | `false`, always, in production |
| `APP_URL` | `https://your-domain` — sitemaps and canonicals are built from it |
| `DB_*` | database created in hPanel → Databases |
| `MANDI_API_KEY` | from data.gov.in |
| `APP_KEY`, `CRON_SECRET` | `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"` |
| `SESSION_SECURE_COOKIE` | `true` once HTTPS works |
| `IMPORT_FREQUENCY_MINUTES` | must match the cron schedule below |

## 3. Permissions

```bash
chmod 750 storage storage/logs storage/cache
mkdir -p storage/backups && chmod 750 storage/backups
```

If PHP runs as a different user than your SSH account, use `775` instead. Only
`storage/` needs to be writable; everything else can stay read-only.

## 4. Schema and first admin

```bash
php bin/migrate.php --status     # review what will be applied
php bin/migrate.php
php bin/create_admin.php "Your Name" you@example.com
```

The password is typed at a prompt, never passed as an argument, so it stays out
of shell history and `ps`.

## 5. Verify the API before enabling cron

```bash
php bin/api_test.php --limit=5 --probe --report=storage/api-tests/report.md
```

Read the report, confirm the field names it discovered, and pin them in
`config/api.php` (`field_map`). Until that mapping resolves, the importer
**refuses to write anything** — which is the intended behaviour, not a fault.

Also confirm on the resource's data.gov.in page that its licence permits your
intended use, including advertising. Save the licence URL in the admin SEO page
if you want it asserted in structured data; leave it blank otherwise.

## 6. First import

```bash
php cron/import_mandi_prices.php --max=200 --dry-run   # decide, write nothing
php cron/import_mandi_prices.php --max=2000            # a real, bounded first run
php cron/import_mandi_prices.php                       # then the full feed
```

Check `/admin/?page=imports` for the run, and `/admin/?page=api-health` for
response times and failures.

The API answers any one query with at most 10,000 rows (`offset + limit` cannot
pass that), so the full run walks the feed and then re-asks it state by state —
each query starting again at offset 0 — until it has everything. Rows already
stored are recognised by their record hash and counted as skipped, so a full run
reports a large `skipped` figure by design. `--no-partition` imports only the
first 10,000 rows; `MANDI_API_MAX_PAGES` caps requests for the whole run.

## 6b. Hindi names

```bash
php bin/seed_hindi_names.php
```

Fills Hindi names for states and ~120 common crops. Mandi and district names are
added from the admin panel (**नाम**) as you confirm their local spellings —
they are not machine-transliterated, because a mandi shown under the wrong name
misleads exactly like a wrong price. Anything without a Hindi name keeps the
English the feed published; URLs are always built from the English name, so
filling one in never moves a page.

## 7. Cron jobs

hPanel → Advanced → Cron Jobs → *Create new cron job* → Custom:

```
# hourly import (must match IMPORT_FREQUENCY_MINUTES)
0 * * * * /usr/bin/php /home/uXXXX/mandiupdate/cron/import_mandi_prices.php >> /home/uXXXX/mandiupdate/storage/logs/cron.log 2>&1

# nightly backup, 02:30 server time, keeping the last 7
30 2 * * * /usr/bin/php /home/uXXXX/mandiupdate/bin/backup_database.php >> /home/uXXXX/mandiupdate/storage/logs/backup.log 2>&1
```

No CLI cron on your plan? Use the HTTP trigger from an external scheduler, with
the secret in a header so it stays out of access logs:

```bash
curl -H "X-Cron-Token: $CRON_SECRET" https://your-domain/cron/import-mandi-prices.php
```

Never schedule tighter than 15 minutes. The importer additionally refuses to run
before its interval has elapsed, and an `flock` lock prevents overlapping runs.

## 8. HTTPS

Enable the free SSL certificate in hPanel. `public/.htaccess` already redirects
HTTP to HTTPS, and the application sends HSTS once it sees a secure request.
Set `SESSION_SECURE_COOKIE=true` at the same time.

## 9. Performance notes

Already handled in code and config:

* full-page cache (`PAGE_CACHE_TTL`, production only), flushed automatically on
  every import that writes data;
* `ETag` / `Last-Modified` on cacheable pages, so repeat visits get a 304;
* asset URLs stamped with the file's mtime and served `immutable` for a year;
* gzip via `mod_deflate`; MySQL indexes matched to the query shapes in
  `PriceQueryRepository`; pagination everywhere; no external API call is ever
  made during a visitor request.

Worth doing on the host:

* enable OPcache (hPanel → Advanced → PHP Configuration) — the single biggest
  win for a no-framework PHP app;
* PHP 8.2 or newer;
* if the site grows past a few million price rows, review the slow query log
  before adding further indexes: every index costs write time on each import.

Current page weight: roughly 20 KB of HTML (≈3 KB gzipped) plus 12 KB CSS and
2 KB JS, both cached for a year after the first visit. There are no web fonts,
no framework and no chart library — the price chart is server-rendered SVG.

## 10. Security check

```bash
php bin/security_check.php
```

Exit code `0` means clear, `1` warnings, `2` failures to fix before going
public. It checks debug flags, secret strength, `.env` permissions, writable
storage, whether application directories sit under the document root, schema
state and whether an admin account exists.

### What the application does for you

* PDO prepared statements everywhere, with emulation off.
* CSRF tokens on every admin POST, compared with `hash_equals`.
* Login throttling per IP **and** per email, with lockout.
* Sessions: `HttpOnly`, `SameSite=Lax`, `Secure` over HTTPS, strict mode, id
  regenerated on login, idle timeout.
* Output escaped at every point of use; markup stripped from feed values before
  storage as well.
* The API key is never in `$_ENV`/`getenv()`, never rendered client-side, and is
  masked in logs and admin screens.
* A Content-Security-Policy built from what is actually configured: with no
  analytics or ad IDs set it is strict (`'self'` plus a per-request nonce);
  each provider adds only its own hosts. AdSense is the one case that forces
  `'unsafe-inline'`, because its tag injects inline script it does not nonce —
  if that trade-off matters more to you than ad revenue, leave AdSense unset.

### What remains yours

* Keep off-site copies of the backups; a dump that only exists on the server is
  not a backup.
* Rotate `CRON_SECRET` and the API key if either is ever exposed.
* Keep PHP and MySQL patched — on shared hosting that means keeping the PHP
  version selector current.

## 11. Backups and restore

Automatic (cron above) and manual (`/admin/?page=system` → *Backup Database*).
Backups are gzipped SQL in `storage/backups/`, pruned to the newest 7.

On hosts where `exec()` is disabled — most shared plans — the dump is produced
in PHP over PDO, streaming each table with keyset pagination so a large
`mandi_prices` cannot exhaust the memory limit.

Restore:

```bash
gunzip < storage/backups/mandiupdate-20260819-023000.sql.gz | mysql -u USER -p DATABASE
```

Also enable Hostinger's own database backups (hPanel → Files → Backups) and
check the retention period — on shared plans it is often shorter than expected.

## 12. Post-deploy checks

- [ ] `https://your-domain/` shows real prices with a data date
- [ ] `https://your-domain/robots.txt` names your domain in the `Sitemap:` line
- [ ] `https://your-domain/sitemap.xml` lists the section sitemaps
- [ ] a mandi page, a crop page and search all work
- [ ] `/admin/` requires login and is `noindex`
- [ ] `https://your-domain/.env` returns 403 or 404 — never file contents
- [ ] `php bin/security_check.php` exits 0
- [ ] Search Console: submit `https://your-domain/sitemap.xml`
