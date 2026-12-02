<?php
/**
 * Salin file ini menjadi config/config.php. Kredensial DB dapat diberikan lewat
 * SEWAYA_DB_*; config/config.php tidak boleh ikut dibagikan.
 */
declare(strict_types=1);

return [
    'db' => [
        'host' => getenv('SEWAYA_DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('SEWAYA_DB_PORT') ?: 3306),
        'name' => getenv('SEWAYA_DB_NAME') ?: 'sewaya',
        'user' => getenv('SEWAYA_DB_USER') ?: 'root',
        'pass' => getenv('SEWAYA_DB_PASSWORD') ?: '',
    ],
    'app' => [
        'name'     => 'SEWAYA',
        'timezone' => 'Asia/Jakarta',
        'debug'    => filter_var(getenv('SEWAYA_APP_DEBUG') ?: 'true', FILTER_VALIDATE_BOOLEAN),
        'session_idle_minutes' => 30,
        'reset_token_minutes'  => 60,
    ],
];
