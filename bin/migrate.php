<?php
declare(strict_types=1);

/**
 * Migration runner.
 *
 *   php bin/migrate.php            apply pending migrations
 *   php bin/migrate.php --status   list applied / pending
 *   php bin/migrate.php --pretend  print the SQL without executing it
 *
 * Each file in database/migrations is applied once, in filename order, and
 * recorded in the `migrations` table.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script runs on the command line only.');
}

require __DIR__ . '/../app/bootstrap.php';

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;

$args = array_slice($argv, 1);
$status  = in_array('--status', $args, true);
$pretend = in_array('--pretend', $args, true);

$dir = (string) Config::get('app.paths.migrations');
$files = glob($dir . '/*.sql') ?: [];
sort($files);

if ($files === []) {
    fwrite(STDERR, "No migration files found in {$dir}\n");
    exit(1);
}

$db = Database::instance();

if (!$db->isConnected()) {
    fwrite(STDERR, "Cannot connect to the database. Check DB_* in .env.\n");
    fwrite(STDERR, 'Driver said: ' . (string) $db->lastError() . "\n");
    exit(1);
}

$db->run(
    'CREATE TABLE IF NOT EXISTS `migrations` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `migration` VARCHAR(190) NOT NULL,
        `batch` INT UNSIGNED NOT NULL,
        `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_migrations_migration` (`migration`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$applied = array_column($db->select('SELECT migration FROM migrations'), 'migration');
$batch = (int) $db->scalar('SELECT COALESCE(MAX(batch), 0) FROM migrations') + 1;

if ($status) {
    printf("%-50s %s\n", 'MIGRATION', 'STATUS');
    foreach ($files as $file) {
        $name = basename($file);
        printf("%-50s %s\n", $name, in_array($name, $applied, true) ? 'applied' : 'PENDING');
    }
    exit(0);
}

$pending = array_values(array_filter($files, static fn (string $f): bool => !in_array(basename($f), $applied, true)));

if ($pending === []) {
    echo "Nothing to migrate — the database is up to date.\n";
    exit(0);
}

foreach ($pending as $file) {
    $name = basename($file);
    $sql = (string) file_get_contents($file);

    if ($pretend) {
        echo "-- {$name}\n{$sql}\n";
        continue;
    }

    echo "Applying {$name} ... ";

    try {
        foreach (splitStatements($sql) as $statement) {
            $db->pdo()->exec($statement);
        }
        $db->insert('migrations', ['migration' => $name, 'batch' => $batch]);
        echo "ok\n";
    } catch (Throwable $e) {
        echo "FAILED\n";
        fwrite(STDERR, $e->getMessage() . "\n");
        fwrite(STDERR, "Migration stopped. Fix the error and run again; already-applied files are not repeated.\n");
        exit(1);
    }
}

echo $pretend ? "\n(pretend mode — nothing was executed)\n" : "Done.\n";

/**
 * Splits a migration file into statements. Comments are stripped first so a
 * semicolon inside a comment cannot split a statement.
 *
 * @return list<string>
 */
function splitStatements(string $sql): array
{
    $lines = [];
    foreach (preg_split('/\R/', $sql) ?: [] as $line) {
        $trimmed = ltrim($line);
        if (str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
            continue;
        }
        $lines[] = $line;
    }

    $clean = implode("\n", $lines);

    return array_values(array_filter(
        array_map('trim', explode(';', $clean)),
        static fn (string $s): bool => $s !== ''
    ));
}
