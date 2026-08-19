<?php
declare(strict_types=1);

use MandiUpdate\Core\Env;

return [
    'host'     => Env::string('DB_HOST', 'localhost'),
    'port'     => Env::int('DB_PORT', 3306),
    'database' => Env::string('DB_DATABASE', 'mandiupdate'),
    'username' => Env::string('DB_USERNAME', ''),
    'password' => Env::string('DB_PASSWORD', ''),
    'charset'  => Env::string('DB_CHARSET', 'utf8mb4'),
];
