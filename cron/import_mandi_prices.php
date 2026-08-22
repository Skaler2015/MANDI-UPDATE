<?php
declare(strict_types=1);

/**
 * MandiUpdate importer — CLI entry point (brief §39).
 *
 *   php cron/import_mandi_prices.php
 *   php cron/import_mandi_prices.php --state=Rajasthan --max=5000
 *   php cron/import_mandi_prices.php --force --dry-run
 *
 * Options:
 *   --state=NAME      import only this state (API-side filter)
 *   --district=NAME   import only this district
 *   --market=NAME     import only this market
 *   --commodity=NAME  import only this commodity
 *   --max=N           stop after roughly N records
 *   --force           ignore the frequency guard and run now
 *   --dry-run         do everything except write prices
 *   --no-partition    do not split the query when the API's result window is hit
 *   --quiet           print only the final summary line
 *
 * The API answers any one query with at most 10,000 rows, however many the
 * dataset holds. A normal run therefore walks the feed, and when that walk is
 * cut short it re-asks state by state (and district by district inside a state
 * that is still too large), each query starting again at offset 0. Rows already
 * stored are recognised by their record hash and counted as skipped, so the
 * overlap between queries costs nothing but the request. --no-partition turns
 * the splitting off and imports only the first 10,000 rows.
 *
 * Hostinger cron (hourly):
 *   0 * * * * /usr/bin/php /home/uXXXX/mandiupdate/cron/import_mandi_prices.php >> /home/uXXXX/mandiupdate/storage/logs/cron.log 2>&1
 *
 * Exit codes: 0 success, 1 failed, 2 skipped (not due, or already running).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script runs on the command line only. Use public/cron/import-mandi-prices.php for HTTP triggers.\n");
}

require __DIR__ . '/../app/bootstrap.php';

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;
use MandiUpdate\Core\Logger;
use MandiUpdate\Services\Import\ImportFactory;
use MandiUpdate\Services\Import\ImportLock;
use MandiUpdate\Services\Import\ImportOptions;

$options = [];
foreach (array_slice($argv, 1) as $arg) {
    if (!str_starts_with($arg, '--')) {
        continue;
    }
    $arg = substr($arg, 2);
    if (str_contains($arg, '=')) {
        [$k, $v] = explode('=', $arg, 2);
        $options[$k] = $v;
    } else {
        $options[$arg] = true;
    }
}

$quiet = isset($options['quiet']);
$say = static function (string $message) use ($quiet): void {
    if (!$quiet) {
        echo '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    }
};

// Imports are long-running by nature; a CLI run should not die on a default
// time limit halfway through a page.
set_time_limit(0);

$db = Database::instance();
if (!$db->isConnected()) {
    fwrite(STDERR, "Database unreachable — import aborted. Check DB_* in .env.\n");
    Logger::error('import', 'Cron aborted: database unreachable');
    exit(1);
}

$lock = new ImportLock();
if (!$lock->acquire()) {
    $say('Another import is already running — nothing to do.');
    exit(2);
}

$service = ImportFactory::make($db);

$frequency = (int) Config::get('api.cron.frequency_minutes', 60);
if (!isset($options['force']) && !$service->isDueToRun($frequency)) {
    $minutes = $service->minutesSinceLastSuccess();
    $say(sprintf(
        'Last successful import was %s minute(s) ago; the configured interval is %d minutes. Use --force to override.',
        $minutes === null ? '?' : (string) $minutes,
        $frequency
    ));
    exit(2);
}

$filters = [];
foreach (['state', 'district', 'market', 'commodity'] as $field) {
    if (isset($options[$field]) && is_string($options[$field]) && $options[$field] !== '') {
        $filters[$field] = $options[$field];
    }
}

$say('Import started' . ($filters === [] ? '' : ' with filters ' . json_encode($filters, JSON_UNESCAPED_UNICODE)));

$summary = $service->run(new ImportOptions(
    $filters,
    isset($options['max']) ? max(1, (int) $options['max']) : null,
    'cron',
    isset($options['dry-run']),
    !isset($options['no-partition'])
));

echo '[' . date('Y-m-d H:i:s') . '] ' . $summary->line() . PHP_EOL;

if ($summary->failed > 0) {
    echo sprintf(
        "%d record(s) were rejected; see import_record_errors for import log #%d.\n",
        $summary->failed,
        $summary->importLogId
    );
}

$lock->release();

exit($summary->status === 'failed' ? 1 : 0);
