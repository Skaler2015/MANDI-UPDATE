<?php
declare(strict_types=1);

/**
 * Builds database/schema.sql from the migration files.
 *
 *   php bin/build_schema_sql.php            write the file
 *   php bin/build_schema_sql.php --check    exit 1 if the file is out of date
 *
 * The combined file exists for hosting without shell access: it can be pasted
 * straight into phpMyAdmin. It also pre-populates the `migrations` table, so a
 * later `php bin/migrate.php` sees the migrations as applied and does not try
 * to run them a second time.
 *
 * Never edit database/schema.sql by hand — edit a migration and re-run this.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script runs on the command line only.\n");
}

require __DIR__ . '/../app/bootstrap.php';

use MandiUpdate\Core\Config;

$migrationsDir = (string) Config::get('app.paths.migrations');
$target = (string) Config::get('app.paths.database') . '/schema.sql';

$files = glob($migrationsDir . '/*.sql') ?: [];
sort($files);

if ($files === []) {
    fwrite(STDERR, "No migrations found in {$migrationsDir}\n");
    exit(1);
}

$out = [];
$out[] = '-- MandiUpdate — complete database schema';
$out[] = '--';
$out[] = '-- GENERATED FILE — do not edit by hand.';
$out[] = '-- Rebuild with: php bin/build_schema_sql.php';
$out[] = '--';
$out[] = '-- For hosting without shell access: create an empty database, then import';
$out[] = '-- this file in phpMyAdmin (Import tab, or paste into the SQL tab).';
$out[] = '-- It also records the migrations as applied, so `php bin/migrate.php`';
$out[] = '-- will not try to run them again.';
$out[] = '';
$out[] = 'SET NAMES utf8mb4;';
$out[] = 'SET FOREIGN_KEY_CHECKS = 0;';
$out[] = '';
$out[] = 'CREATE TABLE IF NOT EXISTS `migrations` (';
$out[] = '  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,';
$out[] = '  `migration` VARCHAR(190) NOT NULL,';
$out[] = '  `batch` INT UNSIGNED NOT NULL,';
$out[] = '  `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,';
$out[] = '  PRIMARY KEY (`id`),';
$out[] = '  UNIQUE KEY `uq_migrations_migration` (`migration`)';
$out[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
$out[] = '';

$names = [];
foreach ($files as $file) {
    $name = basename($file);
    $names[] = $name;

    $out[] = '-- ' . str_repeat('-', 70);
    $out[] = '-- ' . $name;
    $out[] = '-- ' . str_repeat('-', 70);
    $out[] = trim((string) file_get_contents($file));
    $out[] = '';
}

$out[] = '-- Record every migration above as applied.';
foreach ($names as $name) {
    $out[] = sprintf(
        "INSERT IGNORE INTO `migrations` (`migration`, `batch`) VALUES ('%s', 1);",
        str_replace("'", "''", $name)
    );
}

$out[] = '';
$out[] = 'SET FOREIGN_KEY_CHECKS = 1;';
$out[] = '';

$sql = implode("\n", $out);

if (in_array('--check', array_slice($argv, 1), true)) {
    $current = is_file($target) ? (string) file_get_contents($target) : '';

    if ($current !== $sql) {
        fwrite(STDERR, "database/schema.sql is out of date. Run: php bin/build_schema_sql.php\n");
        exit(1);
    }

    echo "database/schema.sql is up to date (" . count($names) . " migrations).\n";
    exit(0);
}

file_put_contents($target, $sql);
printf("Wrote %s from %d migration(s), %s.\n", $target, count($names), number_format(strlen($sql)) . ' bytes');
