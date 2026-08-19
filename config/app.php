<?php
declare(strict_types=1);

use MandiUpdate\Core\Env;

$root = dirname(__DIR__);

return [
    'name'     => Env::string('APP_NAME', 'MandiUpdate'),
    'tagline'  => 'आज का मंडी भाव, हर मंडी की अपडेट',
    'env'      => Env::string('APP_ENV', 'production'),
    'debug'    => Env::bool('APP_DEBUG', false),
    'url'      => rtrim(Env::string('APP_URL', 'https://mandiupdate.in'), '/'),
    'timezone' => Env::string('APP_TIMEZONE', 'Asia/Kolkata'),
    'locale'   => Env::string('APP_LOCALE', 'hi'),
    'key'      => Env::string('APP_KEY', ''),
    'contact_email' => Env::string('CONTACT_EMAIL', ''),

    'paths' => [
        'root'       => $root,
        'app'        => $root . '/app',
        'config'     => $root . '/config',
        'database'   => $root . '/database',
        'migrations' => $root . '/database/migrations',
        'storage'    => $root . '/storage',
        'logs'       => $root . '/storage/logs',
        'cache'      => $root . '/storage/cache',
        'api_tests'  => $root . '/storage/api-tests',
        'backups'    => $root . '/storage/backups',
        'views'      => $root . '/app/Views',
        'public'     => $root . '/public',
    ],

    'session' => [
        'name'     => Env::string('SESSION_NAME', 'mandiupdate_session'),
        'lifetime' => Env::int('SESSION_LIFETIME', 7200),
        'secure'   => Env::bool('SESSION_SECURE_COOKIE', true),
    ],

    'admin' => [
        'login_max_attempts'    => Env::int('ADMIN_LOGIN_MAX_ATTEMPTS', 5),
        'login_lockout_minutes' => Env::int('ADMIN_LOGIN_LOCKOUT_MINUTES', 15),
    ],

    'cache' => [
        // Full-page cache TTL in seconds. 0 disables it entirely.
        'page_ttl' => Env::int('PAGE_CACHE_TTL', 300),
        // Page caching runs in production only unless this is turned on, so a
        // developer never chases a stale page.
        'force'    => Env::bool('PAGE_CACHE_FORCE', false),
    ],

    'pagination' => [
        'default'  => 50,
        'options'  => [20, 50, 100],
        'max'      => 100,
    ],

    'analytics' => [
        'google_analytics_id' => Env::string('GOOGLE_ANALYTICS_ID', ''),
        'search_console'      => Env::string('GOOGLE_SEARCH_CONSOLE_VERIFICATION', ''),
        'clarity_id'          => Env::string('MICROSOFT_CLARITY_ID', ''),
        'adsense_client_id'   => Env::string('ADSENSE_CLIENT_ID', ''),
    ],
];
