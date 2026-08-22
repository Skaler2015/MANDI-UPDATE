<?php
declare(strict_types=1);

/**
 * Token-protected HTTP trigger for the importer (brief §39).
 *
 * For hosts where CLI cron is unavailable. Call it from an external scheduler:
 *
 *   https://mandiupdate.in/cron/import-mandi-prices.php?token=CRON_SECRET
 *
 * or, preferably, with the token in a header so it stays out of access logs
 * and referrers:
 *
 *   curl -H "X-Cron-Token: CRON_SECRET" https://mandiupdate.in/cron/import-mandi-prices.php
 *
 * Protections: a required secret compared in constant time, per-IP rate
 * limiting, the same single-run lock the CLI uses, and the frequency guard —
 * so a public discovery of this URL cannot be used to hammer the government API.
 */

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;
use MandiUpdate\Core\Logger;
use MandiUpdate\Core\RateLimiter;
use MandiUpdate\Core\Request;
use MandiUpdate\Services\Import\ImportFactory;
use MandiUpdate\Services\Import\ImportLock;
use MandiUpdate\Services\Import\ImportOptions;

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

/** @param array<string,mixed> $payload */
function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$configured = (string) Config::get('api.cron.secret', '');

// No secret configured means the endpoint is closed, not open.
if ($configured === '' || strlen($configured) < 16) {
    Logger::warning('cron-web', 'Trigger called while CRON_SECRET is unset or too short', ['ip' => Request::ip()]);
    respond(503, ['status' => 'disabled', 'message' => 'CRON_SECRET is not configured.']);
}

$supplied = $_SERVER['HTTP_X_CRON_TOKEN'] ?? Request::get('token', '');
$supplied = is_string($supplied) ? trim($supplied) : '';

// Rate-limit before the comparison, so the endpoint cannot be used to probe
// tokens at speed.
$limiter = new RateLimiter();
if (!$limiter->hit('cron-web:' . Request::ip(), 12, 3600)) {
    Logger::warning('cron-web', 'Rate limit hit', ['ip' => Request::ip()]);
    respond(429, ['status' => 'rate_limited', 'message' => 'Too many requests. Try again later.']);
}

if ($supplied === '' || !hash_equals($configured, $supplied)) {
    Logger::warning('cron-web', 'Invalid token', ['ip' => Request::ip()]);
    respond(403, ['status' => 'forbidden']);
}

$db = Database::instance();
if (!$db->isConnected()) {
    Logger::error('cron-web', 'Database unreachable');
    respond(500, ['status' => 'failed', 'message' => 'Database unreachable.']);
}

$lock = new ImportLock();
if (!$lock->acquire()) {
    respond(200, ['status' => 'skipped', 'message' => 'An import is already running.']);
}

$service = ImportFactory::make($db);
$frequency = (int) Config::get('api.cron.frequency_minutes', 60);
$force = Request::get('force') === '1';

if (!$force && !$service->isDueToRun($frequency)) {
    respond(200, [
        'status'                       => 'skipped',
        'message'                      => 'Not due yet.',
        'minutes_since_last_success'   => $service->minutesSinceLastSuccess(),
        'frequency_minutes'            => $frequency,
    ]);
}

// The scheduler's HTTP client may hang up long before a full import finishes;
// the run should continue regardless.
ignore_user_abort(true);
set_time_limit(0);

$filters = [];
foreach (['state', 'district', 'market', 'commodity'] as $field) {
    $value = Request::get($field);
    if (is_string($value) && $value !== '') {
        $filters[$field] = substr($value, 0, 100);
    }
}

$summary = $service->run(new ImportOptions(
    $filters,
    Request::get('max') !== null ? Request::int('max', 0, 1, 200000) : null,
    'web'
));

$lock->release();

respond($summary->status === 'failed' ? 500 : 200, $summary->toArray());
