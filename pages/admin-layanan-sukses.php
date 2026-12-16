<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$jenis = is_string($_GET['jenis'] ?? null) && $_GET['jenis'] === 'konsumsi' ? 'konsumsi' : 'addon';
$id = pemesanan_integer($_GET['id'] ?? null);
$hasil = is_string($_GET['hasil'] ?? null) ? (string) $_GET['hasil'] : 'diperbarui';
if ($id === false || !in_array($hasil, ['ditambahkan', 'diperbarui', 'diaktifkan', 'dinonaktifkan'], true)) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
if ($jenis === 'addon') {
    $stmt = db()->prepare('SELECT nama, kategori, harga_satuan, satuan, stok_total, satuan_stok, stok_tak_terbatas, tersedia, aktif, perlu_verifikasi FROM service_addon WHERE id_addon = ?');
} else {
    $stmt = db()->prepare('SELECT nama, kategori, harga_per_porsi, minimum_porsi, aktif FROM consumption_package WHERE id_package = ?');
}
$stmt->execute([(int) $id]);
$item = $stmt->fetch();
if (!$item) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
$namaJenis = $jenis === 'addon' ? 'Fasilitas & Add-on' : 'Paket Konsumsi';
$subjek = $hasil === 'ditambahkan' ? 'berhasil ditambahkan'
    : ($hasil === 'diaktifkan' ? 'berhasil diaktifkan'
        : ($hasil === 'dinonaktifkan' ? 'berhasil dinonaktifkan' : 'berhasil diperbarui'));
$message = match ($hasil) {
    'ditambahkan' => 'Data layanan baru sudah tersimpan.',
    'diaktifkan' => 'Layanan tersedia kembali untuk pemesanan baru.',
    'dinonaktifkan' => 'Layanan disembunyikan dari pemesanan baru; riwayat tetap tersimpan.',
    default => 'Perubahan harga, stok, dan informasi hanya berlaku untuk pemesanan baru.',
};
$kelasStatus = $jenis === 'addon'
    ? ((bool) $item['perlu_verifikasi'] ? 'review' : (!(bool) $item['aktif'] ? 'inactive' : ((bool) $item['tersedia'] ? 'available' : 'unavailable')))
    : ((bool) $item['aktif'] ? 'available' : 'inactive');
$labelStatus = $jenis === 'addon'
    ? ((bool) $item['perlu_verifikasi'] ? 'Perlu ditinjau' : (!(bool) $item['aktif'] ? 'Nonaktif' : ((bool) $item['tersedia'] ? 'Tersedia' : 'Tidak tersedia')))
    : ((bool) $item['aktif'] ? 'Tersedia' : 'Nonaktif');

halaman_mulai('Data ' . $namaJenis . ' Berhasil Disimpan', 'page-admin-services', ['/assets/css/pages/admin-layanan.css']);
?>
<div class="app">
    <?= sidebar('admin-layanan-sukses') ?>
    <div class="app__main">
        <?= topbar('Pengelolaan Layanan') ?>
        <main class="content admin-service-content admin-service-content--narrow">
            <nav class="admin-service-breadcrumb" aria-label="Breadcrumb"><a href="<?= e(url('admin-layanan', ['jenis' => $jenis])) ?>">Pengelolaan</a><?= ikon('chevron-right', 'icon icon--sm') ?><span><?= e($namaJenis) ?></span><?= ikon('chevron-right', 'icon icon--sm') ?><span aria-current="page">Konfirmasi Simpan</span></nav>
            <section class="admin-service-success-card">
                <span class="admin-service-confirm-icon admin-service-confirm-icon--success"><?= ikon('circle-check', 'icon') ?></span>
                <h1><?= e($namaJenis) ?> <?= e($subjek) ?></h1>
                <p><?= e($message) ?></p>
                <div class="admin-service-confirm-summary">
                    <strong><?= e((string) $item['nama']) ?></strong>
                    <span><?= e((string) ($item['kategori'] ?? '')) ?></span>
                    <?php if ($jenis === 'addon'): ?>
                        <span>Harga referensi <?= e(rupiah((string) $item['harga_satuan'])) ?> / <?= e((string) $item['satuan']) ?></span>
                        <span><?= (bool) $item['stok_tak_terbatas'] ? 'Stok tak terbatas' : (int) $item['stok_total'] . ' ' . e((string) $item['satuan_stok']) ?></span>
                    <?php else: ?>
                        <span><?= $item['harga_per_porsi'] === null ? 'Harga ditinjau Admin' : e(rupiah((string) $item['harga_per_porsi'])) . ' / porsi' ?> · minimum <?= (int) $item['minimum_porsi'] ?> porsi</span>
                    <?php endif; ?>
                    <span class="admin-service-status admin-service-status--<?= e($kelasStatus) ?>"><?= e($labelStatus) ?></span>
                </div>
                <div class="admin-service-form-actions">
                    <a class="btn btn--quiet" href="<?= e(url('admin-layanan-form', ['jenis' => $jenis, 'id' => (int) $id])) ?>">Ubah Data Lagi</a>
                    <a class="btn btn--primary" href="<?= e(url('admin-layanan', ['jenis' => $jenis])) ?>">Kembali ke Daftar</a>
                </div>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
