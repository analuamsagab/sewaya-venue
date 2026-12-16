<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$pdo = db();
$zona = new DateTimeZone('Asia/Jakarta');
$tanggalInput = is_string($_GET['tanggal'] ?? null) ? (string) $_GET['tanggal'] : date('Y-m-d');
$tanggalTerpilih = pemesanan_datetime($tanggalInput, '00:00');
if ($tanggalTerpilih === null) {
    $tanggalTerpilih = new DateTimeImmutable('today', $zona);
}
$awalMinggu = $tanggalTerpilih->modify('monday this week')->setTime(0, 0);
$akhirMinggu = $awalMinggu->modify('+7 days');

$stmt = $pdo->query('SELECT id_room, nama, status FROM room ORDER BY nama ASC');
$ruangan = $stmt->fetchAll();
$idRoom = pemesanan_integer($_GET['id_room'] ?? null);
$roomValid = array_column($ruangan, 'id_room');
if ($idRoom !== false && !in_array($idRoom, array_map('intval', $roomValid), true)) {
    $idRoom = false;
}

$sql =
    "SELECT b.id_booking, b.kode, b.id_room, b.mulai, b.selesai,
            b.jumlah_peserta, b.total_biaya, b.perlu_penawaran,
            r.nama AS nama_ruangan, p.status AS status_pembayaran
     FROM booking b
     JOIN room r ON r.id_room = b.id_room
     LEFT JOIN booking_payment p ON p.id_booking = b.id_booking
     WHERE b.status = 'Disetujui' AND b.mulai < ? AND b.selesai > ?";
$parameter = [$akhirMinggu->format('Y-m-d H:i:s'), $awalMinggu->format('Y-m-d H:i:s')];
if ($idRoom !== false) {
    $sql .= ' AND b.id_room = ?';
    $parameter[] = (int) $idRoom;
}
$sql .= ' ORDER BY b.mulai ASC, r.nama ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($parameter);
$pemesanan = $stmt->fetchAll();

$namaHari = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
$hari = [];
for ($offset = 0; $offset < 7; $offset++) {
    $tanggalHari = $awalMinggu->modify('+' . $offset . ' days');
    $hari[$tanggalHari->format('Y-m-d')] = [
        'tanggal' => $tanggalHari,
        'nama' => $namaHari[$offset],
        'pemesanan' => [],
    ];
}
foreach ($pemesanan as $booking) {
    $mulai = new DateTimeImmutable((string) $booking['mulai'], $zona);
    $selesai = new DateTimeImmutable((string) $booking['selesai'], $zona);
    $tanggalMulai = new DateTimeImmutable($mulai->format('Y-m-d'), $zona);
    $tanggalSelesai = new DateTimeImmutable($selesai->format('Y-m-d'), $zona);
    $hariPertama = $tanggalMulai < $awalMinggu ? $awalMinggu : $tanggalMulai;
    $hariTerakhirMinggu = $akhirMinggu->modify('-1 day');
    $hariTerakhir = $tanggalSelesai > $hariTerakhirMinggu ? $hariTerakhirMinggu : $tanggalSelesai;
    for ($tanggalHari = $hariPertama; $tanggalHari <= $hariTerakhir; $tanggalHari = $tanggalHari->modify('+1 day')) {
        $kunciHari = $tanggalHari->format('Y-m-d');
        if (isset($hari[$kunciHari])) {
            $booking['waktu_hari'] = $tanggalHari->format('Y-m-d') === $mulai->format('Y-m-d')
                ? date('H.i', $mulai->getTimestamp()) . '–' . date('H.i', $selesai->getTimestamp()) . ' WIB'
                : ($tanggalHari->format('Y-m-d') === $selesai->format('Y-m-d')
                    ? 'Berakhir ' . date('H.i', $selesai->getTimestamp()) . ' WIB'
                    : 'Berlangsung seharian');
            $hari[$kunciHari]['pemesanan'][] = $booking;
        }
    }
}

$fmtTanggal = static function (DateTimeImmutable $tanggal): string {
    $namaBulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return (int) $tanggal->format('j') . ' ' . $namaBulan[(int) $tanggal->format('n')] . ' ' . $tanggal->format('Y');
};
$tanggalSebelumnya = $awalMinggu->modify('-7 days')->format('Y-m-d');
$tanggalBerikutnya = $awalMinggu->modify('+7 days')->format('Y-m-d');
$rentangMinggu = $fmtTanggal($awalMinggu) . ' – ' . $fmtTanggal($akhirMinggu->modify('-1 day'));
$notifikasi = 0;

halaman_mulai(
    'Jadwal Ruangan',
    'page-dashboard page-admin-schedule',
    ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css', '/assets/css/pages/admin-pemesanan.css']
);
?>
<div class="app">
    <?= sidebar('admin-pemesanan', $notifikasi) ?>
    <div class="app__main">
        <?= topbar('Pemesanan & Jadwal') ?>
        <main class="content">
            <div class="admin-page-head">
                <div>
                    <p class="content__date">JADWAL TERKONFIRMASI</p>
                    <h1 class="admin-page-head__title">Jadwal Ruangan</h1>
                    <p class="content__lead">Pemesanan berstatus Disetujui mengunci ruangan, baik belum dibayar maupun Lunas. Kalender ini hanya-baca.</p>
                </div>
                <a class="btn btn--quiet" href="<?= e(url('admin-pemesanan')) ?>">Kembali ke Pemesanan</a>
            </div>
            <nav class="admin-subnav" aria-label="Pemesanan Admin">
                <a href="<?= e(url('admin-pemesanan')) ?>">Pemesanan</a>
                <a class="is-active" href="<?= e(url('admin-jadwal')) ?>" aria-current="page">Jadwal Ruangan</a>
                <a href="<?= e(url('admin-riwayat-persetujuan')) ?>">Riwayat Persetujuan</a>
            </nav>

            <section class="admin-calendar-panel" aria-labelledby="admin-calendar-title">
                <div class="admin-calendar-toolbar">
                    <div>
                        <p class="booking-panel__eyebrow">TAMPILAN MINGGUAN</p>
                        <h2 id="admin-calendar-title"><?= e($rentangMinggu) ?></h2>
                    </div>
                    <div class="admin-calendar-toolbar__actions">
                        <a class="btn btn--quiet" href="<?= e(url('admin-jadwal', array_filter(['tanggal' => $tanggalSebelumnya, 'id_room' => $idRoom === false ? '' : (string) $idRoom], static fn ($value): bool => $value !== ''))) ?>" aria-label="Minggu sebelumnya">
                            <?= ikon('chevron-left', 'icon icon--sm') ?> Sebelumnya
                        </a>
                        <a class="btn btn--quiet" href="<?= e(url('admin-jadwal', array_filter(['tanggal' => date('Y-m-d'), 'id_room' => $idRoom === false ? '' : (string) $idRoom], static fn ($value): bool => $value !== ''))) ?>">Hari ini</a>
                        <a class="btn btn--quiet" href="<?= e(url('admin-jadwal', array_filter(['tanggal' => $tanggalBerikutnya, 'id_room' => $idRoom === false ? '' : (string) $idRoom], static fn ($value): bool => $value !== ''))) ?>" aria-label="Minggu berikutnya">
                            Berikutnya <?= ikon('chevron-right', 'icon icon--sm') ?>
                        </a>
                    </div>
                </div>
                <form class="admin-calendar-filter" method="get" action="/">
                    <input type="hidden" name="page" value="admin-jadwal">
                    <label for="schedule-date">Pilih tanggal</label>
                    <input id="schedule-date" type="date" name="tanggal" value="<?= e($tanggalTerpilih->format('Y-m-d')) ?>">
                    <label for="schedule-room">Ruangan</label>
                    <select id="schedule-room" name="id_room">
                        <option value="">Semua ruangan</option>
                        <?php foreach ($ruangan as $room): ?>
                            <option value="<?= (int) $room['id_room'] ?>"<?= $idRoom === (int) $room['id_room'] ? ' selected' : '' ?>><?= e((string) $room['nama']) ?><?= strtolower((string) $room['status']) !== 'tersedia' ? ' · ' . e((string) $room['status']) : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn--primary" type="submit">Terapkan</button>
                    <?php if ($idRoom !== false): ?><a class="btn btn--quiet" href="<?= e(url('admin-jadwal', ['tanggal' => $tanggalTerpilih->format('Y-m-d')])) ?>">Hapus filter ruangan</a><?php endif; ?>
                </form>

                <div class="admin-calendar-grid">
                    <?php foreach ($hari as $kunciHari => $dataHari): ?>
                        <?php $hariIni = $kunciHari === date('Y-m-d'); ?>
                        <section class="admin-calendar-day<?= $hariIni ? ' is-today' : '' ?>" aria-label="<?= e($dataHari['nama'] . ', ' . $fmtTanggal($dataHari['tanggal'])) ?>">
                            <header>
                                <span><?= e($dataHari['nama']) ?></span>
                                <strong><?= e($dataHari['tanggal']->format('d')) ?></strong>
                                <small><?= e($fmtTanggal($dataHari['tanggal'])) ?></small>
                            </header>
                            <?php if ($dataHari['pemesanan'] === []): ?>
                                <p class="admin-calendar-empty">Tidak ada jadwal</p>
                            <?php else: ?>
                                <div class="admin-calendar-bookings">
                                    <?php foreach ($dataHari['pemesanan'] as $booking): ?>
                                        <a class="admin-calendar-booking" href="<?= e(url('admin-pemesanan-detail', ['id' => (int) $booking['id_booking']])) ?>">
                                            <strong><?= e((string) $booking['nama_ruangan']) ?></strong>
                                            <span><?= e((string) $booking['waktu_hari']) ?></span>
                                            <small>#<?= e((string) $booking['kode']) ?> · <?= (int) $booking['jumlah_peserta'] ?> peserta</small>
                                            <small><?= e((string) ($booking['status_pembayaran'] ?? 'Tagihan belum tersedia')) ?></small>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </section>
                    <?php endforeach; ?>
                </div>
                <?php if ($pemesanan === []): ?>
                    <p class="admin-calendar-footnote">Tidak ada pemesanan Disetujui pada minggu ini untuk filter yang dipilih.</p>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
