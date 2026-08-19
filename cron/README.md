# cron/

`import_mandi_prices.php` is the CLI importer. It fetches from data.gov.in,
normalises, de-duplicates and stores prices, writing one row to `import_logs`
per run and one row to `import_record_errors` per rejected record.

```bash
php cron/import_mandi_prices.php                      # normal scheduled run
php cron/import_mandi_prices.php --force              # ignore the frequency guard
php cron/import_mandi_prices.php --state=Rajasthan    # API-side filter
php cron/import_mandi_prices.php --dry-run --max=50   # decide, write nothing
```

Exit codes: `0` success, `1` failed, `2` skipped (not due, or already running).

## Hostinger cron

hPanel → Advanced → Cron Jobs → *Create new cron job* → Custom:

```
0 * * * * /usr/bin/php /home/uXXXX/mandiupdate/cron/import_mandi_prices.php >> /home/uXXXX/mandiupdate/storage/logs/cron.log 2>&1
```

`IMPORT_FREQUENCY_MINUTES` in `.env` must match the cron schedule — the importer
refuses to run again before that interval has elapsed, so a mis-set cron cannot
hammer the government endpoint.

## If CLI cron is unavailable

`public/cron/import-mandi-prices.php` does the same work over HTTP, protected by
`CRON_SECRET`:

```bash
curl -H "X-Cron-Token: $CRON_SECRET" https://mandiupdate.in/cron/import-mandi-prices.php
```

Prefer the header over `?token=` so the secret stays out of access logs. The
endpoint is rate-limited per IP, honours the same single-run lock and frequency
guard, and returns the run summary as JSON.

## Before the first real run

Confirm the API response structure once:

```bash
php bin/api_test.php --limit=5 --probe --report=storage/api-tests/report.md
```

The importer resolves field names from the live response and **aborts before
writing anything** if a required field is missing, so a wrong guess cannot
corrupt the price history. Pinning the confirmed mapping in `config/api.php`
(`field_map`) turns a silent upstream rename into a loud failure.
