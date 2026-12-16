<?php
declare(strict_types=1);

auth_require();
header('Cache-Control: no-store, private');
$pengguna = auth_user();
$role = (string) ($pengguna['role'] ?? '');
if (!in_array($role, ['User', 'Admin', 'Superadmin'], true)) {
    redirect('dashboard');
}

$pdo = db();
$idUser = (int) $pengguna['id_user'];
$admin = in_array($role, ['Admin', 'Superadmin'], true);
$bookingTerkait = null;
$idBooking = pemesanan_integer($_GET['id_booking'] ?? null);
if (!$admin && $idBooking !== false) {
    $stmt = $pdo->prepare(
        'SELECT b.id_booking, b.kode, b.mulai, r.nama AS nama_ruangan
         FROM booking b JOIN room r ON r.id_room = b.id_room
         WHERE b.id_booking = ? AND b.id_user = ? LIMIT 1'
    );
    $stmt->execute([$idBooking, $idUser]);
    $bookingTerkait = $stmt->fetch() ?: null;
}

if ($admin) {
    $jumlahLaporan = (int) $pdo->query('SELECT COUNT(*) FROM laporan')->fetchColumn();
    $jumlahMenunggu = (int) $pdo->query("SELECT COUNT(*) FROM laporan WHERE status = 'Menunggu'")->fetchColumn();
    $jumlahDiproses = (int) $pdo->query("SELECT COUNT(*) FROM laporan WHERE status = 'Diproses'")->fetchColumn();
    $jumlahDendaBelumBayar = (int) $pdo->query("SELECT COUNT(*) FROM denda WHERE status = 'Belum Dibayar'")->fetchColumn();
    $jumlahPembaruan = 0;
    $stmt = $pdo->query(
        'SELECT l.id_laporan, l.kode, l.kategori, l.status, l.tanggal_kejadian,
                u.nama_lengkap AS nama_pelapor, t.nama_lengkap AS nama_terlapor,
                b.kode AS kode_booking, r.nama AS nama_ruangan
         FROM laporan l
         JOIN users u ON u.id_user = l.id_pelapor
         LEFT JOIN users t ON t.id_user = l.id_pengguna_terlapor
         LEFT JOIN booking b ON b.id_booking = l.id_booking
         LEFT JOIN room r ON r.id_room = b.id_room
         ORDER BY FIELD(l.status, \'Menunggu\', \'Diproses\', \'Selesai\'), l.created_at DESC
         LIMIT 6'
    );
    $laporanTerbaru = $stmt->fetchAll();
} else {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM laporan WHERE id_pelapor = ? OR id_pengguna_terlapor = ?'
    );
    $stmt->execute([$idUser, $idUser]);
    $jumlahLaporan = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM laporan l
         WHERE (l.id_pelapor = ? OR l.id_pengguna_terlapor = ?) AND l.status = 'Menunggu'"
    );
    $stmt->execute([$idUser, $idUser]);
    $jumlahMenunggu = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM denda WHERE id_user = ? AND status = \'Belum Dibayar\''
    );
    $stmt->execute([$idUser]);
    $jumlahDendaBelumBayar = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM laporan_status_log ll
         JOIN laporan l ON l.id_laporan = ll.id_laporan
         WHERE (l.id_pelapor = ? OR l.id_pengguna_terlapor = ?)
           AND ll.peran_pelaku = 'Admin' AND ll.dibaca = 0"
    );
    $stmt->execute([$idUser, $idUser]);
    $jumlahPembaruan = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare(
        'SELECT l.id_laporan, l.kode, l.kategori, l.status, l.tanggal_kejadian,
                b.kode AS kode_booking, r.nama AS nama_ruangan
         FROM laporan l
         LEFT JOIN booking b ON b.id_booking = l.id_booking
         LEFT JOIN room r ON r.id_room = b.id_room
         WHERE l.id_pelapor = ? OR l.id_pengguna_terlapor = ?
         ORDER BY l.created_at DESC LIMIT 4'
    );
    $stmt->execute([$idUser, $idUser]);
    $laporanTerbaru = $stmt->fetchAll();
}

halaman_mulai('Pusat pelaporan & denda', 'page-dashboard page-reporting', ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css', '/assets/css/pages/pelaporan.css']);
?>
<div class="app">
    <?= sidebar('pelaporan') ?>
    <div class="app__main">
        <?= topbar('Pelaporan & denda') ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <?php if ($bookingTerkait): ?>
                    <a href="<?= e(url('detail-pemesanan', ['id' => (int) $bookingTerkait['id_booking']])) ?>">Kembali ke detail pemesanan</a>
                    <?= ikon('chevron-right', 'icon icon--sm') ?>
                <?php endif; ?>
                <span aria-current="page">Pusat pelaporan &amp; denda</span>
            </nav>

            <div class="reporting-heading">
                <div>
                    <p class="content__date"><?= $admin ? 'RUANG KERJA ADMIN' : 'PUSAT BANTUAN' ?></p>
                    <h1 class="content__greeting"><?= $admin ? 'Pelaporan dan tindak lanjut' : 'Pusat laporan & denda' ?></h1>
                    <p class="content__lead">
                        <?= $admin
                            ? 'Periksa laporan yang masuk, catat tindak lanjut, dan tetapkan denda hanya setelah pelanggaran terbukti.'
                            : 'Buat laporan baru, pantau tindak lanjut Admin, atau selesaikan tagihan denda Anda.' ?>
                    </p>
                </div>
                <?php if ($bookingTerkait): ?>
                    <aside class="reporting-context">
                        <span><?= ikon('badge-check', 'icon icon--sm') ?></span>
                        <div><small>Pemesanan terkait</small><strong>#<?= e((string) $bookingTerkait['kode']) ?> · Ruang <?= e((string) $bookingTerkait['nama_ruangan']) ?></strong></div>
                    </aside>
                <?php elseif ($admin): ?>
                    <a class="btn btn--primary" href="<?= e(url('laporan-buat')) ?>"><?= ikon('plus', 'icon icon--sm') ?> Buat laporan Admin</a>
                <?php endif; ?>
            </div>

            <?= flash_render() ?>

            <?php if ($admin): ?>
                <div class="reporting-stats">
                    <article><span>Total laporan</span><strong><?= $jumlahLaporan ?></strong><small>Semua laporan tercatat</small></article>
                    <article><span>Menunggu pemeriksaan</span><strong><?= $jumlahMenunggu ?></strong><small>Perlu ditinjau Admin</small></article>
                    <article><span>Sedang diproses</span><strong><?= $jumlahDiproses ?></strong><small>Dalam tindak lanjut</small></article>
                    <article><span>Denda belum dibayar</span><strong><?= $jumlahDendaBelumBayar ?></strong><small>Tagihan terpisah</small></article>
                </div>
                <section class="report-card report-admin-actions">
                    <div><span class="report-card__icon"><?= ikon('clipboard-list', 'icon') ?></span><h2>Antrean laporan</h2><p>Buka laporan untuk melihat bukti, memperbarui status, dan mencatat hasil tindak lanjut.</p></div>
                    <div class="report-card__actions">
                        <a class="btn btn--primary" href="<?= e(url('laporan-daftar', ['status' => 'Menunggu'])) ?>">Lihat antrean</a>
                        <a class="btn btn--quiet" href="<?= e(url('denda')) ?>">Kelola daftar denda</a>
                    </div>
                </section>
            <?php else: ?>
                <?php $bookingParam = $bookingTerkait ? ['id_booking' => (int) $bookingTerkait['id_booking']] : []; ?>
                <div class="reporting-cards">
                    <article class="report-card">
                        <span class="report-card__icon report-card__icon--damage"><?= ikon('triangle-alert', 'icon') ?></span>
                        <h2>Buat laporan baru</h2>
                        <p>Laporkan kerusakan, kebersihan, ketidaksesuaian informasi, pelayanan, atau kehilangan.</p>
                        <a class="btn btn--primary" href="<?= e(url('laporan-buat', $bookingParam)) ?>">Mulai buat laporan</a>
                    </article>
                    <article class="report-card">
                        <span class="report-card__icon report-card__icon--list"><?= ikon('clipboard-list', 'icon') ?></span>
                        <span class="report-card__count"><?= $jumlahLaporan ?> laporan</span>
                        <h2>Daftar &amp; tindak lanjut</h2>
                        <p>Pantau status penanganan dan baca catatan tindak lanjut dari Admin.</p>
                        <a class="btn btn--quiet" href="<?= e(url('laporan-daftar')) ?>">Lihat daftar laporan</a>
                    </article>
                    <article class="report-card">
                        <span class="report-card__icon report-card__icon--fine"><?= ikon('receipt-text', 'icon') ?></span>
                        <?php if ($jumlahDendaBelumBayar > 0): ?><span class="report-card__count report-card__count--alert"><?= $jumlahDendaBelumBayar ?> belum dibayar</span><?php endif; ?>
                        <h2>Denda &amp; ganti rugi</h2>
                        <p>Lihat nominal, alasan, laporan terkait, dan lakukan pembayaran QRIS simulasi.</p>
                        <a class="btn btn--quiet" href="<?= e(url('denda')) ?>">Buka daftar denda</a>
                    </article>
                </div>
                <?php if ($jumlahPembaruan > 0): ?>
                    <aside class="reporting-notice reporting-notice--warning"><?= ikon('bell', 'icon icon--sm') ?><div><strong><?= $jumlahPembaruan ?> pembaruan laporan dari Admin</strong><p>Buka laporan untuk membaca status terbaru dan catatan tindak lanjut.</p></div><a class="booking-table__link" href="<?= e(url('laporan-daftar')) ?>">Lihat laporan <?= ikon('arrow-up-right', 'icon icon--sm') ?></a></aside>
                <?php endif; ?>
                <aside class="reporting-notice">
                    <?= ikon('info', 'icon icon--sm') ?>
                    <div><strong>Ketentuan pelaporan &amp; denda</strong><p>Laporan Kerusakan wajib disertai bukti foto dan pemesanan terkait. Laporan Kehilangan harus dikaitkan dengan pemesanan. Denda hanya ditetapkan bila pelanggaran terbukti; denda yang sudah Lunas tidak dapat dikembalikan.</p></div>
                </aside>
            <?php endif; ?>

            <?php if ($laporanTerbaru !== []): ?>
                <section class="booking-list-panel report-recent">
                    <div class="booking-list-panel__head"><div><h2><?= $admin ? 'Laporan yang perlu perhatian' : 'Laporan terbaru' ?></h2><p><?= $admin ? 'Prioritas berdasarkan status penanganan.' : 'Laporan yang Anda kirim dan laporan Admin terkait pemesanan Anda.' ?></p></div><a class="booking-table__link" href="<?= e(url('laporan-daftar')) ?>">Lihat semua <?= ikon('arrow-up-right', 'icon icon--sm') ?></a></div>
                    <div class="report-table-scroll">
                        <table class="report-table">
                            <thead><tr><th scope="col">ID laporan</th><th scope="col">Kategori</th><?php if ($admin): ?><th scope="col">Pelapor</th><?php endif; ?><th scope="col">Pemesanan</th><th scope="col">Tanggal kejadian</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                            <tbody>
                                <?php foreach ($laporanTerbaru as $laporan): ?>
                                    <tr>
                                        <td><strong><?= e((string) $laporan['kode']) ?></strong></td>
                                        <td><?= e((string) $laporan['kategori']) ?></td>
                                        <?php if ($admin): ?><td><?= e((string) $laporan['nama_pelapor']) ?><?php if ($laporan['nama_terlapor']): ?><small>Untuk <?= e((string) $laporan['nama_terlapor']) ?></small><?php endif; ?></td><?php endif; ?>
                                        <td><?= $laporan['kode_booking'] ? '#' . e((string) $laporan['kode_booking']) . ($laporan['nama_ruangan'] ? ' · ' . e((string) $laporan['nama_ruangan']) : '') : '<span class="muted">Tanpa kaitan</span>' ?></td>
                                        <td><?= e(tanggal_singkat((string) $laporan['tanggal_kejadian'])) ?></td>
                                        <td><span class="report-status <?= e(laporan_status_class((string) $laporan['status'])) ?>"><?= e((string) $laporan['status']) ?></span></td>
                                        <td><a class="booking-table__link" href="<?= e(url('laporan-detail', ['id' => (int) $laporan['id_laporan']])) ?>">Lihat tindak lanjut</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
