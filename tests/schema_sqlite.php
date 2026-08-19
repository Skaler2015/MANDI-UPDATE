<?php
declare(strict_types=1);

/**
 * Test scaffolding: an in-memory SQLite database whose tables mirror the parts
 * of the MySQL schema the tests exercise. The authoritative schema is
 * database/migrations/*.sql — this file exists so the suite can run anywhere,
 * with no MySQL server.
 */

/**
 * Minimal SQLite mirror of the MySQL schema — test scaffolding only.
 * The authoritative schema is database/migrations/*.sql.
 */
function makeSqliteSchema(): PDO
{
    $pdo = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    foreach ([
        'CREATE TABLE states (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, name_key TEXT, name_hi TEXT, slug TEXT, status INTEGER DEFAULT 1)',
        'CREATE TABLE districts (id INTEGER PRIMARY KEY AUTOINCREMENT, state_id INTEGER, name TEXT, name_key TEXT, name_hi TEXT, slug TEXT, status INTEGER DEFAULT 1)',
        'CREATE TABLE markets (id INTEGER PRIMARY KEY AUTOINCREMENT, state_id INTEGER, district_id INTEGER, name TEXT, name_key TEXT, name_hi TEXT, slug TEXT, status INTEGER DEFAULT 1)',
        'CREATE TABLE commodities (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, name_key TEXT, name_hi TEXT, slug TEXT, status INTEGER DEFAULT 1)',
        'CREATE TABLE mandi_prices (
            id INTEGER PRIMARY KEY AUTOINCREMENT, price_date TEXT, state_id INTEGER, district_id INTEGER,
            market_id INTEGER, commodity_id INTEGER, variety TEXT, grade TEXT, min_price REAL, max_price REAL,
            modal_price REAL, arrival REAL, arrival_unit TEXT, source TEXT, source_record_id TEXT,
            record_hash TEXT UNIQUE, is_manually_edited INTEGER DEFAULT 0, imported_at TEXT,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)',
        'CREATE TABLE import_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT, started_at TEXT, completed_at TEXT, status TEXT,
            trigger_source TEXT, filters TEXT, api_requests INTEGER DEFAULT 0, records_fetched INTEGER DEFAULT 0,
            records_inserted INTEGER DEFAULT 0, records_updated INTEGER DEFAULT 0, records_skipped INTEGER DEFAULT 0,
            records_failed INTEGER DEFAULT 0, duration_ms INTEGER, error_message TEXT)',
        'CREATE TABLE import_record_errors (
            id INTEGER PRIMARY KEY AUTOINCREMENT, import_log_id INTEGER, reason TEXT, raw_record TEXT,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP)',
        'CREATE TABLE site_settings (
            setting_key TEXT PRIMARY KEY, setting_value TEXT, setting_group TEXT DEFAULT \'general\',
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP)',
        'CREATE TABLE seo_pages (
            id INTEGER PRIMARY KEY AUTOINCREMENT, page_type TEXT, entity_id INTEGER, path TEXT UNIQUE,
            title TEXT, meta_description TEXT, canonical_url TEXT, og_image TEXT,
            index_status TEXT DEFAULT \'index\', created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP)',
        'CREATE TABLE api_health_checks (
            id INTEGER PRIMARY KEY AUTOINCREMENT, checked_at TEXT, context TEXT, success INTEGER,
            http_status INTEGER, response_ms INTEGER, records_returned INTEGER, attempts INTEGER,
            error_message TEXT)',
    ] as $sql) {
        $pdo->exec($sql);
    }

    return $pdo;
}
