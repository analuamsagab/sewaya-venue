<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$jenis = is_string($_GET['jenis'] ?? null) && $_GET['jenis'] === 'konsumsi' ? 'konsumsi' : 'addon';
$idRaw = array_key_exists('id', $_GET) ? pemesanan_integer($_GET['id']) : null;
if ($idRaw === false) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
$id = $idRaw === null ? null : (int) $idRaw;
$item = null;
if ($id !== null) {
    if ($jenis === 'addon') {
        $stmt = db()->prepare('SELECT * FROM service_addon WHERE id_addon = ? LIMIT 1');
    } else {
        $stmt = db()->prepare('SELECT * FROM consumption_package WHERE id_package = ? LIMIT 1');
    }
    $stmt->execute([$id]);
    $item = $stmt->fetch() ?: null;
    if ($item === null) {
        http_response_code(404);
        require APP_ROOT . '/pages/404.php';
        exit;
    }
}

$judul = $jenis === 'addon'
    ? ($item === null ? 'Tambah Fasilitas & Add-on Baru' : 'Ubah Data: ' . (string) $item['nama'])
    : ($item === null ? 'Tambah Paket Konsumsi Baru' : 'Ubah Informasi Paket Konsumsi');
$statusUrl = $item === null ? null : url('admin-layanan-status', [
    'jenis' => $jenis,
    'id' => $id,
    'aksi' => (bool) $item['aktif'] ? 'nonaktifkan' : 'aktifkan',
]);

halaman_mulai($judul, 'page-admin-services', ['/assets/css/pages/admin-layanan.css']);
?>
<div class="app">
    <?= sidebar('admin-layanan-form') ?>
    <div class="app__main">
        <?= topbar('Pengelolaan Layanan') ?>
        <main class="content admin-service-content admin-service-content--form">
            <nav class="admin-service-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('admin-layanan')) ?>">Pengelolaan</a><?= ikon('chevron-right', 'icon icon--sm') ?>
                <a href="<?= e(url('admin-layanan', ['jenis' => $jenis])) ?>">Pengelolaan Layanan</a><?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page"><?= e($item === null ? ($jenis === 'addon' ? 'Tambah Fasilitas' : 'Tambah Paket') : 'Ubah Informasi') ?></span>
            </nav>
            <a class="admin-service-back" href="<?= e(url('admin-layanan', ['jenis' => $jenis])) ?>"><?= ikon('chevron-left', 'icon icon--sm') ?> Kembali ke Daftar <?= $jenis === 'addon' ? 'Fasilitas' : 'Paket Konsumsi' ?></a>
            <header class="admin-service-heading">
                <div><h1><?= e($judul) ?></h1><p><?= $jenis === 'addon' ? 'Atur perlengkapan acara, referensi harga, satuan, dan inventaris global yang dapat digunakan lintas ruangan.' : 'Atur menu, harga per porsi, minimum pesanan, dan status paket konsumsi.' ?></p></div>
                <?php if ($item !== null): ?>
                    <?php
                    $kelasStatusHeader = $jenis === 'addon'
                        ? ((bool) $item['perlu_verifikasi'] ? 'review' : (!(bool) $item['aktif'] ? 'inactive' : ((bool) $item['tersedia'] ? 'available' : 'unavailable')))
                        : ((bool) $item['aktif'] ? 'available' : 'inactive');
                    $labelStatusHeader = $jenis === 'addon'
                        ? ((bool) $item['perlu_verifikasi'] ? 'Perlu ditinjau' : (!(bool) $item['aktif'] ? 'Nonaktif' : ((bool) $item['tersedia'] ? 'Tersedia' : 'Tidak tersedia')))
                        : ((bool) $item['aktif'] ? 'Tersedia' : 'Nonaktif');
                    ?>
                    <span class="admin-service-status admin-service-status--<?= e($kelasStatusHeader) ?>"><?= e($labelStatusHeader) ?></span>
                <?php endif; ?>
            </header>

            <?php if ($jenis === 'addon'): ?>
                <?php if ((bool) ($item['perlu_verifikasi'] ?? false)): ?>
                    <div class="admin-service-alert admin-service-alert--warning" role="status">
                        <?= ikon('info', 'icon icon--sm') ?> Data ini digabung dari add-on demo per ruangan.<?php if ((bool) $item['konflik_data']): ?> Ada perbedaan satuan atau harga pada data lama dengan nama yang sama.<?php endif; ?> Periksa nama, tarif, satuan, dan stok sebelum mengonfirmasi agar tersedia untuk pemesanan baru.
                    </div>
                <?php endif; ?>
                <form class="admin-service-form" method="post" action="/api/admin-layanan.php?action=addon-simpan" data-ajax>
                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                    <?php if ($id !== null): ?><input type="hidden" name="id_addon" value="<?= $id ?>"><?php endif; ?>
                    <section class="admin-service-card">
                        <div class="admin-service-card__heading"><h2>Informasi &amp; Harga Satuan</h2><p>Harga add-on menjadi referensi; harga final pemesanan tetap ditinjau Admin.</p></div>
                        <div class="admin-service-fields">
                            <label class="admin-service-field"><span>Nama Fasilitas / Add-on</span><input type="text" name="nama" minlength="2" maxlength="100" required value="<?= e((string) ($item['nama'] ?? '')) ?>" placeholder="Contoh: Mikrofon Nirkabel UHF"></label>
                            <label class="admin-service-field"><span>Kategori Layanan</span><input type="text" name="kategori" maxlength="60" required value="<?= e((string) ($item['kategori'] ?? '')) ?>" placeholder="Contoh: Audio Visual"></label>
                            <label class="admin-service-field admin-service-field--wide"><span>Deskripsi Fasilitas</span><textarea name="deskripsi" rows="4" maxlength="3000" placeholder="Jelaskan spesifikasi atau cakupan layanan..."><?= e((string) ($item['deskripsi'] ?? '')) ?></textarea></label>
                            <label class="admin-service-field"><span>Harga Satuan (Rp)</span><input type="number" name="harga_satuan" min="0" max="9999999999" step="1" required value="<?= e((string) ($item['harga_satuan'] ?? '')) ?>" placeholder="120000"></label>
                            <label class="admin-service-field"><span>Satuan Penagihan</span><input type="text" name="satuan" maxlength="30" required value="<?= e((string) ($item['satuan'] ?? '')) ?>" placeholder="per sesi"></label>
                        </div>
                    </section>
                    <section class="admin-service-card">
                        <div class="admin-service-card__heading"><h2>Stok &amp; Ketersediaan</h2><p>Stok dikelola sebagai satu inventaris bersama untuk pemesanan di semua ruangan.</p></div>
                        <label class="admin-service-toggle"><input type="hidden" name="stok_tak_terbatas" value="0"><input type="checkbox" name="stok_tak_terbatas" value="1" data-stock-unlimited<?= (bool) ($item['stok_tak_terbatas'] ?? false) ? ' checked' : '' ?>><span>Stok tak terbatas</span></label>
                        <div class="admin-service-fields admin-service-fields--two">
                            <label class="admin-service-field"><span>Jumlah Stok</span><input type="number" name="stok_total" min="0" max="1000000" step="1" value="<?= e((string) ($item['stok_total'] ?? '')) ?>" placeholder="10" data-stock-total<?= (bool) ($item['stok_tak_terbatas'] ?? false) ? ' disabled' : '' ?>></label>
                            <label class="admin-service-field"><span>Satuan Stok</span><input type="text" name="satuan_stok" maxlength="30" required value="<?= e((string) ($item['satuan_stok'] ?? '')) ?>" placeholder="unit / porsi / set"></label>
                        </div>
                        <fieldset class="admin-service-choice-group">
                            <legend>Status Ketersediaan</legend>
                            <label class="admin-service-choice"><input type="radio" name="tersedia" value="1"<?= (bool) ($item['tersedia'] ?? true) ? ' checked' : '' ?>><span>Tersedia</span><small>Siap dipesan</small></label>
                            <label class="admin-service-choice"><input type="radio" name="tersedia" value="0"<?= array_key_exists('tersedia', $item ?? []) && !(bool) $item['tersedia'] ? ' checked' : '' ?>><span>Tidak tersedia</span><small>Ditutup sementara</small></label>
                        </fieldset>
                        <?php if ((bool) ($item['perlu_verifikasi'] ?? false)): ?>
                            <label class="admin-service-check"><input type="checkbox" name="konfirmasi_data" value="1" required> Saya sudah memeriksa dan mengonfirmasi data add-on ini.</label>
                        <?php endif; ?>
                    </section>
                    <div class="admin-service-form-actions">
                        <div data-form-alert class="alert" role="alert" hidden></div>
                        <a class="btn btn--quiet" href="<?= e(url('admin-layanan', ['jenis' => 'addon'])) ?>">Batalkan</a>
                        <button class="btn btn--primary" type="submit"><?= $item === null ? 'Simpan Fasilitas' : 'Simpan Perubahan' ?></button>
                    </div>
                    <?php if ($statusUrl !== null): ?><a class="admin-service-danger-link" href="<?= e($statusUrl) ?>"><?= (bool) $item['aktif'] ? 'Nonaktifkan Fasilitas' : 'Aktifkan Fasilitas' ?></a><?php endif; ?>
                </form>
            <?php else: ?>
                <form class="admin-service-form admin-service-form--package" method="post" action="/api/admin-layanan.php?action=paket-simpan" data-ajax>
                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                    <?php if ($id !== null): ?><input type="hidden" name="id_package" value="<?= $id ?>"><?php endif; ?>
                    <section class="admin-service-card">
                        <div class="admin-service-card__heading"><h2>Informasi Paket &amp; Menu</h2><p>Isi menu per porsi dan keterangan yang perlu diketahui penyewa.</p></div>
                        <div class="admin-service-fields">
                            <label class="admin-service-field"><span>Nama Paket Konsumsi</span><input type="text" name="nama" minlength="2" maxlength="100" required value="<?= e((string) ($item['nama'] ?? '')) ?>" placeholder="Contoh: Paket Prasmanan Joglo"></label>
                            <label class="admin-service-field"><span>Kategori Konsumsi</span><input type="text" name="kategori" maxlength="60" required value="<?= e((string) ($item['kategori'] ?? '')) ?>" placeholder="Contoh: Prasmanan"></label>
                            <label class="admin-service-field admin-service-field--wide"><span>Daftar Menu per Porsi</span><textarea name="menu" rows="5" maxlength="5000" placeholder="Tuliskan rincian hidangan pembuka, menu utama, minuman, dan penutup..."><?= e((string) ($item['menu'] ?? '')) ?></textarea></label>
                            <label class="admin-service-field admin-service-field--wide"><span>Catatan Penyajian &amp; Alergen <small>Opsional</small></span><textarea name="catatan" rows="2" maxlength="1000" placeholder="Contoh: Informasikan alergi sebelum pemesanan..."><?= e((string) ($item['catatan'] ?? '')) ?></textarea></label>
                        </div>
                    </section>
                    <section class="admin-service-card">
                        <div class="admin-service-card__heading"><h2>Harga per Porsi &amp; Order</h2><p>Harga yang dikosongkan tetap memerlukan penawaran Admin. Minimum berlaku pada setiap paket yang dipilih.</p></div>
                        <div class="admin-service-fields admin-service-fields--two">
                            <label class="admin-service-field"><span>Harga per Porsi (Rp) <small>Opsional</small></span><input type="number" name="harga_per_porsi" min="0" max="9999999999" step="1" value="<?= e((string) ($item['harga_per_porsi'] ?? '')) ?>" placeholder="75000"></label>
                            <label class="admin-service-field"><span>Minimal Pemesanan</span><input type="number" name="minimum_porsi" min="1" max="100000" step="1" required value="<?= e((string) ($item['minimum_porsi'] ?? '1')) ?>" placeholder="25"></label>
                        </div>
                        <fieldset class="admin-service-choice-group">
                            <legend>Status Ketersediaan</legend>
                            <label class="admin-service-choice"><input type="radio" name="aktif" value="1"<?= (bool) ($item['aktif'] ?? true) ? ' checked' : '' ?>><span>Tersedia</span><small>Siap dipesan</small></label>
                            <label class="admin-service-choice"><input type="radio" name="aktif" value="0"<?= array_key_exists('aktif', $item ?? []) && !(bool) $item['aktif'] ? ' checked' : '' ?>><span>Nonaktif / Disimpan</span><small>Disembunyikan</small></label>
                        </fieldset>
                    </section>
                    <div class="admin-service-form-actions">
                        <div data-form-alert class="alert" role="alert" hidden></div>
                        <a class="btn btn--quiet" href="<?= e(url('admin-layanan', ['jenis' => 'konsumsi'])) ?>">Batalkan</a>
                        <button class="btn btn--primary" type="submit"><?= $item === null ? 'Simpan Paket Konsumsi' : 'Simpan Perubahan' ?></button>
                    </div>
                    <?php if ($statusUrl !== null): ?><a class="admin-service-danger-link<?= (bool) $item['aktif'] ? '' : ' admin-service-danger-link--activate' ?>" href="<?= e($statusUrl) ?>"><?= (bool) $item['aktif'] ? 'Nonaktifkan Paket' : 'Aktifkan Paket' ?></a><?php endif; ?>
                </form>
            <?php endif; ?>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
