<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$pdo = db();
$statusValid = ['semua', 'tersedia', 'tidak-tersedia', 'maintenance', 'nonaktif'];
$status = is_string($_GET['status'] ?? null) ? (string) $_GET['status'] : 'semua';
if (!in_array($status, $statusValid, true)) {
    $status = 'semua';
}
$cari = is_string($_GET['cari'] ?? null) ? mb_substr(trim((string) $_GET['cari']), 0, 100) : '';
$halaman = filter_var($_GET['halaman'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$batas = 30;

$ringkasan = $pdo->query(
    "SELECT COUNT(*) AS semua,
            COALESCE(SUM(aktif = 1 AND LOWER(status) = 'tersedia'), 0) AS tersedia,
            COALESCE(SUM(aktif = 1 AND LOWER(status) = 'tidak tersedia'), 0) AS tidak_tersedia,
            COALESCE(SUM(aktif = 1 AND LOWER(status) = 'maintenance'), 0) AS maintenance,
            COALESCE(SUM(aktif = 0), 0) AS nonaktif
     FROM room"
)->fetch() ?: [];

$kondisi = [];
$parameter = [];
switch ($status) {
    case 'tersedia':
        $kondisi[] = "aktif = 1 AND LOWER(status) = 'tersedia'";
        break;
    case 'tidak-tersedia':
        $kondisi[] = "aktif = 1 AND LOWER(status) = 'tidak tersedia'";
        break;
    case 'maintenance':
        $kondisi[] = "aktif = 1 AND LOWER(status) = 'maintenance'";
        break;
    case 'nonaktif':
        $kondisi[] = 'aktif = 0';
        break;
}
if ($cari !== '') {
    $pola = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cari) . '%';
    $kondisi[] = '(nama LIKE ? ESCAPE \'!\'
        OR kategori LIKE ? ESCAPE \'!\'
        OR kapasitas = ?
        OR JSON_CONTAINS(fasilitas, JSON_QUOTE(?))
        OR CAST(tata_letak AS CHAR) LIKE ? ESCAPE \'!\')';
    $parameter[] = $pola;
    $parameter[] = $pola;
    $parameter[] = ctype_digit($cari) ? (int) $cari : 0;
    $parameter[] = $cari;
    $parameter[] = $pola;
}
$where = $kondisi === [] ? '' : ' WHERE ' . implode(' AND ', $kondisi);
$stmt = $pdo->prepare('SELECT COUNT(*) FROM room' . $where);
$stmt->execute($parameter);
$jumlah = (int) $stmt->fetchColumn();
$jumlahHalaman = max(1, (int) ceil($jumlah / $batas));
$halaman = min($halaman, $jumlahHalaman);
$offset = ($halaman - 1) * $batas;
$stmt = $pdo->prepare(
    'SELECT id_room, nama, kategori, kapasitas, harga_per_jam, harga_per_hari,
            tata_letak, foto, status, aktif, spesifikasi_terverifikasi, fasilitas
     FROM room' . $where . ' ORDER BY aktif DESC, nama ASC, id_room ASC LIMIT ? OFFSET ?'
);
foreach ($parameter as $index => $nilai) {
    $stmt->bindValue($index + 1, $nilai, PDO::PARAM_STR);
}
$stmt->bindValue(count($parameter) + 1, $batas, PDO::PARAM_INT);
$stmt->bindValue(count($parameter) + 2, $offset, PDO::PARAM_INT);
$stmt->execute();
$ruangan = $stmt->fetchAll();

$tabUrl = static fn (string $nilai): string => url('admin-ruangan', array_filter([
    'status' => $nilai === 'semua' ? null : $nilai,
    'cari' => $cari === '' ? null : $cari,
], static fn (mixed $item): bool => $item !== null));

halaman_mulai('Pengelolaan Data Ruangan', 'page-admin-rooms', ['/assets/css/pages/admin-ruangan.css']);
?>
<div class="app">
    <?= sidebar('admin-ruangan') ?>
    <div class="app__main">
        <?= topbar('Pengelolaan Data Ruangan') ?>
        <main class="content admin-room-content">
            <nav class="admin-room-breadcrumb" aria-label="Breadcrumb">
                <span>Pengelolaan</span><?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Ruangan</span>
            </nav>
            <header class="admin-room-heading">
                <div>
                    <h1>Pengelolaan Data Ruangan</h1>
                    <p>Atur profil, kapasitas, fasilitas, tata letak, tarif sewa, ketentuan vendor, dan status ketersediaan.</p>
                </div>
                <a class="btn btn--primary" href="<?= e(url('admin-ruangan-form')) ?>">
                    <?= ikon('plus', 'icon icon--sm') ?> Tambah Ruangan
                </a>
            </header>

            <section class="admin-room-summary" aria-label="Jumlah ruangan">
                <a class="admin-room-tab<?= $status === 'semua' ? ' is-active' : '' ?>" href="<?= e($tabUrl('semua')) ?>">Semua <span><?= (int) $ringkasan['semua'] ?></span></a>
                <a class="admin-room-tab<?= $status === 'tersedia' ? ' is-active' : '' ?>" href="<?= e($tabUrl('tersedia')) ?>">Tersedia <span><?= (int) $ringkasan['tersedia'] ?></span></a>
                <a class="admin-room-tab<?= $status === 'tidak-tersedia' ? ' is-active' : '' ?>" href="<?= e($tabUrl('tidak-tersedia')) ?>">Tidak Tersedia <span><?= (int) $ringkasan['tidak_tersedia'] ?></span></a>
                <a class="admin-room-tab<?= $status === 'maintenance' ? ' is-active' : '' ?>" href="<?= e($tabUrl('maintenance')) ?>">Maintenance <span><?= (int) $ringkasan['maintenance'] ?></span></a>
                <a class="admin-room-tab<?= $status === 'nonaktif' ? ' is-active' : '' ?>" href="<?= e($tabUrl('nonaktif')) ?>">Nonaktif <span><?= (int) $ringkasan['nonaktif'] ?></span></a>
                <p class="admin-room-policy"><?= ikon('info', 'icon icon--sm') ?> Perubahan tarif tidak memengaruhi pemesanan yang sudah dibuat.</p>
            </section>

            <form class="admin-room-search" method="get" action="/">
                <input type="hidden" name="page" value="admin-ruangan">
                <?php if ($status !== 'semua'): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
                <label class="admin-room-search__field">
                    <?= ikon('search', 'icon icon--sm') ?>
                    <span class="visually-hidden">Cari nama atau kategori ruangan</span>
                    <input type="search" name="cari" maxlength="100" value="<?= e($cari) ?>" placeholder="Cari ruangan, kapasitas, fasilitas, atau tata letak...">
                </label>
                <button class="btn btn--quiet" type="submit">Cari</button>
                <?php if ($cari !== ''): ?><a class="admin-room-clear" href="<?= e($tabUrl($status)) ?>">Hapus pencarian</a><?php endif; ?>
            </form>

            <section class="admin-room-table-panel" aria-label="Daftar ruangan">
                <?php if ($ruangan === []): ?>
                    <div class="admin-room-empty">
                        <h2><?= $cari !== '' ? 'Ruangan tidak ditemukan' : 'Belum ada ruangan pada filter ini' ?></h2>
                        <p><?= $cari !== '' ? 'Coba kata kunci lain atau hapus pencarian.' : 'Tambahkan ruangan untuk mulai mengelola katalog.' ?></p>
                        <?php if ($status === 'semua' && $cari === ''): ?><a class="btn btn--primary" href="<?= e(url('admin-ruangan-form')) ?>">Tambah Ruangan</a><?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="admin-room-table-scroll">
                        <table class="admin-room-table">
                            <thead><tr><th scope="col">Ruangan</th><th scope="col">Kapasitas</th><th scope="col">Tarif sewa</th><th scope="col">Status</th><th scope="col">Aksi</th></tr></thead>
                            <tbody>
                            <?php foreach ($ruangan as $item): ?>
                                <?php
                                $foto = foto_ruangan((string) ($item['foto'] ?? ''));
                                $layoutItem = admin_ruangan_layout_decode($item['tata_letak'] ?? null);
                                $layoutLabels = array_map(
                                    static fn (string $key): string => admin_ruangan_layout_opsi()[$key],
                                    array_keys($layoutItem)
                                );
                                $fasilitasItem = (bool) $item['spesifikasi_terverifikasi']
                                    ? array_slice(fasilitas_ruangan($item), 0, 3)
                                    : [];
                                $detailKapasitas = $layoutLabels === [] ? 'Kapasitas umum' : implode(', ', $layoutLabels);
                                if ($fasilitasItem !== []) {
                                    $detailKapasitas .= ' · ' . implode(', ', $fasilitasItem);
                                }
                                $statusLabel = !(bool) $item['aktif'] ? 'Nonaktif' : label_status_ruangan((string) $item['status']);
                                $statusKelas = !(bool) $item['aktif'] ? 'inactive' : match (strtolower((string) $item['status'])) {
                                    'tersedia' => 'available',
                                    'maintenance' => 'maintenance',
                                    default => 'unavailable',
                                };
                                ?>
                                <tr>
                                    <td>
                                        <div class="admin-room-name-cell">
                                            <img src="<?= e($foto) ?>" alt="" loading="lazy">
                                            <div><strong><?= e((string) $item['nama']) ?></strong><small><?= e((string) $item['kategori']) ?></small></div>
                                        </div>
                                    </td>
                                    <td><strong><?= (int) $item['kapasitas'] ?> orang</strong><small><?= e($detailKapasitas) ?></small></td>
                                    <td><strong><?= e(rupiah((string) $item['harga_per_jam'])) ?> / jam</strong><small><?= $item['harga_per_hari'] === null ? 'Tarif harian belum diatur' : e(rupiah((string) $item['harga_per_hari'])) . ' / hari' ?></small></td>
                                    <td><span class="admin-room-status admin-room-status--<?= e($statusKelas) ?>"><?= e($statusLabel) ?></span></td>
                                    <td>
                                        <div class="admin-room-actions">
                                            <a class="btn btn--quiet" href="<?= e(url('admin-ruangan-form', ['id' => (int) $item['id_room']])) ?>">Kelola Ruangan</a>
                                            <a class="btn btn--quiet" href="<?= e(url('admin-ruangan-status', ['id' => (int) $item['id_room']])) ?>">Edit Status</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="admin-room-table-footer">
                        <span>Menampilkan <?= count($ruangan) ?> dari <?= $jumlah ?> ruangan</span>
                        <?php if ($jumlahHalaman > 1): ?>
                            <nav class="admin-room-pagination" aria-label="Halaman daftar ruangan">
                                <?php if ($halaman > 1): ?><a href="<?= e(url('admin-ruangan', array_filter(['status' => $status === 'semua' ? null : $status, 'cari' => $cari === '' ? null : $cari, 'halaman' => $halaman - 1]))) ?>">Sebelumnya</a><?php endif; ?>
                                <span>Halaman <?= $halaman ?> dari <?= $jumlahHalaman ?></span>
                                <?php if ($halaman < $jumlahHalaman): ?><a href="<?= e(url('admin-ruangan', array_filter(['status' => $status === 'semua' ? null : $status, 'cari' => $cari === '' ? null : $cari, 'halaman' => $halaman + 1]))) ?>">Berikutnya</a><?php endif; ?>
                            </nav>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>

            <p class="admin-room-footnote">Ruangan yang tidak digunakan lagi hanya dapat dinonaktifkan agar riwayat pemesanan dan pembayaran tetap tersimpan. Data tidak dihapus permanen.</p>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
