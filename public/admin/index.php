<?php
declare(strict_types=1);

/**
 * Admin front controller.
 *
 * Lives inside public/ so that only one directory ever needs to be web-exposed;
 * the application code, config and .env stay above the document root.
 *
 * Pages: login, logout, dashboard, api-test.
 */

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use MandiUpdate\Core\Auth;
use MandiUpdate\Core\Config;
use MandiUpdate\Core\Csrf;
use MandiUpdate\Core\Database;
use MandiUpdate\Core\RateLimiter;
use MandiUpdate\Core\Redactor;
use MandiUpdate\Core\Request;
use MandiUpdate\Core\Session;
use MandiUpdate\Core\View;
use MandiUpdate\Models\ApiHealthRepository;
use MandiUpdate\Models\ImportLogRepository;
use MandiUpdate\Models\MandiPriceRepository;
use MandiUpdate\Models\TaxonomyRepository;
use MandiUpdate\Models\UserRepository;
use MandiUpdate\Services\DataGov\ApiSettings;
use MandiUpdate\Services\DataGov\ApiTestMarkdownWriter;
use MandiUpdate\Services\DataGov\ApiTestService;
use MandiUpdate\Services\DataGov\DataGovApiClient;
use MandiUpdate\Services\DataGov\FieldMap;
use MandiUpdate\Services\Import\ImportFactory;
use MandiUpdate\Services\Import\ImportLock;
use MandiUpdate\Services\Import\ImportOptions;

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'");

Session::start();

$view = new View((string) Config::get('app.paths.views'));
$page = Request::enum(
    'page',
    ['login', 'logout', 'dashboard', 'api-test', 'imports', 'import-detail', 'api-health'],
    'dashboard'
);

$db = Database::instance();
$dbConnected = $db->isConnected();

// Authentication needs the users table; without a database the only honest
// thing to show is why the panel cannot open.
if (!$dbConnected) {
    http_response_code(503);
    echo $view->render('admin.layout', [
        'title'       => 'डेटाबेस उपलब्ध नहीं',
        'activePage'  => '',
        'currentUser' => null,
        'content'     => '<div class="card card-narrow"><h1>डेटाबेस से कनेक्ट नहीं हो सका</h1>'
            . '<p>.env में <code>DB_*</code> जाँचें और <code>php bin/migrate.php</code> चलाएँ।</p>'
            . '<p class="muted">' . e(Redactor::scrub((string) $db->lastError())) . '</p></div>',
    ]);
    exit;
}

$auth = new Auth(new UserRepository($db), new RateLimiter());
$currentUser = $auth->user();

if ($page === 'logout') {
    if (Request::isPost()) {
        Csrf::requireValidToken();
        $auth->logout();
    }
    redirect('/admin/?page=login');
}

if ($currentUser === null) {
    $error = null;

    if ($page === 'login' && Request::isPost()) {
        Csrf::requireValidToken();
        $result = $auth->attempt(
            (string) Request::post('email', ''),
            (string) Request::post('password', ''),
            Request::ip()
        );

        if ($result->ok) {
            redirect('/admin/?page=dashboard');
        }
        $error = $result->error;
    }

    echo $view->render('admin.layout', [
        'title'       => 'लॉगिन',
        'activePage'  => 'login',
        'currentUser' => null,
        'content'     => $view->render('admin.login', ['error' => $error]),
    ]);
    exit;
}

switch ($page) {
    case 'api-test':
        echo $view->render('admin.layout', [
            'title'       => 'API टेस्ट',
            'activePage'  => 'api-test',
            'currentUser' => $currentUser,
            'content'     => renderApiTest($view, $db),
        ]);
        break;

    case 'imports':
        echo $view->render('admin.layout', [
            'title'       => 'इम्पोर्ट लॉग',
            'activePage'  => 'imports',
            'currentUser' => $currentUser,
            'content'     => renderImports($view, $db),
        ]);
        break;

    case 'import-detail':
        echo $view->render('admin.layout', [
            'title'       => 'इम्पोर्ट विवरण',
            'activePage'  => 'imports',
            'currentUser' => $currentUser,
            'content'     => renderImportDetail($view, $db),
        ]);
        break;

    case 'api-health':
        echo $view->render('admin.layout', [
            'title'       => 'API हेल्थ',
            'activePage'  => 'api-health',
            'currentUser' => $currentUser,
            'content'     => renderApiHealth($view, $db),
        ]);
        break;

    case 'dashboard':
    default:
        echo $view->render('admin.layout', [
            'title'       => 'डैशबोर्ड',
            'activePage'  => 'dashboard',
            'currentUser' => $currentUser,
            'content'     => renderDashboard($view, $db),
        ]);
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 302);
    exit;
}

function renderDashboard(View $view, Database $db): string
{
    $settings = ApiSettings::fromConfig();
    $warnings = [];

    $stats = [
        'today_records'       => 0,
        'total_records'       => 0,
        'markets'             => 0,
        'commodities'         => 0,
        'districts'           => 0,
        'states'              => 0,
        'db_connected'        => true,
        'schema_ready'        => false,
        'api_key_set'         => $settings->hasKey(),
        'api_key_masked'      => Redactor::mask($settings->hasKey() ? $settings->apiKey() : null),
        'resource_id'         => $settings->resourceId,
        'last_api_success'    => null,
        'last_import_success' => null,
        'last_import_failed'  => null,
        'latest_price_date'   => null,
        'imported_today'      => 0,
        'last_import_status'  => null,
    ];

    try {
        $taxonomy = new TaxonomyRepository($db);
        $prices = new MandiPriceRepository($db);
        $imports = new ImportLogRepository($db);
        $health = new ApiHealthRepository($db);

        $counts = $taxonomy->counts();
        $stats['states'] = $counts['states'];
        $stats['districts'] = $counts['districts'];
        $stats['markets'] = $counts['markets'];
        $stats['commodities'] = $counts['commodities'];

        $stats['total_records'] = $prices->countAll();
        $stats['today_records'] = $prices->countForDate(date('Y-m-d'));
        $stats['latest_price_date'] = $prices->latestPriceDate();

        $lastSuccess = $imports->lastSuccessful();
        $stats['last_import_success'] = $lastSuccess['completed_at'] ?? null;
        $lastFailed = $imports->lastFailed();
        $stats['last_import_failed'] = $lastFailed['completed_at'] ?? null;

        $lastApi = $health->lastSuccess();
        $stats['last_api_success'] = $lastApi['checked_at'] ?? null;

        $stats['imported_today'] = $imports->recordsImportedToday();
        $last = $imports->last();
        $stats['last_import_status'] = $last['status'] ?? null;

        $failures = $health->consecutiveFailures();
        if ($failures >= 3) {
            $warnings[] = sprintf('पिछली %d API कॉल लगातार असफल रहीं — API टेस्ट पेज पर जाँच करें।', $failures);
        }

        $stats['schema_ready'] = true;
    } catch (Throwable $e) {
        $warnings[] = 'स्कीमा तैयार नहीं है — पहले `php bin/migrate.php` चलाएँ।';
    }

    if (!$settings->hasKey()) {
        $warnings[] = '.env में MANDI_API_KEY सेट नहीं है — API टेस्ट नहीं चलेगा।';
    }

    return $view->render('admin.dashboard', ['stats' => $stats, 'warnings' => $warnings]);
}

function renderApiTest(View $view, Database $db): string
{
    $settings = ApiSettings::fromConfig();

    $form = [
        'limit'     => '10',
        'state'     => '',
        'district'  => '',
        'market'    => '',
        'commodity' => '',
        'probe'     => false,
        'save'      => false,
    ];

    $report = null;
    $probes = [];
    $savedSample = null;
    $markdown = null;

    if (Request::isPost()) {
        Csrf::requireValidToken();

        $form['limit']     = (string) Request::int('limit', 10, 1, 100);
        $form['state']     = (string) Request::post('state', '');
        $form['district']  = (string) Request::post('district', '');
        $form['market']    = (string) Request::post('market', '');
        $form['commodity'] = (string) Request::post('commodity', '');
        $form['probe']     = Request::post('probe') === '1';
        $form['save']      = Request::post('save') === '1';

        $health = null;
        try {
            $health = new ApiHealthRepository($db);
            $db->run('SELECT 1 FROM api_health_checks LIMIT 1');
        } catch (Throwable) {
            $health = null; // migrations not run yet
        }

        $service = new ApiTestService(new DataGovApiClient($settings), $db, $health);

        $filters = [];
        foreach (['state', 'district', 'market', 'commodity'] as $field) {
            if ($form[$field] !== '') {
                $filters[$field] = $form[$field];
            }
        }

        $report = $service->inspect((int) $form['limit'], $filters);

        if ($form['probe'] && $report->ok()) {
            foreach (['state' => 'Rajasthan', 'district' => 'Sikar', 'market' => 'Sikar', 'commodity' => 'Mustard'] as $field => $default) {
                $value = $form[$field] !== '' ? $form[$field] : $default;
                $probes[$field] = $service->probeFilter($field, $value, $report->fieldMap, 5);
            }
        }

        if ($form['save']) {
            $savedSample = $service->saveRawSample($report->result, 'admin-test');
        }

        $markdown = (new ApiTestMarkdownWriter())->render($report, $probes);
    }

    return $view->render('admin.api-test', [
        'report'      => $report,
        'probes'      => $probes,
        'form'        => $form,
        'savedSample' => $savedSample,
        'markdown'    => $markdown,
        'api'         => [
            'endpoint'         => $settings->endpoint(),
            'key_set'          => $settings->hasKey(),
            'key_masked'       => Redactor::mask($settings->hasKey() ? $settings->apiKey() : null),
            'field_map_pinned' => $settings->fieldMap !== [],
            'pin_snippet'      => pinSnippet($report?->fieldMap?->mapping ?? []),
        ],
    ]);
}

function renderImports(View $view, Database $db): string
{
    $service = ImportFactory::make($db);
    $logs = new ImportLogRepository($db);
    $justRan = null;

    if (Request::isPost() && Request::post('action') === 'run') {
        Csrf::requireValidToken();

        $lock = new ImportLock();

        if (!$lock->acquire()) {
            $justRan = new \MandiUpdate\Services\Import\ImportSummary(
                0,
                'skipped',
                error: 'एक इम्पोर्ट पहले से चल रहा है।'
            );
        } else {
            $force = Request::post('force') === '1';
            $frequency = (int) Config::get('api.cron.frequency_minutes', 60);

            if (!$force && !$service->isDueToRun($frequency)) {
                $justRan = new \MandiUpdate\Services\Import\ImportSummary(
                    0,
                    'skipped',
                    error: sprintf('अभी देय नहीं (हर %d मिनट)। "Retry Now" चुनें।', $frequency)
                );
            } else {
                // A browser-triggered import must not be killed halfway by the
                // default time limit, which would leave the log row "running".
                set_time_limit(0);
                ignore_user_abort(true);

                $max = Request::post('max');
                $justRan = $service->run(new ImportOptions(
                    [],
                    is_string($max) && $max !== '' ? max(1, (int) $max) : null,
                    'manual',
                    Request::post('dry_run') === '1'
                ));
            }

            $lock->release();
        }
    }

    $frequency = (int) Config::get('api.cron.frequency_minutes', 60);

    return $view->render('admin.imports', [
        'logs'     => $logs->recent(25),
        'justRan'  => $justRan,
        'schedule' => [
            'frequency_minutes' => $frequency,
            'minutes_since'     => $service->minutesSinceLastSuccess(),
            'due'               => $service->isDueToRun($frequency),
        ],
    ]);
}

function renderImportDetail(View $view, Database $db): string
{
    $logs = new ImportLogRepository($db);
    $log = $logs->find(Request::int('id', 0, 0));

    if ($log === null) {
        http_response_code(404);
        return '<div class="card"><h1>इम्पोर्ट नहीं मिला</h1><p><a href="/admin/?page=imports">← सभी इम्पोर्ट</a></p></div>';
    }

    return $view->render('admin.import-detail', [
        'log'        => $log,
        'errors'     => $logs->errorsFor((int) $log['id'], 25),
        'errorCount' => $logs->countErrorsFor((int) $log['id']),
    ]);
}

function renderApiHealth(View $view, Database $db): string
{
    $health = new ApiHealthRepository($db);
    $lastCheck = $health->lastCheck();
    $lastSuccess = $health->lastSuccess();

    return $view->render('admin.api-health', [
        'health' => [
            'connected'            => $lastCheck !== null && (int) $lastCheck['success'] === 1,
            'consecutive_failures' => $health->consecutiveFailures(),
            'requests_today'       => $health->countToday(),
            'successful_today'     => $health->countToday(true),
            'records_today'        => (new ImportLogRepository($db))->recordsImportedToday(),
            'last_response_ms'     => $lastCheck['response_ms'] ?? null,
            'last_success_at'      => $lastSuccess['checked_at'] ?? null,
            'last_error'           => $lastCheck !== null && (int) $lastCheck['success'] === 0
                ? ($lastCheck['error_message'] ?? null)
                : null,
        ],
        'checks' => $health->recent(25),
    ]);
}

/** @param array<string,string> $mapping */
function pinSnippet(array $mapping): string
{
    if ($mapping === []) {
        return '';
    }

    $lines = ["'field_map' => ["];
    foreach (array_merge(FieldMap::REQUIRED, FieldMap::OPTIONAL) as $field) {
        if (isset($mapping[$field])) {
            $lines[] = sprintf("    '%s' => '%s',", $field, addslashes($mapping[$field]));
        }
    }
    $lines[] = '],';

    return implode("\n", $lines);
}
