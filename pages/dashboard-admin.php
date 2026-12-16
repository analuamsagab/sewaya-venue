<?php
declare(strict_types=1);

if (!has_role('Admin')) {
    http_response_code(403);
    exit('Dashboard ini hanya tersedia untuk Admin.');
}

header('Cache-Control: no-store, private');
$pdo = db();

$ringkasan = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status = 'Menunggu'), 0) AS menunggu
     FROM booking"
)->fetch() ?: [];

$pembayaran = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status = 'Lunas'), 0) AS lunas
     FROM booking_payment"
)->fetch() ?: [];

$ruangan = $pdo->query('SELECT id_room, nama, status FROM room WHERE aktif = 1 ORDER BY nama ASC')->fetchAll();
$ruanganTersedia = count(array_filter(
    $ruangan,
    static fn (array $baris): bool => mb_strtolower((string) $baris['status']) === 'tersedia'
));
$jumlahRuangan = count($ruangan);

$stmt = $pdo->query(
    "SELECT b.id_booking, b.id_room, b.kode, b.mulai, b.selesai, b.jumlah_peserta,
            u.nama_lengkap AS nama_pemesan, r.nama AS nama_ruangan,
            p.status AS status_pembayaran, t.checked_in_at, t.checked_out_at
     FROM booking b
     JOIN users u ON u.id_user = b.id_user
     JOIN room r ON r.id_room = b.id_room
     JOIN booking_payment p ON p.id_booking = b.id_booking AND p.status = 'Lunas'
     LEFT JOIN booking_ticket t ON t.id_booking = b.id_booking
     WHERE b.status = 'Disetujui'
       AND b.mulai < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
     ORDER BY b.mulai ASC, b.id_booking ASC
     LIMIT 3"
);
$pemesananPerluTindakLanjut = $stmt->fetchAll();
$jumlahPerluTindakLanjut = (int) $pdo->query(
    "SELECT COUNT(*)
     FROM booking b
     JOIN booking_payment p ON p.id_booking = b.id_booking AND p.status = 'Lunas'
     WHERE b.status = 'Disetujui'
       AND b.mulai < DATE_ADD(CURDATE(), INTERVAL 1 DAY)"
)->fetchColumn();

$stmt = $pdo->query(
    "SELECT b.id_booking, b.id_room, b.kode, b.mulai, b.selesai, b.jumlah_peserta,
            u.nama_lengkap AS nama_pemesan, r.nama AS nama_ruangan,
            p.status AS status_pembayaran, t.checked_in_at, t.checked_out_at
     FROM booking b
     JOIN users u ON u.id_user = b.id_user
     JOIN room r ON r.id_room = b.id_room
      LEFT JOIN booking_payment p ON p.id_booking = b.id_booking
      LEFT JOIN booking_ticket t ON t.id_booking = b.id_booking
      WHERE b.status = 'Disetujui'
       AND b.mulai < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
       AND b.selesai > NOW()
      ORDER BY b.mulai ASC, r.nama ASC
      LIMIT 4"
);
$jadwalHariIni = $stmt->fetchAll();

$jadwalTampilan = [];
$idRuanganTerjadwal = [];
foreach ($jadwalHariIni as $booking) {
    $idRuanganTerjadwal[(int) $booking['id_room']] = true;
    $waktuMulai = strtotime((string) $booking['mulai']);
    $waktuSelesai = strtotime((string) $booking['selesai']);
    $sedangBerlangsung = !empty($booking['checked_in_at']) && empty($booking['checked_out_at']);
    $statusJadwal = !empty($booking['checked_out_at'])
        ? 'Selesai'
        : ($sedangBerlangsung
            ? 'Digunakan'
            : (($waktuMulai !== false && $waktuSelesai !== false && $waktuMulai <= time() && $waktuSelesai > time())
                ? 'Belum check-in'
                : 'Terjadwal'));
    $jadwalTampilan[] = [
        'nama_ruangan' => (string) $booking['nama_ruangan'],
        'kode' => (string) $booking['kode'],
        'nama_pemesan' => (string) $booking['nama_pemesan'],
        'mulai' => (string) $booking['mulai'],
        'selesai' => (string) $booking['selesai'],
        'status' => $statusJadwal,
        'id_booking' => (int) $booking['id_booking'],
        'kosong' => false,
    ];
}

foreach ($ruangan as $barisRuangan) {
    if (count($jadwalTampilan) >= 4) {
        break;
    }
    if (isset($idRuanganTerjadwal[(int) $barisRuangan['id_room']])) {
        continue;
    }

    $statusRuangan = mb_strtolower((string) $barisRuangan['status']);
    $jadwalTampilan[] = [
        'nama_ruangan' => (string) $barisRuangan['nama'],
        'kode' => '',
        'nama_pemesan' => '',
        'mulai' => '',
        'selesai' => '',
        'status' => $statusRuangan === 'tersedia'
            ? 'Tersedia'
            : mb_convert_case((string) $barisRuangan['status'], MB_CASE_TITLE, 'UTF-8'),
        'id_booking' => null,
        'kosong' => true,
    ];
}

$pemesananTerbaru = $pdo->query(
    'SELECT b.id_booking, b.kode, b.created_at, b.mulai, b.selesai,
            b.total_biaya, b.perlu_penawaran, b.status, b.jumlah_peserta,
            u.nama_lengkap AS nama_pemesan, r.nama AS nama_ruangan,
            p.status AS status_pembayaran, t.checked_in_at, t.checked_out_at
     FROM booking b
     JOIN users u ON u.id_user = b.id_user
     JOIN room r ON r.id_room = b.id_room
     LEFT JOIN booking_payment p ON p.id_booking = b.id_booking
     LEFT JOIN booking_ticket t ON t.id_booking = b.id_booking
     ORDER BY b.created_at DESC, b.id_booking DESC
     LIMIT 3'
)->fetchAll();

$laporanRingkasan = ['Menunggu' => 0, 'Diproses' => 0, 'Selesai' => 0];
$stmt = $pdo->query('SELECT status, COUNT(*) AS jumlah FROM laporan GROUP BY status');
foreach ($stmt->fetchAll() as $baris) {
    if (array_key_exists((string) $baris['status'], $laporanRingkasan)) {
        $laporanRingkasan[(string) $baris['status']] = (int) $baris['jumlah'];
    }
}
$stmt = $pdo->query(
    "SELECT l.kode, l.kategori, l.deskripsi, l.status, b.kode AS kode_booking,
            r.nama AS nama_ruangan
     FROM laporan l
     LEFT JOIN booking b ON b.id_booking = l.id_booking
     LEFT JOIN room r ON r.id_room = b.id_room
     WHERE l.status IN ('Menunggu', 'Diproses')
     ORDER BY FIELD(l.status, 'Menunggu', 'Diproses'), l.created_at DESC
     LIMIT 1"
);
$laporanTerbaru = $stmt->fetch() ?: null;

$ratingRingkasan = $pdo->query(
    'SELECT AVG(nilai) AS rata_rata, COUNT(*) AS jumlah FROM rating'
)->fetch() ?: ['rata_rata' => null, 'jumlah' => 0];
$ulasanTerbaru = $pdo->query(
    "SELECT x.nilai, x.ulasan, x.created_at,
            u.nama_lengkap AS nama_pemberi, r.nama AS nama_ruangan
     FROM rating x
     JOIN users u ON u.id_user = x.id_user
     JOIN room r ON r.id_room = x.id_room
     WHERE TRIM(x.ulasan) <> ''
     ORDER BY x.created_at DESC, x.id_rating DESC
     LIMIT 1"
)->fetch() ?: null;

$notifikasi = (int) ($ringkasan['menunggu'] ?? 0);

halaman_mulai(
    'Dashboard Admin',
    'page-dashboard page-role-dashboard page-admin-dashboard',
    ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css', '/assets/css/pages/admin-pemesanan.css', '/assets/css/pages/dashboard-role.css', '/assets/css/pages/admin-dashboard.css']
);
?>
<div class="app">
    <?= sidebar('dashboard-admin', $notifikasi) ?>
    <div class="app__main">
        <?= topbar('Admin Dashboard', $notifikasi) ?>
        <main class="content admin-dashboard-content">
            <nav class="admin-dashboard-breadcrumb" aria-label="Breadcrumb">
                <span>VELORA Admin</span>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span>Menu Utama</span>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Dashboard</span>
            </nav>

            <header class="admin-dashboard-heading">
                <p class="content__date"><?= e(tanggal_indonesia(date('Y-m-d'))) ?></p>
                <h1>Ringkasan Operasional VELORA</h1>
                <p>Pantau pemesanan, pelaksanaan, pembayaran, ketersediaan ruangan, laporan, dan evaluasi pengguna.</p>
            </header>

            <section class="admin-dashboard-stats" aria-label="Ringkasan operasional">
                <article class="admin-dashboard-stat">
                    <span>Total pemesanan</span>
                    <strong><?= (int) ($ringkasan['total'] ?? 0) ?></strong>
                </article>
                <article class="admin-dashboard-stat admin-dashboard-stat--attention">
                    <span>Menunggu persetujuan</span>
                    <strong><?= (int) ($ringkasan['menunggu'] ?? 0) ?></strong>
                </article>
                <article class="admin-dashboard-stat admin-dashboard-stat--success">
                    <span>Pembayaran lunas</span>
                    <strong><?= (int) ($pembayaran['lunas'] ?? 0) ?></strong>
                </article>
                <article class="admin-dashboard-stat admin-dashboard-stat--rooms">
                    <span>Ruangan tersedia</span>
                    <strong><?= $ruanganTersedia ?><small> / <?= $jumlahRuangan ?></small></strong>
                </article>
            </section>

            <div class="admin-dashboard-feature-grid">
                <section class="admin-dashboard-panel admin-dashboard-execution" aria-labelledby="admin-execution-title">
                    <header class="admin-dashboard-panel__heading">
                        <div>
                            <h2 id="admin-execution-title">Pemesanan Hari Ini (Perlu Dilaksanakan)</h2>
                            <p>Pemesanan lunas hari ini atau yang jadwalnya terlewat dan belum selesai.</p>
                        </div>
                        <span class="admin-dashboard-count"><?= $jumlahPerluTindakLanjut ?> sesi</span>
                    </header>
                    <?php if ($pemesananPerluTindakLanjut === []): ?>
                        <div class="admin-dashboard-empty">
                            <?= ikon('circle-check', 'icon') ?>
                            <h3>Tidak ada pemesanan yang perlu ditindaklanjuti</h3>
                            <p>Pemesanan lunas yang belum selesai akan muncul di sini.</p>
                        </div>
                    <?php else: ?>
                        <ul class="admin-dashboard-execution-list">
                            <?php foreach ($pemesananPerluTindakLanjut as $booking): ?>
                                <?php $statusPelaksanaan = booking_status_tampilan(array_merge($booking, ['status' => 'Disetujui'])); ?>
                                <?php $tanggalMulaiBooking = date('Y-m-d', strtotime((string) $booking['mulai'])); ?>
                                <li class="admin-dashboard-execution-item">
                                    <div class="admin-dashboard-execution-item__copy">
                                        <p class="admin-dashboard-booking-code">#<?= e((string) $booking['kode']) ?></p>
                                        <h3><?= e((string) $booking['nama_ruangan']) ?></h3>
                                        <p><?= $tanggalMulaiBooking !== date('Y-m-d') ? e(tanggal_singkat((string) $booking['mulai'])) . ' · ' : '' ?><?= e(jam_rentang((string) $booking['mulai'], (string) $booking['selesai'])) ?> · <?= e((string) $booking['nama_pemesan']) ?></p>
                                    </div>
                                    <span class="admin-dashboard-status admin-dashboard-status--<?= $statusPelaksanaan === 'Berlangsung' ? 'active' : 'scheduled' ?>">
                                        <?= e($statusPelaksanaan === 'Berlangsung' ? 'Berlangsung' : 'Perlu dilaksanakan') ?>
                                    </span>
                                    <a class="btn btn--primary admin-dashboard-follow-up" href="<?= e(url('admin-pemesanan-detail', ['id' => (int) $booking['id_booking']])) ?>">
                                        <?= ikon('arrow-up-right', 'icon icon--sm') ?> Tindak lanjuti
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>

                <section class="admin-dashboard-panel admin-dashboard-schedule" aria-labelledby="admin-schedule-title">
                    <header class="admin-dashboard-panel__heading">
                        <div><h2 id="admin-schedule-title">Jadwal Penggunaan Ruangan</h2><p><?= e(tanggal_indonesia(date('Y-m-d'))) ?></p></div>
                        <a class="admin-dashboard-text-link" href="<?= e(url('admin-jadwal')) ?>">Lihat semua</a>
                    </header>
                    <?php if ($jadwalTampilan === []): ?>
                        <div class="admin-dashboard-empty">
                            <h3>Belum ada ruangan terdaftar</h3>
                            <p>Jadwal ruangan akan muncul di sini.</p>
                        </div>
                    <?php else: ?>
                        <ul class="admin-dashboard-schedule-list">
                            <?php foreach ($jadwalTampilan as $item): ?>
                                <?php
                                $kelasStatusJadwal = match ($item['status']) {
                                    'Digunakan' => 'active',
                                    'Belum check-in' => 'attention',
                                    'Terjadwal' => 'scheduled',
                                    'Tersedia' => 'available',
                                    'Selesai' => 'complete',
                                    default => 'unavailable',
                                };
                                ?>
                                <li>
                                    <div class="admin-dashboard-schedule-list__copy">
                                        <strong><?= e($item['nama_ruangan']) ?></strong>
                                        <small>
                                            <?php if (!$item['kosong']): ?>
                                                <?= e(jam_rentang((string) $item['mulai'], (string) $item['selesai'])) ?> · #<?= e((string) $item['kode']) ?>
                                            <?php else: ?>
                                                <?= $item['status'] === 'Tersedia' ? 'Belum ada jadwal hari ini' : 'Perlu perhatian operasional' ?>
                                            <?php endif; ?>
                                        </small>
                                    </div>
                                    <?php if (!$item['kosong']): ?>
                                        <a class="admin-dashboard-schedule-list__booking" href="<?= e(url('admin-pemesanan-detail', ['id' => (int) $item['id_booking']])) ?>" aria-label="Tindak lanjuti pemesanan <?= e((string) $item['kode']) ?>">
                                            <?= ikon('arrow-up-right', 'icon icon--sm') ?>
                                        </a>
                                    <?php endif; ?>
                                    <span class="admin-dashboard-status admin-dashboard-status--<?= e($kelasStatusJadwal) ?>"><?= e($item['status']) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            </div>

            <section class="admin-dashboard-panel admin-dashboard-latest" aria-labelledby="admin-latest-title">
                <header class="admin-dashboard-panel__heading">
                    <div><h2 id="admin-latest-title">Daftar Pemesanan Terbaru</h2><p>Tiga aktivitas pemesanan terakhir.</p></div>
                    <a class="admin-dashboard-text-link" href="<?= e(url('admin-pemesanan')) ?>">Lihat semua pemesanan</a>
                </header>
                <?php if ($pemesananTerbaru === []): ?>
                    <div class="admin-dashboard-empty"><h3>Belum ada pemesanan</h3><p>Permintaan pemesanan akan muncul di sini.</p></div>
                <?php else: ?>
                    <div class="admin-dashboard-table-scroll">
                        <table class="admin-dashboard-table">
                            <thead>
                                <tr><th scope="col">Waktu</th><th scope="col">Kode &amp; ruangan</th><th scope="col">Pemesan</th><th scope="col">Status</th><th scope="col">Pembayaran</th><th scope="col">Catatan / total</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pemesananTerbaru as $booking): ?>
                                    <tr>
                                        <td><span><?= e(tanggal_singkat((string) $booking['created_at'])) ?></span><small><?= e(date('H.i', strtotime((string) $booking['created_at']))) ?></small></td>
                                        <td><a class="admin-dashboard-table__booking" href="<?= e(url('admin-pemesanan-detail', ['id' => (int) $booking['id_booking']])) ?>"><?= e((string) $booking['kode']) ?></a><small><?= e((string) $booking['nama_ruangan']) ?></small></td>
                                        <td><?= e((string) $booking['nama_pemesan']) ?></td>
                                        <td><?= pil_status(booking_status_tampilan($booking)) ?></td>
                                        <td><?= $booking['status_pembayaran'] === null ? '<span class="admin-dashboard-payment--none">Belum ditagihkan</span>' : pil_status_pembayaran((string) $booking['status_pembayaran']) ?></td>
                                        <td><strong><?= !empty($booking['perlu_penawaran']) ? 'Harga ditinjau Admin' : e(rupiah((string) $booking['total_biaya'])) ?></strong></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <div class="admin-dashboard-summary-grid">
                <section class="admin-dashboard-panel admin-dashboard-report" aria-labelledby="admin-report-title">
                    <header class="admin-dashboard-panel__heading">
                        <div><h2 id="admin-report-title">Ringkasan Laporan Pengguna</h2></div>
                        <a class="admin-dashboard-text-link" href="<?= e(url('laporan-daftar')) ?>">Tindak lanjuti</a>
                    </header>
                    <div class="admin-dashboard-report-counts">
                        <div class="admin-dashboard-report-count admin-dashboard-report-count--waiting"><span>Laporan baru</span><strong><?= $laporanRingkasan['Menunggu'] ?></strong></div>
                        <div class="admin-dashboard-report-count admin-dashboard-report-count--processing"><span>Diproses</span><strong><?= $laporanRingkasan['Diproses'] ?></strong></div>
                        <div class="admin-dashboard-report-count admin-dashboard-report-count--complete"><span>Selesai</span><strong><?= $laporanRingkasan['Selesai'] ?></strong></div>
                    </div>
                    <?php if ($laporanTerbaru !== null): ?>
                        <p class="admin-dashboard-report-preview"><strong><?= e((string) $laporanTerbaru['kategori']) ?><?= $laporanTerbaru['nama_ruangan'] !== null ? ' · ' . e((string) $laporanTerbaru['nama_ruangan']) : '' ?></strong> — <?= e(mb_strimwidth((string) $laporanTerbaru['deskripsi'], 0, 150, '…', 'UTF-8')) ?></p>
                    <?php else: ?>
                        <p class="admin-dashboard-report-preview">Belum ada laporan yang menunggu tindak lanjut.</p>
                    <?php endif; ?>
                </section>

                <section class="admin-dashboard-panel admin-dashboard-rating" aria-labelledby="admin-rating-title">
                    <header class="admin-dashboard-panel__heading">
                        <div><h2 id="admin-rating-title">Ringkasan Rating &amp; Ulasan</h2></div>
                        <span class="admin-dashboard-text-link admin-dashboard-text-link--disabled" aria-disabled="true" data-tooltip="Belum tersedia">Lihat ulasan</span>
                    </header>
                    <div class="admin-dashboard-rating__score">
                        <strong><?= $ratingRingkasan['rata_rata'] === null ? '—' : e(number_format((float) $ratingRingkasan['rata_rata'], 1, ',', '.')) ?></strong>
                        <span>/ 5,0</span>
                        <?php if ((int) $ratingRingkasan['jumlah'] > 0): ?>
                            <span class="admin-dashboard-rating__stars"><?= rating_bintang((int) round((float) $ratingRingkasan['rata_rata'])) ?></span>
                        <?php endif; ?>
                        <small>Berdasarkan <?= (int) $ratingRingkasan['jumlah'] ?> penilaian</small>
                    </div>
                    <?php if ($ulasanTerbaru !== null): ?>
                        <blockquote class="admin-dashboard-rating__review">
                            “<?= e(mb_strimwidth((string) $ulasanTerbaru['ulasan'], 0, 180, '…', 'UTF-8')) ?>”
                            <footer>— <?= e((string) $ulasanTerbaru['nama_pemberi']) ?> · <?= e((string) $ulasanTerbaru['nama_ruangan']) ?></footer>
                        </blockquote>
                    <?php else: ?>
                        <p class="admin-dashboard-rating__review admin-dashboard-rating__review--empty">Belum ada ulasan tertulis.</p>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
