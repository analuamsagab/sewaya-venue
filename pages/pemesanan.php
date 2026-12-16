<?php
declare(strict_types=1);

auth_require();
header('Cache-Control: no-store, private');
if (!has_role('User')) {
    redirect('dashboard');
}

$pdo = db();
$idUser = (int) auth_user()['id_user'];
$statusParam = $_GET['status'] ?? '';
$statusFilter = is_string($statusParam) ? $statusParam : '';
$statusValid = ['Menunggu', 'Disetujui', 'Ditolak', 'Dibatalkan', 'Selesai'];
if (!in_array($statusFilter, $statusValid, true)) {
    $statusFilter = '';
}

$tanggalDari = is_string($_GET['dari'] ?? null) ? (string) $_GET['dari'] : '';
$tanggalSampai = is_string($_GET['sampai'] ?? null) ? (string) $_GET['sampai'] : '';
$errors = [];
foreach (['dari' => $tanggalDari, 'sampai' => $tanggalSampai] as $nama => $tanggal) {
    if ($tanggal !== '' && pemesanan_datetime($tanggal, '00:00') === null) {
        $errors[$nama] = 'Format tanggal tidak valid.';
    }
}
if ($tanggalDari !== '' && $tanggalSampai !== '' && $tanggalDari > $tanggalSampai) {
    $errors['sampai'] = 'Tanggal akhir harus sama atau setelah tanggal awal.';
}

$stmt = $pdo->prepare("SELECT id_booking FROM booking WHERE id_user = ? AND status = 'Disetujui'");
$stmt->execute([$idUser]);
foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $idBookingApproved) {
    $idBookingApproved = (int) $idBookingApproved;
    pemesanan_pastikan_tagihan($pdo, $idBookingApproved);
    pemesanan_proses_kedaluwarsa($pdo, $idBookingApproved);
}

$kondisi = ['b.id_user = ?'];
$parameter = [$idUser];
if ($statusFilter !== '') {
    $kondisi[] = 'b.status = ?';
    $parameter[] = $statusFilter;
}
if ($errors === [] && $tanggalDari !== '') {
    $kondisi[] = 'DATE(b.mulai) >= ?';
    $parameter[] = $tanggalDari;
}
if ($errors === [] && $tanggalSampai !== '') {
    $kondisi[] = 'DATE(b.mulai) <= ?';
    $parameter[] = $tanggalSampai;
}
$whereSql = ' WHERE ' . implode(' AND ', $kondisi);
$stmt = $pdo->prepare('SELECT COUNT(*) FROM booking b' . $whereSql);
$stmt->execute($parameter);
$jumlah = (int) $stmt->fetchColumn();
$pagination = pagination_state($jumlah);
$sql = 'SELECT b.id_booking, b.kode, b.mulai, b.selesai, b.total_biaya, b.perlu_penawaran,
            b.status, b.alasan_penolakan, b.alasan_pembatalan,
            r.nama AS nama_ruangan, p.status AS status_pembayaran, p.batas_bayar,
            x.id_rating, x.nilai AS nilai_rating,
            t.checked_in_at, t.checked_out_at
        FROM booking b
        JOIN room r ON r.id_room = b.id_room
        LEFT JOIN booking_payment p ON p.id_booking = b.id_booking
        LEFT JOIN rating x ON x.id_booking = b.id_booking
        LEFT JOIN booking_ticket t ON t.id_booking = b.id_booking' . $whereSql
    . ' ORDER BY b.created_at DESC, b.id_booking DESC';
if ($pagination['batas'] !== null) {
    $sql .= ' LIMIT ' . (int) $pagination['batas'] . ' OFFSET ' . (int) $pagination['offset'];
}
$stmt = $pdo->prepare($sql);
$stmt->execute($parameter);
$daftarPemesanan = $stmt->fetchAll();
$filterPagination = [
    'status' => $statusFilter === '' ? null : $statusFilter,
    'dari' => $errors === [] && $tanggalDari !== '' ? $tanggalDari : null,
    'sampai' => $errors === [] && $tanggalSampai !== '' ? $tanggalSampai : null,
];

halaman_mulai('Pemesanan saya', 'page-dashboard page-bookings', ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css']);
?>
<div class="app">
    <?= sidebar('pesanan') ?>
    <div class="app__main">
        <?= topbar('Pemesanan saya') ?>
        <main class="content">
            <div class="content__head">
                <div>
                    <p class="content__date">RIWAYAT &amp; STATUS</p>
                    <h1 class="content__greeting">Pemesanan saya</h1>
                    <p class="content__lead">Pantau persetujuan, jadwal, dan pembayaran ruangan Anda.</p>
                </div>
                <a class="btn btn--primary" href="<?= e(url('katalog')) ?>">Jelajahi ruangan <?= ikon('arrow-right', 'icon icon--sm') ?></a>
            </div>

            <section class="booking-list-panel" aria-labelledby="booking-list-title">
                <div class="booking-list-panel__head">
                    <div>
                        <h2 id="booking-list-title">Riwayat pemesanan</h2>
                        <p><?= $jumlah ?> pemesanan ditemukan</p>
                    </div>
                </div>

                <form class="booking-filters" method="get" action="/" data-filter-form>
                    <input type="hidden" name="page" value="pemesanan">
                    <label>
                        <span>Status</span>
                        <select name="status">
                            <option value="">Semua status</option>
                            <?php foreach ($statusValid as $status): ?>
                                <option value="<?= e($status) ?>"<?= $statusFilter === $status ? ' selected' : '' ?>><?= e($status) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span>Dari tanggal</span>
                        <input type="date" name="dari" value="<?= e($tanggalDari) ?>">
                    </label>
                    <label>
                        <span>Sampai tanggal</span>
                        <input type="date" name="sampai" value="<?= e($tanggalSampai) ?>">
                    </label>
                    <button class="btn btn--primary" type="submit">Terapkan filter</button>
                    <a class="btn btn--quiet" href="<?= e(url('pemesanan')) ?>">Hapus filter</a>
                </form>
                <?php foreach ($errors as $pesan): ?>
                    <p class="form-error" role="alert"><?= e($pesan) ?></p>
                <?php endforeach; ?>

                <?php if ($daftarPemesanan === []): ?>
                    <div class="booking-empty">
                        <?= ikon('calendar-days', 'icon') ?>
                        <h3><?= $statusFilter !== '' || $tanggalDari !== '' || $tanggalSampai !== '' ? 'Tidak ada hasil untuk filter ini' : 'Belum ada pemesanan' ?></h3>
                        <p>Ruangan yang Anda pesan akan tampil di sini beserta status dan rincian pembayarannya.</p>
                        <a class="btn btn--primary" href="<?= e(url('katalog')) ?>">Cari ruangan</a>
                    </div>
                <?php else: ?>
                    <div class="booking-table-scroll">
                        <table class="booking-table">
                            <thead>
                                <tr>
                                    <th scope="col">Pemesanan</th>
                                    <th scope="col">Jadwal</th>
                                    <th scope="col">Total biaya</th>
                                    <th scope="col">Status pemesanan</th>
                                    <th scope="col">Status pembayaran</th>
                                    <th scope="col"><span class="sr-only">Aksi</span></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($daftarPemesanan as $booking): ?>
                                <tr>
                                    <td>
                                        <strong>Ruang <?= e((string) $booking['nama_ruangan']) ?></strong>
                                        <small>#<?= e((string) $booking['kode']) ?></small>
                                    </td>
                                    <td><?= e(rentang_jadwal((string) $booking['mulai'], (string) $booking['selesai'])) ?></td>
                                    <td><?= !empty($booking['perlu_penawaran']) ? ($booking['status'] === 'Menunggu' ? 'Harga opsi ditinjau Admin' : 'Subtotal saat pengajuan') : e(rupiah((string) $booking['total_biaya'])) ?></td>
                                    <td><?= pil_status(booking_status_tampilan($booking)) ?></td>
                                    <td>
                                        <?= pil_status_pembayaran(isset($booking['status_pembayaran']) ? (string) $booking['status_pembayaran'] : null) ?>
                                        <?php if ($booking['status_pembayaran'] !== null
                                            && $booking['status_pembayaran'] !== 'Lunas'
                                            && $booking['batas_bayar'] !== null): ?>
                                            <small class="booking-table__deadline">
                                                <span data-booking-countdown data-deadline="<?= strtotime((string) $booking['batas_bayar']) ?>">
                                                    <?= e(pemesanan_format_countdown(strtotime((string) $booking['batas_bayar']) - time())) ?>
                                                </span>
                                                · Batas <?= e(tanggal_singkat((string) $booking['batas_bayar'])) ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="booking-table__actions">
                                            <?php if ($booking['status'] === 'Selesai' && $booking['id_rating'] === null): ?>
                                                <a class="booking-table__link" href="<?= e(url('beri-rating', ['id' => (int) $booking['id_booking']])) ?>"><?= ikon('star', 'icon icon--sm') ?> Beri rating &amp; ulasan</a>
                                            <?php elseif ($booking['status'] === 'Selesai' && $booking['id_rating'] !== null): ?>
                                                <a class="booking-table__link" href="<?= e(url('detail-pemesanan', ['id' => (int) $booking['id_booking']])) ?>#booking-review">Lihat ulasan</a>
                                            <?php endif; ?>
                                            <a class="booking-table__link" href="<?= e(url('detail-pemesanan', ['id' => (int) $booking['id_booking']])) ?>">Lihat detail <?= ikon('arrow-up-right', 'icon icon--sm') ?></a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?= pagination_render($pagination, 'pemesanan', $filterPagination) ?>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
