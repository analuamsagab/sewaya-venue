<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$jenis = is_string($_GET['jenis'] ?? null) && $_GET['jenis'] === 'konsumsi' ? 'konsumsi' : 'addon';
$id = pemesanan_integer($_GET['id'] ?? null);
$aksi = is_string($_GET['aksi'] ?? null) ? (string) $_GET['aksi'] : '';
if ($id === false || !in_array($aksi, ['aktifkan', 'nonaktifkan'], true)) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

if ($jenis === 'addon') {
    $stmt = db()->prepare('SELECT * FROM service_addon WHERE id_addon = ? LIMIT 1');
} else {
    $stmt = db()->prepare('SELECT * FROM consumption_package WHERE id_package = ? LIMIT 1');
}
$stmt->execute([(int) $id]);
$item = $stmt->fetch();
if (!$item) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
$aktifkan = $aksi === 'aktifkan';
$judul = $aktifkan
    ? ($jenis === 'addon' ? 'Aktifkan Fasilitas' : 'Aktifkan Paket Konsumsi')
    : ($jenis === 'addon' ? 'Nonaktifkan Fasilitas' : 'Nonaktifkan Paket Konsumsi');
$urlDaftar = url('admin-layanan', ['jenis' => $jenis]);
$endpoint = '/api/admin-layanan.php?action=' . ($jenis === 'addon' ? 'addon-' : 'paket-') . $aksi;

halaman_mulai($judul, 'page-admin-services', ['/assets/css/pages/admin-layanan.css']);
?>
<div class="app">
    <?= sidebar('admin-layanan-status') ?>
    <div class="app__main">
        <?= topbar('Pengelolaan Layanan') ?>
        <main class="content admin-service-content admin-service-content--narrow">
            <nav class="admin-service-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e($urlDaftar) ?>">Pengelolaan</a><?= ikon('chevron-right', 'icon icon--sm') ?>
                <a href="<?= e($urlDaftar) ?>">Pengelolaan Layanan</a><?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page"><?= e($judul) ?></span>
            </nav>
            <section class="admin-service-confirm-card">
                <span class="admin-service-confirm-icon admin-service-confirm-icon--<?= $aktifkan ? 'activate' : 'deactivate' ?>"><?= ikon($aktifkan ? 'eye' : 'eye-off', 'icon') ?></span>
                <h1><?= e($judul) ?></h1>
                <p><?= $aktifkan
                    ? 'Layanan akan ditampilkan kembali untuk pemesanan baru. Pastikan harga dan stok sudah sesuai.'
                    : 'Layanan tidak dapat dihapus permanen. Menonaktifkan hanya menyembunyikannya dari pilihan pemesanan baru; snapshot booking lama tetap tersimpan.' ?></p>
                <div class="admin-service-confirm-summary">
                    <strong><?= e((string) $item['nama']) ?></strong>
                    <span><?= $jenis === 'addon'
                        ? e((string) $item['kategori']) . ' · ' . e(rupiah((string) $item['harga_satuan'])) . ' / ' . e((string) $item['satuan'])
                        : e((string) ($item['kategori'] ?? 'Belum diatur')) . ' · ' . ((($item['harga_per_porsi'] ?? null) === null) ? 'Harga ditinjau Admin' : e(rupiah((string) $item['harga_per_porsi'])) . ' / porsi') ?></span>
                    <?php if ($jenis === 'addon'): ?><span><?= (bool) $item['stok_tak_terbatas'] ? 'Stok tak terbatas' : (int) $item['stok_total'] . ' ' . e((string) $item['satuan_stok']) ?></span><?php else: ?><span>Minimum <?= (int) $item['minimum_porsi'] ?> porsi</span><?php endif; ?>
                </div>
                <?php if ($aktifkan && $jenis === 'addon' && (bool) $item['perlu_verifikasi']): ?>
                    <div class="admin-service-alert admin-service-alert--warning" role="status">Data impor belum ditinjau. Buka Ubah Data, konfirmasi pemeriksaan, lalu aktifkan add-on.</div>
                    <div class="admin-service-form-actions"><a class="btn btn--primary" href="<?= e(url('admin-layanan-form', ['jenis' => 'addon', 'id' => (int) $id])) ?>">Tinjau Data Add-on</a></div>
                <?php else: ?>
                    <ul class="admin-service-confirm-list">
                        <?php if ($aktifkan): ?>
                            <li><?= ikon('check', 'icon icon--sm') ?> Layanan tersedia kembali untuk pemesanan baru.</li>
                            <li><?= ikon('check', 'icon icon--sm') ?> Riwayat dan snapshot booking lama tidak berubah.</li>
                        <?php else: ?>
                            <li><?= ikon('check', 'icon icon--sm') ?> Item yang sudah tercantum pada booking tetap tersimpan.</li>
                            <li><?= ikon('check', 'icon icon--sm') ?> Data tidak dihapus permanen dan dapat diaktifkan kembali.</li>
                        <?php endif; ?>
                    </ul>
                    <form class="admin-service-status-form" method="post" action="<?= e($endpoint) ?>" data-ajax>
                        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                        <?php if ($jenis === 'addon'): ?><input type="hidden" name="id_addon" value="<?= (int) $id ?>"><?php else: ?><input type="hidden" name="id_package" value="<?= (int) $id ?>"><?php endif; ?>
                        <?php if ($aktifkan && $jenis === 'addon'): ?>
                            <div class="admin-service-fields admin-service-fields--two">
                                <label class="admin-service-field"><span>Jumlah Stok Saat Diaktifkan</span><input type="number" name="stok_total" min="0" max="1000000" step="1" value="<?= (int) $item['stok_total'] ?>"></label>
                                <label class="admin-service-toggle"><input type="hidden" name="stok_tak_terbatas" value="0"><input type="checkbox" name="stok_tak_terbatas" value="1" data-stock-unlimited<?= (bool) $item['stok_tak_terbatas'] ? ' checked' : '' ?>><span>Stok tak terbatas</span></label>
                            </div>
                        <?php endif; ?>
                        <label class="admin-service-field"><span>Catatan <?= $aktifkan ? 'Aktivasi' : 'Penonaktifan' ?> <small>Opsional</small></span><input type="text" name="catatan" maxlength="255" placeholder="Tambahkan alasan atau catatan"></label>
                        <div class="admin-service-form-actions">
                            <div data-form-alert class="alert" role="alert" hidden></div>
                            <a class="btn btn--quiet" href="<?= e($urlDaftar) ?>">Batalkan</a>
                            <button class="btn <?= $aktifkan ? 'btn--primary' : 'btn--danger' ?>" type="submit"><?= e($judul) ?></button>
                        </div>
                    </form>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
