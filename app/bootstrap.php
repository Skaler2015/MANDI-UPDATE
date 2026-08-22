<?php
declare(strict_types=1);

/**
 * Application bootstrap: autoloader, .env, config, timezone, error handling.
 * Every entry point (public/, admin/, cron/, bin/) starts by requiring this.
 */

use MandiUpdate\Core\Autoloader;
use MandiUpdate\Core\Config;
use MandiUpdate\Core\Env;
use MandiUpdate\Core\Logger;
use MandiUpdate\Core\Redactor;

require_once __DIR__ . '/Core/Autoloader.php';

$root = dirname(__DIR__);

$autoloader = new Autoloader();
$autoloader->addNamespace('MandiUpdate', $root . '/app');
$autoloader->register();

require_once $root . '/app/Helpers/functions.php';

Env::load($root . '/.env');
Config::loadDirectory($root . '/config');

date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Kolkata'));
mb_internal_encoding('UTF-8');

Logger::setDirectory((string) Config::get('app.paths.logs', $root . '/storage/logs'));

// Register every secret the process knows about, so none of them can reach a
// log file or an admin screen in clear text.
Redactor::addSecret((string) Config::get('api.key', ''));
Redactor::addSecret((string) Config::get('api.cron.secret', ''));
Redactor::addSecret((string) Config::get('database.password', ''));
Redactor::addSecret((string) Config::get('app.key', ''));

$debug = (bool) Config::get('app.debug', false);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
error_reporting($debug ? E_ALL : E_ALL & ~E_DEPRECATED & ~E_STRICT);

set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    Logger::warning('php', sprintf('%s in %s:%d', $message, $file, $line));
    return false; // let PHP's handler run too
});

set_exception_handler(static function (Throwable $e): void {
    Logger::error('php', sprintf(
        'Uncaught %s: %s in %s:%d',
        $e::class,
        $e->getMessage(),
        $e->getFile(),
        $e->getLine()
    ));

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }

    if (!headers_sent()) {
        http_response_code(500);
    }

    echo Config::get('app.debug', false)
        ? '<pre>' . htmlspecialchars((string) $e, ENT_QUOTES, 'UTF-8') . '</pre>'
        : '<h1>कुछ गड़बड़ हुई</h1><p>कृपया कुछ देर बाद पुनः प्रयास करें।</p>';
});

foreach (['logs', 'cache', 'api_tests'] as $dir) {
    $path = (string) Config::get('app.paths.' . $dir, '');
    if ($path !== '' && !is_dir($path)) {
        @mkdir($path, 0750, true);
    }
}

return $autoloader;
