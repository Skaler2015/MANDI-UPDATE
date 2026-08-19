<?php
declare(strict_types=1);

/**
 * Public front controller.
 *
 * Phase 1 deliberately serves a single honest status page: no prices are shown
 * until real data has been imported (brief §52 — never invent mandi prices).
 * State / district / mandi / commodity routes arrive in Phase 4, once the API
 * response structure has been confirmed.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;
use MandiUpdate\Core\View;
use MandiUpdate\Models\ImportLogRepository;
use MandiUpdate\Models\MandiPriceRepository;
use MandiUpdate\Models\TaxonomyRepository;

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$status = [
    'site_url'          => (string) Config::get('app.url'),
    'has_data'          => false,
    'total_records'     => 0,
    'markets'           => 0,
    'commodities'       => 0,
    'latest_price_date' => null,
    'last_import'       => null,
];

// A database or schema problem must never blank the site (brief §41): the page
// falls back to the setup notice instead.
try {
    $db = Database::instance();

    if ($db->isConnected()) {
        $prices = new MandiPriceRepository($db);
        $total = $prices->countAll();

        if ($total > 0) {
            $counts = (new TaxonomyRepository($db))->counts();
            $lastImport = (new ImportLogRepository($db))->lastSuccessful();

            $status['has_data'] = true;
            $status['total_records'] = $total;
            $status['markets'] = $counts['markets'];
            $status['commodities'] = $counts['commodities'];
            $status['latest_price_date'] = $prices->latestPriceDate();
            $status['last_import'] = $lastImport['completed_at'] ?? $prices->lastImportedAt();
        }
    }
} catch (Throwable $e) {
    \MandiUpdate\Core\Logger::warning('web', 'Home page fell back to setup mode: ' . $e->getMessage());
}

(new View((string) Config::get('app.paths.views')))->display('public.home', ['status' => $status]);
