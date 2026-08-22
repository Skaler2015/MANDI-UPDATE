<?php
declare(strict_types=1);

/**
 * Database backup (brief §48).
 *
 *   php bin/backup_database.php            create a backup, keep the last 7
 *   php bin/backup_database.php --keep=14  keep the last 14
 *   php bin/backup_database.php --list     list existing backups
 *
 * Hostinger cron (daily at 02:30 IST — 21:00 UTC the previous day):
 *   30 2 * * * /usr/bin/php /home/uXXXX/mandiupdate/bin/backup_database.php >> /home/uXXXX/mandiupdate/storage/logs/backup.log 2>&1
 *
 * Backups are written to storage/backups, which is above the document root and
 * git-ignored. Copy them off the server regularly — a backup that only exists
 * on the machine it came from is not a backup.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script runs on the command line only.\n");
}

require __DIR__ . '/../app/bootstrap.php';

use MandiUpdate\Core\Database;
use MandiUpdate\Helpers\Format;
use MandiUpdate\Services\Maintenance\DatabaseBackup;

$options = [];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--')) {
        $parts = explode('=', substr($arg, 2), 2);
        $options[$parts[0]] = $parts[1] ?? true;
    }
}

$db = Database::instance();
if (!$db->isConnected()) {
    fwrite(STDERR, "Database unreachable — check DB_* in .env.\n");
    exit(1);
}

$backup = new DatabaseBackup($db, '', isset($options['keep']) ? max(1, (int) $options['keep']) : 7);

if (isset($options['list'])) {
    $backups = $backup->list();

    if ($backups === []) {
        echo "No backups yet.\n";
        exit(0);
    }

    foreach ($backups as $item) {
        printf("%-42s %10s  %s\n", $item['name'], Format::bytes($item['bytes']), date('Y-m-d H:i', $item['created_at']));
    }
    exit(0);
}

set_time_limit(0);

$result = $backup->run();
echo $result->line() . PHP_EOL;

exit($result->ok ? 0 : 1);
