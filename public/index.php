<?php
declare(strict_types=1);

/**
 * Public front controller.
 *
 * Everything that is not a real file under public/ is rewritten here by
 * .htaccess and dispatched by the router.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use MandiUpdate\Core\Database;
use MandiUpdate\Core\Request;
use MandiUpdate\Core\Router;

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: SAMEORIGIN');
header('Permissions-Policy: geolocation=(), microphone=(), camera=(), interest-cohort=()');

// HSTS is only meaningful over a working HTTPS deployment.
if (\MandiUpdate\Core\Request::isHttps()) {
    header('Strict-Transport-Security: max-age=15552000; includeSubDomains');
}

(new Router(Database::instance()))->dispatch(Request::path());
