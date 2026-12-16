<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/includes/bootstrap.php';
header('Cache-Control: no-store, private');

$aksi = (string) ($_GET['action'] ?? '');
$metode = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($metode !== 'POST') {
    json_error('Metode tidak diizinkan.', [], 405);
}
csrf_require();

$user = auth_user();
if ($user === null || !auth_session_perbarui()) {
    json_error('Silakan masuk untuk mengakses notifikasi.', [], 401);
}

try {
    $pdo = db();
    if (!auth_session_sinkronkan($pdo)) {
        json_error('Sesi akun tidak aktif. Silakan masuk kembali.', [], 401);
    }
    $user = auth_user();
} catch (Throwable $e) {
    error_log('[VELORA NOTIFIKASI] Gagal memverifikasi sesi: ' . $e->getMessage());
    json_error('Layanan belum dapat diakses. Coba lagi sebentar.', [], 503);
}

$idUser = (int) ($user['id_user'] ?? 0);
$role = (string) ($user['role'] ?? '');

if ($role !== 'User') {
    json_error('Notifikasi hanya dapat ditandai dibaca oleh pengguna.', [], 403);
}

switch ($aksi) {
    case 'tandai-dibaca':
        $input = json_input();
        $tipe = is_string($input['tipe'] ?? null) ? (string) $input['tipe'] : '';
        $idLog = pemesanan_integer($input['id_log'] ?? null);

        if (!in_array($tipe, notifikasi_tipe_pengguna(), true) || $idLog === false) {
            json_error('Notifikasi tidak valid.', [], 422);
        }

        try {
            $diubah = notifikasi_tandai_dibaca($pdo, $idUser, $tipe, (int) $idLog);
            $belumDibaca = notifikasi_jumlah_belum_dibaca($pdo, $idUser);
        } catch (Throwable $e) {
            error_log('[VELORA NOTIFIKASI] Gagal menandai notifikasi: ' . $e->getMessage());
            json_error('Notifikasi belum dapat ditandai. Coba lagi.', [], 500);
        }

        json_ok(
            ['diubah' => $diubah, 'belum_dibaca' => $belumDibaca],
            $diubah > 0 ? 'Notifikasi ditandai sudah dibaca.' : 'Notifikasi sudah dibaca.'
        );

    case 'tandai-semua':
        try {
            $diubah = notifikasi_tandai_semua_dibaca($pdo, $idUser);
        } catch (Throwable $e) {
            error_log('[VELORA NOTIFIKASI] Gagal menandai semua notifikasi: ' . $e->getMessage());
            json_error('Notifikasi belum dapat ditandai semua. Coba lagi.', [], 500);
        }

        json_ok(
            ['diubah' => $diubah, 'belum_dibaca' => 0, 'redirect' => url('notifikasi')],
            $diubah > 0 ? 'Semua notifikasi ditandai sudah dibaca.' : 'Semua notifikasi sudah dibaca.'
        );

    default:
        json_error('Aksi tidak dikenal.', [], 404);
}
