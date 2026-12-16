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
    error_log('[VELORA KONFIGURASI] Gagal memverifikasi sesi: ' . $e->getMessage());
    json_error('Akun belum dapat diverifikasi. Coba lagi sebentar.', [], 503);
}

$aktor = auth_user();
if (!has_role('Superadmin')) {
    json_error('Aksi ini hanya tersedia untuk Superadmin.', [], 403);
}

$aksi = is_string($_GET['action'] ?? null) ? (string) $_GET['action'] : '';
$input = json_input();

if ($aksi !== 'simpan') {
    json_error('Aksi konfigurasi tidak dikenal.', [], 404);
}

$tab = is_string($input['tab'] ?? null) ? (string) $input['tab'] : '';
if (!in_array($tab, ['aplikasi', 'pemesanan', 'diskon'], true)) {
    json_error('Bagian konfigurasi tidak valid.', [], 422);
}

$ambil = static fn (string $kunci): string => is_string($input[$kunci] ?? null) ? trim((string) $input[$kunci]) : '';
$centang = static fn (string $kunci): string => ($input[$kunci] ?? null) === '1' ? '1' : '0';
$errors = [];
$nilai = [];

if ($tab === 'aplikasi') {
    $namaPlatform = $ambil('nama_platform');
    $email = mb_strtolower($ambil('email_notifikasi'));
    $zona = $ambil('zona_waktu');
    $jamBukaWd = $ambil('jam_buka_weekday');
    $jamTutupWd = $ambil('jam_tutup_weekday');
    $jamBukaWe = $ambil('jam_buka_weekend');
    $jamTutupWe = $ambil('jam_tutup_weekend');
    $polaJam = '/\A(?:[01]\d|2[0-3]):[0-5]\d\z/';

    if (mb_strlen($namaPlatform) < 2 || mb_strlen($namaPlatform) > 100 || preg_match('/\p{C}/u', $namaPlatform) === 1) {
        $errors['nama_platform'] = 'Nama platform 2 sampai 100 karakter.';
    }
    if (!valid_email($email) || mb_strlen($email) > 100) {
        $errors['email_notifikasi'] = 'Format email notifikasi tidak valid.';
    }
    if ($zona !== 'Asia/Jakarta') {
        $errors['zona_waktu'] = 'Zona waktu aplikasi menggunakan WIB (Asia/Jakarta).';
    }
    foreach ([
        'jam_buka_weekday' => $jamBukaWd,
        'jam_tutup_weekday' => $jamTutupWd,
        'jam_buka_weekend' => $jamBukaWe,
        'jam_tutup_weekend' => $jamTutupWe,
    ] as $kunci => $jam) {
        if (preg_match($polaJam, $jam) !== 1) {
            $errors[$kunci] = 'Gunakan format jam HH:MM.';
        }
    }
    if (!isset($errors['jam_buka_weekday'], $errors['jam_tutup_weekday']) && $jamBukaWd >= $jamTutupWd) {
        $errors['jam_tutup_weekday'] = 'Jam tutup harus setelah jam buka.';
    }
    if (!isset($errors['jam_buka_weekend'], $errors['jam_tutup_weekend']) && $jamBukaWe >= $jamTutupWe) {
        $errors['jam_tutup_weekend'] = 'Jam tutup harus setelah jam buka.';
    }
    if ($errors !== []) {
        json_error('Periksa kembali konfigurasi aplikasi.', $errors);
    }

    $nilai = [
        'nama_platform' => $namaPlatform,
        'email_notifikasi' => $email,
        'zona_waktu' => 'Asia/Jakarta',
        'maintenance_mode' => $centang('maintenance_mode'),
        'jam_buka_weekday' => $jamBukaWd,
        'jam_tutup_weekday' => $jamTutupWd,
        'jam_buka_weekend' => $jamBukaWe,
        'jam_tutup_weekend' => $jamTutupWe,
        'tutup_hari_libur' => $centang('tutup_hari_libur'),
    ];
}

if ($tab === 'pemesanan') {
    $durasi = filter_var($ambil('batas_durasi_jam'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]);
    $hari = filter_var($ambil('batas_pemesanan_hari'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);
    $bayar = filter_var($ambil('batas_bayar_jam'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 168]]);

    if ($durasi === false) {
        $errors['batas_durasi_jam'] = 'Batas durasi 1 sampai 12 jam.';
    }
    if ($hari === false) {
        $errors['batas_pemesanan_hari'] = 'Batas pemesanan 1 sampai 365 hari ke depan.';
    }
    if ($bayar === false) {
        $errors['batas_bayar_jam'] = 'Batas pembayaran 1 sampai 168 jam.';
    }
    if ($errors !== []) {
        json_error('Periksa kembali konfigurasi pemesanan.', $errors);
    }

    $nilai = [
        'batas_durasi_jam' => (string) $durasi,
        'batas_pemesanan_hari' => (string) $hari,
        'batas_bayar_jam' => (string) $bayar,
    ];
}

if ($tab === 'diskon') {
    $aktif = $centang('diskon_aktif');
    $minimal = filter_var($ambil('diskon_minimal_jam'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 24]]);
    $persenHarian = filter_var($ambil('diskon_persen_harian'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
    $persenFullDay = filter_var($ambil('diskon_persen_full_day'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
    $persenMultihari = filter_var($ambil('diskon_persen_multihari'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
    $persenMingguan = filter_var($ambil('diskon_persen_mingguan'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
    $toleransi = filter_var($ambil('toleransi_keterlambatan_menit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 240]]);
    $tarif = filter_var($ambil('tarif_denda_per_jam'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000000]]);
    $keterangan = $ambil('diskon_keterangan');

    if ($aktif === '1' && $minimal === false) {
        $errors['diskon_minimal_jam'] = 'Durasi minimum diskon 1 sampai 24 jam.';
    }
    foreach ([
        'diskon_persen_harian' => $persenHarian,
        'diskon_persen_full_day' => $persenFullDay,
        'diskon_persen_multihari' => $persenMultihari,
        'diskon_persen_mingguan' => $persenMingguan,
    ] as $kunci => $persen) {
        if ($aktif === '1' && $persen === false) {
            $errors[$kunci] = 'Persentase diskon 0 sampai 100.';
        }
    }
    if ($toleransi === false) {
        $errors['toleransi_keterlambatan_menit'] = 'Toleransi 0 sampai 240 menit.';
    }
    if ($tarif === false) {
        $errors['tarif_denda_per_jam'] = 'Tarif denda tidak valid.';
    }
    if (mb_strlen($keterangan) > 255) {
        $errors['diskon_keterangan'] = 'Keterangan maksimal 255 karakter.';
    }
    if ($errors !== []) {
        json_error('Periksa kembali konfigurasi diskon dan denda.', $errors);
    }

    $nilai = [
        'diskon_aktif' => $aktif,
        'diskon_minimal_jam' => (string) ($minimal === false ? 4 : $minimal),
        'diskon_persen_harian' => (string) ($persenHarian === false ? 5 : $persenHarian),
        'diskon_persen_full_day' => (string) ($persenFullDay === false ? 10 : $persenFullDay),
        'diskon_persen_multihari' => (string) ($persenMultihari === false ? 10 : $persenMultihari),
        'diskon_persen_mingguan' => (string) ($persenMingguan === false ? 15 : $persenMingguan),
        'diskon_keterangan' => $keterangan,
        'toleransi_keterlambatan_menit' => (string) $toleransi,
        'tarif_denda_per_jam' => (string) $tarif,
    ];
}

try {
    $pdo->beginTransaction();
    superadmin_simpan_pengaturan($pdo, $nilai);
    profil_catat_aktivitas($pdo, $aktor, 'Konfigurasi sistem diperbarui', [
        'bagian' => $tab,
        'jumlah_pengaturan' => count($nilai),
    ]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[VELORA KONFIGURASI] Gagal menyimpan konfigurasi: ' . $e->getMessage());
    json_error('Konfigurasi belum dapat disimpan. Coba lagi.', [], 500);
}

json_ok(
    ['redirect' => url('superadmin-konfigurasi', ['tab' => $tab])],
    'Konfigurasi berhasil disimpan.'
);
