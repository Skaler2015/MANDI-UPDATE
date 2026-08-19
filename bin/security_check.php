<?php
declare(strict_types=1);

/**
 * Deployment security and readiness audit (brief §32, §49 phase 7).
 *
 *   php bin/security_check.php
 *
 * Checks the things that actually go wrong on a real deployment: debug left on,
 * a weak or missing secret, a world-readable .env, the document root pointed at
 * the project root, missing HTTPS settings, an unwritable storage directory,
 * default admin credentials, and so on.
 *
 * Exit codes: 0 all clear, 1 warnings, 2 failures that must be fixed before
 * going live. Nothing here changes anything — it only reports.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script runs on the command line only.\n");
}

require __DIR__ . '/../app/bootstrap.php';

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;
use MandiUpdate\Core\Env;

$root = (string) Config::get('app.paths.root');
$isProduction = Config::get('app.env') === 'production';

$results = [];

/** @param 'pass'|'warn'|'fail' $status */
function check(string $name, string $status, string $detail = ''): void
{
    global $results;
    $results[] = ['name' => $name, 'status' => $status, 'detail' => $detail];
}

// ---------------------------------------------------------------- environment
check(
    'PHP version',
    version_compare(PHP_VERSION, '8.2', '>=') ? 'pass' : 'fail',
    PHP_VERSION . ' (8.2+ required)'
);

foreach (['pdo_mysql', 'curl', 'mbstring', 'json', 'openssl', 'zlib'] as $extension) {
    check("Extension: {$extension}", extension_loaded($extension) ? 'pass' : 'fail');
}

check(
    '.env file present',
    Env::hasValues() ? 'pass' : 'fail',
    Env::hasValues() ? '' : 'Copy .env.example to .env and fill it in.'
);

check(
    'APP_DEBUG',
    Config::get('app.debug', false) ? ($isProduction ? 'fail' : 'warn') : 'pass',
    Config::get('app.debug', false) ? 'Debug output must be off in production.' : 'off'
);

check(
    'APP_ENV',
    $isProduction ? 'pass' : 'warn',
    (string) Config::get('app.env')
);

$appUrl = (string) Config::get('app.url');
check(
    'APP_URL uses HTTPS',
    str_starts_with($appUrl, 'https://') ? 'pass' : ($isProduction ? 'fail' : 'warn'),
    $appUrl
);

check(
    'SESSION_SECURE_COOKIE',
    Config::get('app.session.secure', false) ? 'pass' : ($isProduction ? 'fail' : 'warn'),
    Config::get('app.session.secure', false) ? 'on' : 'Cookies will be sent over plain HTTP.'
);

// -------------------------------------------------------------------- secrets
foreach ([
    'MANDI_API_KEY' => (string) Config::get('api.key', ''),
    'APP_KEY'       => (string) Config::get('app.key', ''),
    'CRON_SECRET'   => (string) Config::get('api.cron.secret', ''),
] as $name => $secret) {
    if ($secret === '') {
        check("Secret: {$name}", $name === 'MANDI_API_KEY' ? 'fail' : 'warn', 'not set');
        continue;
    }

    check(
        "Secret: {$name}",
        strlen($secret) >= 24 ? 'pass' : 'warn',
        strlen($secret) >= 24 ? 'set (' . strlen($secret) . ' chars)' : 'set but short (' . strlen($secret) . ' chars)'
    );
}

// ------------------------------------------------------------------- the disk
$envFile = $root . '/.env';
if (is_file($envFile)) {
    $mode = substr(sprintf('%o', fileperms($envFile)), -3);
    // Anything readable by "other" is a problem on shared hosting.
    check(
        '.env permissions',
        ((int) $mode[2]) === 0 ? 'pass' : 'fail',
        $mode . ($mode[2] === '0' ? '' : ' — run: chmod 640 .env')
    );
}

foreach (['logs', 'cache', 'backups'] as $dir) {
    $path = (string) Config::get('app.paths.' . $dir);
    $exists = is_dir($path);

    check(
        "Writable: storage/{$dir}",
        $exists && is_writable($path) ? 'pass' : ($dir === 'backups' && !$exists ? 'warn' : 'fail'),
        $exists ? ($path . ' (' . substr(sprintf('%o', fileperms($path)), -3) . ')') : 'missing'
    );
}

// A dump or a log must never be reachable over HTTP.
foreach ([
    'storage/'   => $root . '/storage',
    'app/'       => $root . '/app',
    'config/'    => $root . '/config',
] as $label => $path) {
    $insidePublic = str_starts_with(realpath($path) ?: '', realpath($root . '/public') ?: '###');

    check(
        "Outside document root: {$label}",
        $insidePublic ? 'fail' : 'pass',
        $insidePublic ? $label . ' is inside public/ and can be served over HTTP' : ''
    );
}

check(
    'public/.htaccess present',
    is_file($root . '/public/.htaccess') ? 'pass' : 'warn',
    is_file($root . '/public/.htaccess') ? '' : 'Needed for clean URLs and security headers on Apache.'
);

check(
    'No stray robots.txt file',
    is_file($root . '/public/robots.txt') ? 'warn' : 'pass',
    is_file($root . '/public/robots.txt') ? 'A static file shadows the generated one.' : 'generated dynamically'
);

// ------------------------------------------------------------------- database
$db = Database::instance();
if (!$db->isConnected()) {
    check('Database connection', 'fail', (string) $db->lastError());
} else {
    check('Database connection', 'pass');

    try {
        $tables = ['users', 'states', 'districts', 'markets', 'commodities', 'mandi_prices', 'import_logs', 'api_health_checks'];
        $missing = [];

        foreach ($tables as $table) {
            try {
                $db->run("SELECT 1 FROM `{$table}` LIMIT 1");
            } catch (Throwable) {
                $missing[] = $table;
            }
        }

        check(
            'Schema applied',
            $missing === [] ? 'pass' : 'fail',
            $missing === [] ? count($tables) . ' core tables present' : 'missing: ' . implode(', ', $missing)
        );

        if ($missing === []) {
            $admins = (int) $db->scalar("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 1");
            check(
                'Admin account exists',
                $admins > 0 ? 'pass' : 'fail',
                $admins > 0 ? $admins . ' active admin(s)' : 'Run: php bin/create_admin.php "Name" you@example.com'
            );

            $weak = (int) $db->scalar(
                "SELECT COUNT(*) FROM users WHERE email IN ('admin@example.com', 'test@example.com')"
            );
            check('No placeholder admin emails', $weak === 0 ? 'pass' : 'warn', $weak > 0 ? 'Remove demo accounts.' : '');

            $prices = (int) $db->scalar('SELECT COUNT(*) FROM mandi_prices');
            check('Price data present', $prices > 0 ? 'pass' : 'warn', number_format($prices) . ' rows');

            $lastImport = $db->selectOne("SELECT status, completed_at FROM import_logs ORDER BY started_at DESC LIMIT 1");
            check(
                'Last import',
                $lastImport === null ? 'warn' : ((string) $lastImport['status'] === 'failed' ? 'warn' : 'pass'),
                $lastImport === null ? 'never run' : $lastImport['status'] . ' at ' . (string) $lastImport['completed_at']
            );
        }
    } catch (Throwable $e) {
        check('Schema inspection', 'fail', $e->getMessage());
    }
}

// -------------------------------------------------------------------- report
$width = 46;
$counts = ['pass' => 0, 'warn' => 0, 'fail' => 0];

echo "MandiUpdate — deployment security check\n";
echo str_repeat('=', 72), "\n";

foreach ($results as $result) {
    $counts[$result['status']]++;

    printf(
        "[%s] %-{$width}s %s\n",
        match ($result['status']) { 'pass' => ' OK ', 'warn' => 'WARN', default => 'FAIL' },
        $result['name'],
        $result['detail']
    );
}

echo str_repeat('-', 72), "\n";
printf("%d passed, %d warning(s), %d failure(s)\n", $counts['pass'], $counts['warn'], $counts['fail']);

if ($counts['fail'] > 0) {
    echo "\nFix the failures before serving this deployment publicly.\n";
    exit(2);
}
if ($counts['warn'] > 0) {
    echo "\nReview the warnings — most are expected outside production.\n";
    exit(1);
}

echo "\nAll checks passed.\n";
exit(0);
