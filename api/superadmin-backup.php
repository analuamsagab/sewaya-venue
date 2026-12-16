<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/includes/bootstrap.php';
header('Cache-Control: no-store, private');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_error('Metode tidak diizinkan.', [], 405);
}
csrf_require();

if (auth_user() === null || !auth_session_perbarui()) {
    json_error('Sesi Anda berakhir. Silakan masuk kembali.', [], 401);
}

try {
    $pdo = db();
    if (!auth_session_sinkronkan($pdo)) {
        json_error('Sesi akun tidak aktif. Silakan masuk kembali.', [], 401);
    }
} catch (Throwable $e) {
    error_log('[VELORA BACKUP] Gagal memverifikasi sesi: ' . $e->getMessage());
    json_error('Akun belum dapat diverifikasi. Coba lagi sebentar.', [], 503);
}

$aktor = auth_user();
if (!has_role('Superadmin')) {
    json_error('Aksi ini hanya tersedia untuk Superadmin.', [], 403);
}

$aksi = is_string($_GET['action'] ?? null) ? (string) $_GET['action'] : '';
$input = json_input();
set_time_limit(180);

if ($aksi === 'buat') {
    try {
        $hasil = superadmin_buat_backup($pdo, $aktor);
    } catch (Throwable $e) {
        error_log('[VELORA BACKUP] Gagal membuat backup: ' . $e->getMessage());
        json_error('Backup belum dapat dibuat. Periksa kapasitas penyimpanan dan coba lagi.', [], 500);
    }

    json_ok(
        ['redirect' => url('superadmin-backup')],
        'Backup ' . $hasil['nama_file'] . ' berhasil dibuat (' . superadmin_format_ukuran((int) $hasil['ukuran']) . ').'
    );
}

if ($aksi === 'pulihkan') {
    $idBackup = pemesanan_integer($input['id_backup'] ?? null);
    $konfirmasi = is_string($input['konfirmasi'] ?? null) ? trim($input['konfirmasi']) : '';
    if ($idBackup === false) {
        json_error('Backup tidak valid.', [], 422);
    }
    if ($konfirmasi !== 'PULIHKAN') {
        json_error('Ketik PULIHKAN untuk mengonfirmasi pemulihan data.', [
            'konfirmasi' => 'Konfirmasi tidak cocok.',
        ]);
    }

    try {
        $hasil = superadmin_pulihkan_backup($pdo, (int) $idBackup, $aktor);
    } catch (Throwable $e) {
        error_log('[VELORA BACKUP] Gagal memulihkan backup: ' . $e->getMessage());
        json_error('Pemulihan belum dapat diselesaikan. Periksa riwayat backup dan log sistem sebelum mencoba lagi.', [], 500);
    }

    json_ok(
        ['redirect' => url('superadmin-backup')],
        'Data berhasil dipulihkan dari ' . $hasil['nama_file'] . '. Backup pengaman: ' . $hasil['backup_pengaman'] . '.'
    );
}

json_error('Aksi backup tidak dikenal.', [], 404);
