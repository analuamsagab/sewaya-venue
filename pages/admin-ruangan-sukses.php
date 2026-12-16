<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$idRoom = pemesanan_integer($_GET['id'] ?? null);
$hasil = is_string($_GET['hasil'] ?? null) ? (string) $_GET['hasil'] : 'diperbarui';
if (!in_array($hasil, ['ditambahkan', 'diperbarui', 'status', 'diaktifkan', 'dinonaktifkan'], true)) {
    $hasil = 'diperbarui';
}
if ($idRoom === false) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
$stmt = db()->prepare(
    'SELECT id_room, nama, kapasitas, harga_per_jam, harga_per_hari, corkage_fee,
            foto, status, aktif, updated_at
     FROM room WHERE id_room = ? LIMIT 1'
);
$stmt->execute([(int) $idRoom]);
$ruangan = $stmt->fetch();
if (!$ruangan) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

$judulHasil = match ($hasil) {
    'ditambahkan' => 'Ruangan Berhasil Ditambahkan',
    'status' => 'Status Ketersediaan Berhasil Diubah',
    'diaktifkan' => 'Ruangan Berhasil Diaktifkan',
    'dinonaktifkan' => 'Ruangan Berhasil Dinonaktifkan',
    default => 'Perubahan Data Ruangan Berhasil Disimpan',
};
$pesanHasil = match ($hasil) {
    'ditambahkan' => 'Ruangan baru telah ditambahkan dan dapat dikelola untuk pemesanan.',
    'status' => 'Status ketersediaan ruangan berhasil diperbarui. Pemesanan yang sudah disetujui tetap tersimpan.',
    'diaktifkan' => 'Ruangan kembali aktif. Pemesanan baru mengikuti status ketersediaan yang tersimpan.',
    'dinonaktifkan' => 'Ruangan dinonaktifkan untuk pemesanan baru; seluruh riwayat tetap tersimpan.',
    default => 'Data ruangan dan tarif terbaru telah diperbarui. Tarif berlaku untuk pemesanan baru.',
};

halaman_mulai($judulHasil, 'page-admin-rooms page-admin-room-success', ['/assets/css/pages/admin-ruangan.css']);
?>
<div class="app">
    <?= sidebar('admin-ruangan-sukses') ?>
    <div class="app__main">
        <?= topbar('Pengelolaan Data Ruangan') ?>
        <main class="content admin-room-content admin-room-content--narrow">
            <nav class="admin-room-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('admin-ruangan')) ?>">Pengelolaan</a><?= ikon('chevron-right', 'icon icon--sm') ?>
                <a href="<?= e(url('admin-ruangan')) ?>">Ruangan</a><?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Konfirmasi Simpan</span>
            </nav>
            <section class="admin-room-success-card">
                <div class="admin-room-success-card__icon"><?= ikon('circle-check', 'icon') ?></div>
                <h1><?= e($judulHasil) ?></h1>
                <p><?= e($pesanHasil) ?></p>
                <div class="admin-room-confirm-summary">
                    <img src="<?= e(foto_ruangan((string) ($ruangan['foto'] ?? ''))) ?>" alt="">
                    <div><strong><?= e((string) $ruangan['nama']) ?></strong><small><?= (int) $ruangan['kapasitas'] ?> orang · 08.00–17.00 WIB</small></div>
                    <span class="admin-room-status admin-room-status--<?= !(bool) $ruangan['aktif'] ? 'inactive' : (strtolower((string) $ruangan['status']) === 'tersedia' ? 'available' : 'unavailable') ?>"><?= !(bool) $ruangan['aktif'] ? 'Nonaktif' : e(label_status_ruangan((string) $ruangan['status'])) ?></span>
                </div>
                <div class="admin-room-success-facts">
                    <div><span>Tarif per jam</span><strong><?= e(rupiah((string) $ruangan['harga_per_jam'])) ?></strong></div>
                    <div><span>Tarif per hari</span><strong><?= $ruangan['harga_per_hari'] === null ? 'Belum diatur' : e(rupiah((string) $ruangan['harga_per_hari'])) ?></strong></div>
                    <div><span>Diperbarui</span><strong><?= e(tanggal_singkat((string) $ruangan['updated_at'])) ?> · <?= e(date('H.i', strtotime((string) $ruangan['updated_at']))) ?></strong></div>
                </div>
                <?php if (in_array($hasil, ['ditambahkan', 'diperbarui'], true)): ?>
                    <p class="admin-room-success-note"><?= ikon('info', 'icon icon--sm') ?> Pemesanan yang sudah dibuat tetap menggunakan tarif kontrak sebelumnya.</p>
                <?php endif; ?>
                <div class="admin-room-confirm-actions">
                    <a class="btn btn--quiet" href="<?= e(url('admin-ruangan-form', ['id' => (int) $idRoom])) ?>">Ubah Informasi Lagi</a>
                    <a class="btn btn--primary" href="<?= e(url('admin-ruangan')) ?>">Kembali ke Daftar Ruangan</a>
                </div>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
