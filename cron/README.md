# cron/

The automatic importer (`import_mandi_prices.php`) and the token-protected web
endpoint (`import-mandi-prices.php`) are **Phase 3** work.

They are deliberately not present yet. The importer's building blocks are
finished and tested — `DataGovApiClient`, `RecordNormalizer` and
`PricePersister` (duplicate-safe insert/update, dry-run capable) — but an
importer cannot be written responsibly until a real API response has confirmed
the field names and filter behaviour.

Run this first, from a host that can reach `api.data.gov.in`:

```bash
php bin/api_test.php --limit=5 --probe --report=storage/api-tests/report.md
```

When that reports a usable field mapping, pin it in `config/api.php`
(`field_map`) and the importer can be built against confirmed field names.
