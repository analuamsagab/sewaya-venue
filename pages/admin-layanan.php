<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$pdo = db();
$jenis = is_string($_GET['jenis'] ?? null) && $_GET['jenis'] === 'konsumsi' ? 'konsumsi' : 'addon';
$cari = is_string($_GET['cari'] ?? null) ? mb_substr(trim((string) $_GET['cari']), 0, 100) : '';
$filter = is_string($_GET['status'] ?? null) ? (string) $_GET['status'] : 'semua';
$halaman = filter_var($_GET['halaman'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$batas = 30;
$parameter = [];
$kondisi = [];

if ($jenis === 'addon') {
    $filterValid = ['semua', 'tersedia', 'stok-terbatas', 'nonaktif', 'ditinjau'];
    if (!in_array($filter, $filterValid, true)) {
        $filter = 'semua';
    }
    $ringkasan = $pdo->query(
        'SELECT COUNT(*) AS semua,
                COALESCE(SUM(aktif = 1 AND tersedia = 1 AND perlu_verifikasi = 0 AND (stok_tak_terbatas = 1 OR stok_total > 0)), 0) AS tersedia,
                COALESCE(SUM(aktif = 1 AND stok_tak_terbatas = 0), 0) AS terbatas,
                COALESCE(SUM(aktif = 0), 0) AS nonaktif,
                COALESCE(SUM(perlu_verifikasi = 1), 0) AS ditinjau
         FROM service_addon'
    )->fetch() ?: [];
    $kondisi = match ($filter) {
        'tersedia' => ['aktif = 1 AND tersedia = 1 AND perlu_verifikasi = 0 AND (stok_tak_terbatas = 1 OR stok_total > 0)'],
        'stok-terbatas' => ['aktif = 1 AND stok_tak_terbatas = 0'],
        'nonaktif' => ['aktif = 0'],
        'ditinjau' => ['perlu_verifikasi = 1'],
        default => [],
    };
    if ($cari !== '') {
        $pola = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cari) . '%';
        $kondisi[] = '(nama LIKE ? ESCAPE \'!\' OR kategori LIKE ? ESCAPE \'!\' OR deskripsi LIKE ? ESCAPE \'!\')';
        array_push($parameter, $pola, $pola, $pola);
    }
    $where = $kondisi === [] ? '' : ' WHERE ' . implode(' AND ', $kondisi);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM service_addon' . $where);
    $stmt->execute($parameter);
    $jumlah = (int) $stmt->fetchColumn();
    $jumlahHalaman = max(1, (int) ceil($jumlah / $batas));
    $halaman = min($halaman, $jumlahHalaman);
    $stmt = $pdo->prepare(
        'SELECT id_addon, nama, kategori, deskripsi, harga_satuan, satuan, satuan_stok,
                stok_total, stok_tak_terbatas, tersedia, aktif, konflik_data, perlu_verifikasi
         FROM service_addon' . $where . ' ORDER BY nama ASC LIMIT ' . $batas . ' OFFSET ' . (($halaman - 1) * $batas)
    );
    $stmt->execute($parameter);
    $items = $stmt->fetchAll();
    $judulDaftar = 'Daftar Fasilitas & Add-ons';
} else {
    $filterValid = ['semua', 'tersedia', 'nonaktif'];
    if (!in_array($filter, $filterValid, true)) {
        $filter = 'semua';
    }
    $ringkasan = $pdo->query(
        'SELECT COUNT(*) AS semua,
                COALESCE(SUM(aktif = 1), 0) AS tersedia,
                COALESCE(SUM(aktif = 0), 0) AS nonaktif
         FROM consumption_package'
    )->fetch() ?: [];
    $kondisi = match ($filter) {
        'tersedia' => ['aktif = 1'],
        'nonaktif' => ['aktif = 0'],
        default => [],
    };
    if ($cari !== '') {
        $pola = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cari) . '%';
        $kondisi[] = '(nama LIKE ? ESCAPE \'!\' OR kategori LIKE ? ESCAPE \'!\' OR menu LIKE ? ESCAPE \'!\')';
        array_push($parameter, $pola, $pola, $pola);
    }
    $where = $kondisi === [] ? '' : ' WHERE ' . implode(' AND ', $kondisi);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM consumption_package' . $where);
    $stmt->execute($parameter);
    $jumlah = (int) $stmt->fetchColumn();
    $jumlahHalaman = max(1, (int) ceil($jumlah / $batas));
    $halaman = min($halaman, $jumlahHalaman);
    $stmt = $pdo->prepare(
        'SELECT id_package, nama, kategori, menu, catatan, harga_per_porsi, minimum_porsi, aktif
         FROM consumption_package' . $where . ' ORDER BY nama ASC LIMIT ' . $batas . ' OFFSET ' . (($halaman - 1) * $batas)
    );
    $stmt->execute($parameter);
    $items = $stmt->fetchAll();
    $judulDaftar = 'Daftar Paket Konsumsi';
}

$vendor = layanan_vendor_kebijakan($pdo);
$statusLabel = static function (array $item) use ($jenis): array {
    if ($jenis === 'konsumsi') {
        return (bool) $item['aktif'] ? ['Tersedia', 'available'] : ['Nonaktif', 'inactive'];
    }
    if (!(bool) $item['aktif']) {
        return ['Nonaktif', 'inactive'];
    }
    if ((bool) $item['perlu_verifikasi']) {
        return [(bool) $item['konflik_data'] ? 'Konflik · perlu ditinjau' : 'Perlu ditinjau', 'review'];
    }
    if (!(bool) $item['tersedia'] || (!(bool) $item['stok_tak_terbatas'] && (int) $item['stok_total'] === 0)) {
        return ['Tidak tersedia', 'unavailable'];
    }
    return (bool) $item['stok_tak_terbatas'] ? ['Tersedia', 'available'] : ['Stok terbatas', 'limited'];
};

halaman_mulai('Pengelolaan Layanan', 'page-admin-services', ['/assets/css/pages/admin-layanan.css']);
?>
<div class="app">
    <?= sidebar('admin-layanan') ?>
    <div class="app__main">
        <?= topbar('Pengelolaan Layanan') ?>
        <main class="content admin-service-content">
            <nav class="admin-service-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('dashboard')) ?>">Pengelolaan</a><?= ikon('chevron-right', 'icon icon--sm') ?>
                <span>Pengelolaan Layanan</span><?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page"><?= $jenis === 'addon' ? 'Fasilitas & Add-ons' : 'Paket Konsumsi & Vendor' ?></span>
            </nav>
            <header class="admin-service-heading">
                <div><h1>Pengelolaan Layanan</h1><p>Pilih layanan yang ingin dikelola, mulai dari fasilitas tambahan ruangan hingga paket konsumsi dan vendor acara.</p></div>
            </header>

            <nav class="admin-service-switch" aria-label="Jenis layanan">
                <a class="admin-service-switch__card<?= $jenis === 'addon' ? ' is-active' : '' ?>" href="<?= e(url('admin-layanan', ['jenis' => 'addon'])) ?>">
                    <span class="admin-service-switch__icon"><?= ikon('list-checks', 'icon') ?></span>
                    <span><strong>Pengelolaan Fasilitas &amp; Add-ons</strong><small>Atur perlengkapan acara, harga satuan, stok unit, dan ketersediaan.</small></span>
                    <span class="admin-service-switch__state"><?= $jenis === 'addon' ? 'Aktif' : 'Kelola →' ?></span>
                </a>
                <a class="admin-service-switch__card<?= $jenis === 'konsumsi' ? ' is-active' : '' ?>" href="<?= e(url('admin-layanan', ['jenis' => 'konsumsi'])) ?>">
                    <span class="admin-service-switch__icon admin-service-switch__icon--food"><?= ikon('receipt-text', 'icon') ?></span>
                    <span><strong>Pengelolaan Paket Konsumsi &amp; Vendor</strong><small>Atur paket katering, harga per porsi, ketentuan vendor luar, dan corkage fee.</small></span>
                    <span class="admin-service-switch__state"><?= $jenis === 'konsumsi' ? 'Aktif' : 'Kelola →' ?></span>
                </a>
            </nav>

            <?php if ($jenis === 'konsumsi'): ?>
                <?php if (($_GET['vendor'] ?? '') === 'disimpan'): ?>
                    <div class="admin-service-alert admin-service-alert--success" role="status">Kebijakan vendor global berhasil disimpan dan berlaku untuk pemesanan baru.</div>
                <?php endif; ?>
                <section class="admin-service-policy">
                    <div class="admin-service-policy__icon"><?= ikon('sliders-horizontal', 'icon') ?></div>
                    <div>
                        <h2>Ketentuan Vendor Luar &amp; Corkage Fee
                            <span class="admin-service-status admin-service-status--<?= $vendor['global'] ? ($vendor['diizinkan'] ? 'available' : 'unavailable') : 'review' ?>">
                                <?= $vendor['global'] ? ($vendor['diizinkan'] ? 'Diizinkan dengan syarat' : 'Tidak diizinkan') : 'Menggunakan aturan per ruangan' ?>
                            </span>
                        </h2>
                        <p>
                            <?php if ($vendor['global']): ?>
                                <?= $vendor['corkage_fee'] === null ? 'Corkage fee: ditetapkan Admin saat pemeriksaan' : 'Corkage fee: ' . e(rupiah($vendor['corkage_fee'])) . ' / acara' ?>
                                <?php if ($vendor['jam_loading'] !== ''): ?> · Loading masuk: <?= e($vendor['jam_loading']) ?><?php endif; ?>
                                <?php if ($vendor['jam_bongkar'] !== ''): ?> · Bongkar muat: <?= e($vendor['jam_bongkar']) ?><?php endif; ?>
                            <?php else: ?>
                                Aturan izin dan corkage per ruangan tetap berlaku sampai kebijakan global disimpan.
                            <?php endif; ?>
                        </p>
                    </div>
                    <a class="btn btn--quiet" href="<?= e(url('admin-vendor')) ?>"><?= ikon('sliders-horizontal', 'icon icon--sm') ?> Atur Ketentuan</a>
                </section>
            <?php endif; ?>

            <section class="admin-service-list-heading">
                <div><h2><?= e($judulDaftar) ?></h2><p><?= $jenis === 'addon' ? 'Kelola perlengkapan acara dan stok bersama yang dapat dipesan lintas ruangan.' : 'Kelola pilihan menu, harga per porsi, dan minimum pemesanan.' ?></p></div>
                <a class="btn btn--primary" href="<?= e(url('admin-layanan-form', ['jenis' => $jenis])) ?>"><?= ikon('plus', 'icon icon--sm') ?> <?= $jenis === 'addon' ? 'Tambah Fasilitas' : 'Tambah Paket Konsumsi' ?></a>
            </section>

            <nav class="admin-service-filters" aria-label="Filter layanan">
                <?php if ($jenis === 'addon'): ?>
                    <?php $tabs = ['semua' => ['Semua', 'semua'], 'tersedia' => ['Tersedia', 'tersedia'], 'stok-terbatas' => ['Stok Terbatas', 'terbatas'], 'ditinjau' => ['Perlu Ditinjau', 'ditinjau'], 'nonaktif' => ['Nonaktif', 'nonaktif']]; ?>
                <?php else: ?>
                    <?php $tabs = ['semua' => ['Semua', 'semua'], 'tersedia' => ['Tersedia', 'tersedia'], 'nonaktif' => ['Nonaktif', 'nonaktif']]; ?>
                <?php endif; ?>
                <?php foreach ($tabs as $nilai => [$label, $kunciHitung]): ?>
                    <a class="admin-service-filter<?= $filter === $nilai ? ' is-active' : '' ?>" href="<?= e(url('admin-layanan', ['jenis' => $jenis, 'status' => $nilai, 'cari' => $cari !== '' ? $cari : null])) ?>">
                        <?= e($label) ?> <span><?= (int) ($ringkasan[$kunciHitung] ?? 0) ?></span>
                    </a>
                <?php endforeach; ?>
                <p>Menampilkan <?= $jumlah ?> <?= $jenis === 'addon' ? 'fasilitas tambahan' : 'paket konsumsi' ?></p>
            </nav>

            <form class="admin-service-search" method="get" action="/">
                <input type="hidden" name="page" value="admin-layanan">
                <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
                <input type="hidden" name="status" value="<?= e($filter) ?>">
                <label class="admin-service-search__field">
                    <?= ikon('search', 'icon icon--sm') ?>
                    <span class="visually-hidden">Cari layanan</span>
                    <input type="search" name="cari" maxlength="100" value="<?= e($cari) ?>" placeholder="<?= $jenis === 'addon' ? 'Cari nama, kategori, atau deskripsi add-on...' : 'Cari paket konsumsi, menu, atau kategori...' ?>">
                </label>
                <button class="btn btn--quiet" type="submit">Cari</button>
                <?php if ($cari !== ''): ?><a class="admin-service-clear" href="<?= e(url('admin-layanan', ['jenis' => $jenis, 'status' => $filter])) ?>">Hapus pencarian</a><?php endif; ?>
            </form>

            <div class="admin-service-table-panel">
                <?php if ($items === []): ?>
                    <div class="admin-service-empty"><h3>Belum ada data yang cocok</h3><p>Ubah kata pencarian atau tambahkan data layanan baru.</p></div>
                <?php elseif ($jenis === 'addon'): ?>
                    <div class="admin-service-table-scroll"><table class="admin-service-table admin-service-table--addon">
                        <thead><tr><th>Fasilitas / Add-on</th><th>Kategori</th><th>Stok Global</th><th>Harga Referensi</th><th>Ketersediaan</th><th>Aksi</th></tr></thead>
                        <tbody><?php foreach ($items as $item): ?>
                            <?php [$labelStatus, $kelasStatus] = $statusLabel($item); ?>
                            <tr>
                                <td><strong><?= e((string) $item['nama']) ?></strong><small><?= e((string) $item['deskripsi']) ?><?= (bool) $item['konflik_data'] && (bool) $item['perlu_verifikasi'] ? ' · Nama ini memiliki perbedaan satuan atau harga pada data lama.' : '' ?></small></td>
                                <td><?= e((string) $item['kategori']) ?></td>
                                <td><?= (bool) $item['stok_tak_terbatas'] ? 'Tak terbatas' : (int) $item['stok_total'] . ' ' . e((string) $item['satuan_stok']) ?></td>
                                <td><?= e(rupiah((string) $item['harga_satuan'])) ?> / <?= e((string) $item['satuan']) ?></td>
                                <td><span class="admin-service-status admin-service-status--<?= e($kelasStatus) ?>"><?= e($labelStatus) ?></span></td>
                                <td><div class="admin-service-actions">
                                    <a class="btn btn--quiet" href="<?= e(url('admin-layanan-form', ['jenis' => 'addon', 'id' => (int) $item['id_addon']])) ?>">Ubah</a>
                                    <a class="btn btn--quiet" href="<?= e(url('admin-layanan-status', ['jenis' => 'addon', 'id' => (int) $item['id_addon'], 'aksi' => (bool) $item['aktif'] ? 'nonaktifkan' : 'aktifkan'])) ?>"><?= (bool) $item['aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?></a>
                                </div></td>
                            </tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                <?php else: ?>
                    <div class="admin-service-table-scroll"><table class="admin-service-table admin-service-table--package">
                        <thead><tr><th>Paket Konsumsi &amp; Menu</th><th>Kategori</th><th>Min. Order</th><th>Harga per Porsi</th><th>Status</th><th>Aksi</th></tr></thead>
                        <tbody><?php foreach ($items as $item): ?>
                            <?php [$labelStatus, $kelasStatus] = $statusLabel($item); ?>
                            <tr>
                                <td><strong><?= e((string) $item['nama']) ?></strong><small><?= e((string) $item['menu']) ?></small></td>
                                <td><?= e((string) ($item['kategori'] ?? 'Belum diatur')) ?></td>
                                <td><?= (int) $item['minimum_porsi'] ?> porsi</td>
                                <td><?= $item['harga_per_porsi'] === null ? 'Ditinjau Admin' : e(rupiah((string) $item['harga_per_porsi'])) . ' / porsi' ?></td>
                                <td><span class="admin-service-status admin-service-status--<?= e($kelasStatus) ?>"><?= e($labelStatus) ?></span></td>
                                <td><div class="admin-service-actions">
                                    <a class="btn btn--quiet" href="<?= e(url('admin-layanan-form', ['jenis' => 'konsumsi', 'id' => (int) $item['id_package']])) ?>">Ubah</a>
                                    <a class="btn btn--quiet" href="<?= e(url('admin-layanan-status', ['jenis' => 'konsumsi', 'id' => (int) $item['id_package'], 'aksi' => (bool) $item['aktif'] ? 'nonaktifkan' : 'aktifkan'])) ?>"><?= (bool) $item['aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?></a>
                                </div></td>
                            </tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                <?php endif; ?>
                <?php if ($jumlah > $batas): ?>
                    <footer class="admin-service-table-footer">
                        <span>Halaman <?= $halaman ?> dari <?= $jumlahHalaman ?></span>
                        <nav class="admin-service-pagination" aria-label="Navigasi halaman">
                            <?php if ($halaman > 1): ?><a href="<?= e(url('admin-layanan', ['jenis' => $jenis, 'status' => $filter, 'cari' => $cari !== '' ? $cari : null, 'halaman' => $halaman - 1])) ?>">Sebelumnya</a><?php endif; ?>
                            <?php if ($halaman < $jumlahHalaman): ?><a href="<?= e(url('admin-layanan', ['jenis' => $jenis, 'status' => $filter, 'cari' => $cari !== '' ? $cari : null, 'halaman' => $halaman + 1])) ?>">Berikutnya</a><?php endif; ?>
                        </nav>
                    </footer>
                <?php endif; ?>
            </div>
            <p class="admin-service-footnote">Data yang sudah digunakan dalam pemesanan tidak dihapus permanen. Perubahan harga dan stok hanya berlaku pada pemesanan baru; data snapshot pesanan lama tetap tersimpan.</p>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
