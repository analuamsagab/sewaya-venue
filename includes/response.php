<?php
declare(strict_types=1);

function json_ok(mixed $data = null, string $message = 'OK'): never
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(
        ['ok' => true, 'data' => $data, 'message' => $message],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

/**
 * Kirim respons sukses ke client, tetapi biarkan request melanjutkan proses
 * yang lambat setelah koneksi HTTP dilepas.
 *
 * Return false jika SAPI tidak mendukung pemisahan respons dan pekerjaan;
 * pemanggil harus memakai json_ok() biasa sebagai fallback sinkron.
 */
function json_ok_awal(mixed $data = null, string $message = 'OK'): bool
{
    $bisaLepasRespons = function_exists('fastcgi_finish_request')
        || PHP_SAPI === 'apache2handler';

    if (!$bisaLepasRespons) {
        return false;
    }

    ignore_user_abort(true);

    // Lepaskan lock sesi agar request lain pada sesi yang sama tidak ikut menunggu.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $body = json_encode(
        ['ok' => true, 'data' => $data, 'message' => $message],
        JSON_UNESCAPED_UNICODE
    );
    if ($body === false) {
        $body = '{"ok":true,"data":null,"message":"OK"}';
    }

    header('Content-Type: application/json; charset=utf-8');
    header('Content-Length: ' . strlen($body));
    header('Connection: close');
    echo $body;

    // Kirim semua output buffer sebelum menyelesaikan respons FastCGI atau
    // flush Apache mod_php.
    while (ob_get_level() > 0) {
        $level = ob_get_level();
        if (!@ob_end_flush() && ob_get_level() >= $level) {
            break;
        }
    }

    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
        return true;
    }

    flush();
    return true;
}

function json_error(string $message, array $errors = [], int $status = 422): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(
        ['ok' => false, 'data' => null, 'message' => $message, 'errors' => $errors],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

function json_input(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return $_POST;
    }

    $decoded = json_decode($raw, true);

    return is_array($decoded) ? $decoded : $_POST;
}
