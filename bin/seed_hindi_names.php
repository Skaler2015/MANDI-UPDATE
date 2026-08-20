<?php
declare(strict_types=1);

/**
 * Fills in Hindi names for states and commodities from the curated list in
 * database/seeders/hindi_names.php.
 *
 *   php bin/seed_hindi_names.php                 fill blanks only
 *   php bin/seed_hindi_names.php --dry-run       report, change nothing
 *   php bin/seed_hindi_names.php --force         also overwrite existing values
 *   php bin/seed_hindi_names.php --unmatched     list names with no Hindi entry
 *
 * Only names are touched; no price is ever modified. Districts and mandis are
 * not in the list — there are thousands and their spellings vary locally, so
 * they are added from the admin panel as they are confirmed.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script runs on the command line only.\n");
}

require __DIR__ . '/../app/bootstrap.php';

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;
use MandiUpdate\Helpers\Str;

$options = [];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--')) {
        $options[substr($arg, 2)] = true;
    }
}

$dryRun = isset($options['dry-run']);
$force = isset($options['force']);

$db = Database::instance();
if (!$db->isConnected()) {
    fwrite(STDERR, "Database unreachable — check DB_* in .env.\n");
    exit(1);
}

$file = (string) Config::get('app.paths.database') . '/seeders/hindi_names.php';
if (!is_file($file)) {
    fwrite(STDERR, "Name list not found: {$file}\n");
    exit(1);
}

/** @var array<string,array<string,string>> $lists */
$lists = require $file;

$totals = ['updated' => 0, 'skipped' => 0, 'unmatched' => 0];

foreach (['states' => 'states', 'commodities' => 'commodities'] as $listKey => $table) {
    // Fold the list's keys the same way the database folds names, so the file
    // can be written in whatever spelling reads naturally.
    $names = [];
    foreach ($lists[$listKey] ?? [] as $english => $hindi) {
        $names[Str::compareKey((string) $english)] = (string) $hindi;
    }

    $rows = $db->select("SELECT id, name, name_key, name_hi FROM `{$table}` ORDER BY name ASC");
    $updated = 0;
    $skipped = 0;
    $unmatched = [];

    foreach ($rows as $row) {
        $hindi = $names[(string) $row['name_key']] ?? null;

        if ($hindi === null) {
            $unmatched[] = (string) $row['name'];
            continue;
        }

        $current = trim((string) ($row['name_hi'] ?? ''));

        if ($current !== '' && !$force) {
            $skipped++;
            continue;
        }
        if ($current === $hindi) {
            $skipped++;
            continue;
        }

        if (!$dryRun) {
            $db->update($table, ['name_hi' => $hindi], ['id' => (int) $row['id']]);
        }
        $updated++;
    }

    printf(
        "%-12s %4d row(s): %d updated, %d already set, %d without a Hindi name\n",
        $table,
        count($rows),
        $updated,
        $skipped,
        count($unmatched)
    );

    if (isset($options['unmatched']) && $unmatched !== []) {
        foreach ($unmatched as $name) {
            echo "    no Hindi name: {$name}\n";
        }
    }

    $totals['updated'] += $updated;
    $totals['skipped'] += $skipped;
    $totals['unmatched'] += count($unmatched);
}

echo "\n";
echo $dryRun
    ? "Dry run — nothing was written.\n"
    : sprintf("Done: %d name(s) updated.\n", $totals['updated']);

if ($totals['unmatched'] > 0) {
    echo sprintf(
        "%d name(s) have no Hindi entry and will keep showing in English.\n"
        . "Add them in the admin panel (एडमिन → नाम), or extend database/seeders/hindi_names.php.\n",
        $totals['unmatched']
    );
}

// Names feed every page title and listing, so cached pages are now stale.
if (!$dryRun && $totals['updated'] > 0) {
    \MandiUpdate\Core\Cache::flushAll();
    echo "Cached pages cleared.\n";
}
