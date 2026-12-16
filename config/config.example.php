<?php
/**
 * Salin file ini menjadi config/config.php. Kredensial DB dapat diberikan lewat
 * VELORA_DB_*; config/config.php tidak boleh ikut dibagikan.
 */
declare(strict_types=1);

return [
    'db' => [
        'host' => getenv('VELORA_DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('VELORA_DB_PORT') ?: 3306),
        'name' => getenv('VELORA_DB_NAME') ?: 'velora',
        'user' => getenv('VELORA_DB_USER') ?: 'root',
        'pass' => getenv('VELORA_DB_PASSWORD') ?: '',
    ],
    'app' => [
        'name'     => 'VELORA',
        'url'      => rtrim(getenv('VELORA_APP_URL') ?: '', '/'),
        'timezone' => 'Asia/Jakarta',
        'debug'    => filter_var(getenv('VELORA_APP_DEBUG') ?: 'true', FILTER_VALIDATE_BOOLEAN),
        'session_idle_minutes' => 30,
        'reset_token_minutes'  => 60,
        'ticket_key' => getenv('VELORA_TICKET_KEY') ?: '',
    ],
    'smtp' => [
        'enabled'     => filter_var(getenv('VELORA_SMTP_ENABLED') ?: 'false', FILTER_VALIDATE_BOOLEAN),
        'host'        => getenv('VELORA_SMTP_HOST') ?: '',
        'port'        => (int) (getenv('VELORA_SMTP_PORT') ?: 587),
        'encryption'  => strtolower(getenv('VELORA_SMTP_ENCRYPTION') ?: 'tls'),
        'username'    => getenv('VELORA_SMTP_USERNAME') ?: '',
        'password'    => getenv('VELORA_SMTP_PASSWORD') ?: '',
        'from_email'  => getenv('VELORA_SMTP_FROM_EMAIL') ?: 'no-reply@velora.test',
        'from_name'   => getenv('VELORA_SMTP_FROM_NAME') ?: 'VELORA',
        'timeout'     => (int) (getenv('VELORA_SMTP_TIMEOUT') ?: 15),
        'verify_peer' => filter_var(getenv('VELORA_SMTP_VERIFY_PEER') ?: 'true', FILTER_VALIDATE_BOOLEAN),
    ],
];
