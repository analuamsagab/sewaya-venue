<?php
declare(strict_types=1);

auth_require();
header('Cache-Control: no-store, private');
$pengguna = auth_user();
$role = (string) ($pengguna['role'] ?? '');
if (!in_array($role, ['User', 'Admin', 'Superadmin'], true)) {
    redirect('dashboard');
}
$admin = in_array($role, ['Admin', 'Superadmin'], true);
$pdo = db();
$idUser = (int) $pengguna['id_user'];
$statusFilter = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : '';
if (!in_array($statusFilter, ['', 'Menunggu', 'Diproses', 'Selesai'], true)) {
    $statusFilter = '';
}

$scope = $admin ? '1 = 1' : '(l.id_pelapor = ? OR l.id_pengguna_terlapor = ?)';
$parameterScope = $admin ? [] : [$idUser, $idUser];
$stmt = $pdo->prepare("SELECT l.status, COUNT(*) AS jumlah FROM laporan l WHERE $scope GROUP BY l.status");
$stmt->execute($parameterScope);
$jumlahStatus = ['Menunggu' => 0, 'Diproses' => 0, 'Selesai' => 0];
foreach ($stmt->fetchAll() as $row) {
    $jumlahStatus[(string) $row['status']] = (int) $row['jumlah'];
}
$jumlahSemua = array_sum($jumlahStatus);
$totalLaporan = $statusFilter === '' ? $jumlahSemua : (int) ($jumlahStatus[$statusFilter] ?? 0);
$pagination = pagination_state($totalLaporan);

$sql = "SELECT l.id_laporan, l.kode, l.kategori, l.peran_pelapor, l.status,
               l.tanggal_kejadian, l.created_at,
               u.nama_lengkap AS nama_pelapor, t.nama_lengkap AS nama_terlapor,
               b.kode AS kode_booking, r.nama AS nama_ruangan
        FROM laporan l
        JOIN users u ON u.id_user = l.id_pelapor
        LEFT JOIN users t ON t.id_user = l.id_pengguna_terlapor
        LEFT JOIN booking b ON b.id_booking = l.id_booking
        LEFT JOIN room r ON r.id_room = b.id_room
        WHERE $scope";
$parameter = $parameterScope;
if ($statusFilter !== '') {
    $sql .= ' AND l.status = ?';
    $parameter[] = $statusFilter;
}
$sql .= " ORDER BY FIELD(l.status, 'Menunggu', 'Diproses', 'Selesai'), l.created_at DESC";
if ($pagination['batas'] !== null) {
    $sql .= ' LIMIT ' . (int) $pagination['batas'] . ' OFFSET ' . (int) $pagination['offset'];
}
$stmt = $pdo->prepare($sql);
$stmt->execute($parameter);
$laporanList = $stmt->fetchAll();

halaman_mulai('Daftar laporan', 'page-dashboard page-reporting', ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css', '/assets/css/pages/pelaporan.css']);
?>
<div class="app">
    <?= sidebar('laporan-daftar') ?>
    <div class="app__main">
        <?= topbar('Daftar laporan') ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb"><a href="<?= e(url('pelaporan')) ?>">Kembali ke pusat laporan</a><?= ikon('chevron-right', 'icon icon--sm') ?><span aria-current="page">Daftar laporan</span></nav>
            <div class="reporting-heading">
                <div><p class="content__date"><?= $admin ? 'ANTREAN PELAPORAN' : 'RIWAYAT PELAPORAN' ?></p><h1 class="content__greeting"><?= $admin ? 'Daftar laporan' : 'Daftar laporan saya' ?></h1><p class="content__lead"><?= $admin ? 'Tinjau laporan pengguna dan laporan yang dicatat oleh Admin.' : 'Mencakup laporan yang Anda ajukan serta laporan Admin terkait pemesanan Anda.' ?></p></div>
                <a class="btn btn--primary" href="<?= e(url('laporan-buat')) ?>"><?= ikon('plus', 'icon icon--sm') ?> <?= $admin ? 'Buat laporan Admin' : 'Buat laporan baru' ?></a>
            </div>
            <?= flash_render() ?>

            <section class="booking-list-panel report-list-panel" aria-label="Daftar laporan">
                <div class="report-filter-bar">
                    <nav class="report-filter-tabs" aria-label="Filter status laporan">
                        <?php foreach (['' => 'Semua', 'Menunggu' => 'Menunggu', 'Diproses' => 'Diproses', 'Selesai' => 'Selesai'] as $filter => $label): ?>
                            <?php $jumlah = $filter === '' ? $jumlahSemua : $jumlahStatus[$filter]; ?>
                            <a class="report-filter-tab<?= $statusFilter === $filter ? ' is-active' : '' ?>" href="<?= e(url('laporan-daftar', $filter === '' ? [] : ['status' => $filter])) ?>" <?= $statusFilter === $filter ? 'aria-current="page"' : '' ?>><?= e($label) ?> (<?= $jumlah ?>)</a>
                        <?php endforeach; ?>
                    </nav>
                    <span class="report-list-count"><?= $totalLaporan ?> laporan</span>
                </div>
                <?php if ($laporanList === []): ?>
                    <div class="booking-empty"><span class="report-empty-icon"><?= ikon('clipboard-list', 'icon') ?></span><h2>Belum ada laporan</h2><p><?= $statusFilter === '' ? 'Laporan yang dikirim atau ditujukan kepada Anda akan muncul di sini.' : 'Tidak ada laporan dengan status ' . e($statusFilter) . '.' ?></p><?php if (!$admin): ?><a class="btn btn--primary" href="<?= e(url('laporan-buat')) ?>">Buat laporan</a><?php endif; ?></div>
                <?php else: ?>
                    <div class="report-table-scroll">
                        <table class="report-table">
                            <thead><tr><th scope="col">ID laporan</th><th scope="col">Kategori</th><th scope="col">Pelapor</th><?php if ($admin): ?><th scope="col">Pengguna terkait</th><?php endif; ?><th scope="col">Pemesanan terkait</th><th scope="col">Tgl kejadian</th><th scope="col">Status</th><th scope="col">Aksi</th></tr></thead>
                            <tbody>
                                <?php foreach ($laporanList as $laporan): ?>
                                    <tr>
                                        <td><strong><?= e((string) $laporan['kode']) ?></strong><small><?= e(tanggal_singkat((string) $laporan['created_at'])) ?></small></td>
                                        <td><?= e((string) $laporan['kategori']) ?></td>
                                        <td><?= $laporan['peran_pelapor'] === 'Admin' ? 'Admin' : 'Pengguna' ?><?php if ($admin): ?><small><?= e((string) $laporan['nama_pelapor']) ?></small><?php endif; ?></td>
                                        <?php if ($admin): ?><td><?= $laporan['nama_terlapor'] ? e((string) $laporan['nama_terlapor']) : '<span class="muted">—</span>' ?></td><?php endif; ?>
                                        <td><?= $laporan['kode_booking'] ? '#' . e((string) $laporan['kode_booking']) . ($laporan['nama_ruangan'] ? ' · ' . e((string) $laporan['nama_ruangan']) : '') : '<span class="muted">Tanpa kaitan</span>' ?></td>
                                        <td><?= e(tanggal_singkat((string) $laporan['tanggal_kejadian'])) ?></td>
                                        <td><span class="report-status <?= e(laporan_status_class((string) $laporan['status'])) ?>"><?= e((string) $laporan['status']) ?></span></td>
                                        <td><a class="booking-table__link" href="<?= e(url('laporan-detail', ['id' => (int) $laporan['id_laporan']])) ?>">Lihat tindak lanjut <?= ikon('arrow-up-right', 'icon icon--sm') ?></a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?= pagination_render($pagination, 'laporan-daftar', [
                        'status' => $statusFilter === '' ? null : $statusFilter,
                    ]) ?>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
