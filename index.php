<?php
declare(strict_types=1);

define('APP_ROOT', __DIR__);

require APP_ROOT . '/includes/bootstrap.php';

$halaman = (string) ($_GET['page'] ?? 'beranda');
if (array_key_exists('q', $_GET) && !array_key_exists('page', $_GET)) {
    $halaman = 'simulasi-qris';
}

/**
 * Daftar putih halaman. Tidak ada include dari nilai $_GET secara langsung.
 * Halaman baru harus didaftarkan di sini.
 */
$daftarHalaman = [
    'beranda'    => 'pages/beranda.php',
    'login'      => 'pages/auth/login.php',
    'register'   => 'pages/auth/register.php',
    'lupa-sandi' => 'pages/auth/lupa-sandi.php',
    'sandi-baru' => 'pages/auth/sandi-baru.php',
    'profil' => 'pages/profil.php',
    'profil-informasi' => 'pages/profil-informasi.php',
    'profil-sandi' => 'pages/profil-sandi.php',
    'profil-sandi-berhasil' => 'pages/profil-sandi-berhasil.php',
    'dashboard'  => 'pages/dashboard.php',
    'katalog'    => 'pages/katalog.php',
    'ruangan'    => 'pages/ruangan.php',
    'pemesanan'  => 'pages/pemesanan.php',
    'konfirmasi-pemesanan' => 'pages/konfirmasi-pemesanan.php',
    'detail-pemesanan' => 'pages/detail-pemesanan.php',
    'rating' => 'pages/rating.php',
    'beri-rating' => 'pages/beri-rating.php',
    'pembayaran' => 'pages/pembayaran.php',
    'simulasi-qris' => 'pages/simulasi-qris.php',
    'pelaporan' => 'pages/pelaporan.php',
    'laporan-buat' => 'pages/laporan-buat.php',
    'laporan-daftar' => 'pages/laporan-daftar.php',
    'laporan-detail' => 'pages/laporan-detail.php',
    'denda' => 'pages/denda.php',
    'notifikasi' => 'pages/notifikasi.php',
    'admin-pemesanan' => 'pages/admin-pemesanan.php',
    'admin-pemesanan-detail' => 'pages/admin-pemesanan-detail.php',
    'admin-pemesanan-tolak' => 'pages/admin-pemesanan-tolak.php',
    'admin-riwayat-persetujuan' => 'pages/admin-riwayat-persetujuan.php',
    'admin-jadwal' => 'pages/admin-jadwal.php',
    'admin-scan-tiket' => 'pages/admin-scan-tiket.php',
    'admin-ruangan' => 'pages/admin-ruangan.php',
    'admin-ruangan-form' => 'pages/admin-ruangan-form.php',
    'admin-ruangan-status' => 'pages/admin-ruangan-status.php',
    'admin-ruangan-aktivasi' => 'pages/admin-ruangan-aktivasi.php',
    'admin-ruangan-sukses' => 'pages/admin-ruangan-sukses.php',
    'admin-layanan' => 'pages/admin-layanan.php',
    'admin-layanan-form' => 'pages/admin-layanan-form.php',
    'admin-layanan-status' => 'pages/admin-layanan-status.php',
    'admin-layanan-sukses' => 'pages/admin-layanan-sukses.php',
    'admin-vendor' => 'pages/admin-vendor.php',
    'admin-pembayaran' => 'pages/admin-pembayaran.php',
    'admin-pembayaran-detail' => 'pages/admin-pembayaran-detail.php',
    'admin-denda-catat' => 'pages/admin-denda-catat.php',
    'admin-rating' => 'pages/admin-rating.php',
    'admin-rating-riwayat' => 'pages/admin-rating-riwayat.php',
    'admin-rating-detail' => 'pages/admin-rating-detail.php',
    'admin-activity' => 'pages/admin-activity.php',
    'admin-profil' => 'pages/admin-profil.php',
    'superadmin-profil' => 'pages/superadmin-profil.php',
    'superadmin-akun' => 'pages/superadmin-akun.php',
    'superadmin-akun-form' => 'pages/superadmin-akun-form.php',
    'superadmin-akun-akses' => 'pages/superadmin-akun-akses.php',
    'superadmin-konfigurasi' => 'pages/superadmin-konfigurasi.php',
    'superadmin-backup' => 'pages/superadmin-backup.php',
    'bayar-denda' => 'pages/bayar-denda.php',
];

if (!isset($daftarHalaman[$halaman])) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

require APP_ROOT . '/' . $daftarHalaman[$halaman];
