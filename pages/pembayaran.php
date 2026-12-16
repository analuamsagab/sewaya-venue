<?php
declare(strict_types=1);

auth_require();
header('Cache-Control: no-store, private');
if (!has_role('User')) {
    redirect('dashboard');
}

$idBooking = pemesanan_integer($_GET['id'] ?? null);
if ($idBooking === false) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

$pdo = db();
$idUser = (int) auth_user()['id_user'];
$stmt = $pdo->prepare(
    'SELECT b.id_booking, b.kode, b.status, b.mulai, b.selesai, b.total_biaya,
            b.jumlah_peserta, b.jumlah_jam, b.jumlah_hari, b.jenis_durasi,
            b.jenis_sesi, b.periode_sesi, b.harga_per_jam_snapshot,
            b.harga_per_sesi_snapshot, b.harga_per_hari_snapshot,
            b.nilai_sewa_snapshot, b.diskon_persen_snapshot, b.nilai_diskon_snapshot,
            b.biaya_layanan_snapshot, b.perlu_penawaran,
            r.nama AS nama_ruangan, p.id_payment, p.nominal, p.status AS status_pembayaran,
            p.nama_merchant, p.gambar_qris_snapshot, p.batas_bayar, p.token_hash,
            p.token_expires_at, p.token_used_at
     FROM booking b JOIN room r ON r.id_room = b.id_room
     LEFT JOIN booking_payment p ON p.id_booking = b.id_booking
     WHERE b.id_booking = ? AND b.id_user = ? LIMIT 1'
);
$stmt->execute([$idBooking, $idUser]);
$booking = $stmt->fetch();
if (!$booking) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
$durasiJam = (int) ($booking['jumlah_jam'] ?? 0);
if ($durasiJam < 1) {
    $durasiJam = max(1, (int) ((strtotime((string) $booking['selesai']) - strtotime((string) $booking['mulai'])) / 3600));
}
$stmt = $pdo->prepare(
    'SELECT jenis, nama_snapshot, jumlah, satuan_snapshot, harga_satuan_snapshot,
            subtotal_snapshot, perlu_penawaran, metadata
     FROM booking_item WHERE id_booking = ? ORDER BY id_booking_item'
);
$stmt->execute([$idBooking]);
$rincianItem = $stmt->fetchAll();

pemesanan_proses_kedaluwarsa($pdo, (int) $idBooking);
$stmt = $pdo->prepare('SELECT status FROM booking WHERE id_booking = ? AND id_user = ?');
$stmt->execute([$idBooking, $idUser]);
$statusBooking = (string) $stmt->fetchColumn();
if ($statusBooking !== 'Disetujui') {
    flash_set('info', 'Pembayaran QRIS tersedia setelah pemesanan disetujui Admin.');
    redirect('detail-pemesanan', ['id' => (int) $idBooking]);
}

$pembayaran = pemesanan_pastikan_tagihan($pdo, (int) $idBooking);
if (!$pembayaran) {
    flash_set('error', 'Tagihan belum tersedia untuk pemesanan ini. Silakan hubungi pengelola.');
    redirect('detail-pemesanan', ['id' => (int) $idBooking]);
}
if (pemesanan_proses_kedaluwarsa($pdo, (int) $idBooking)) {
    flash_set('error', 'Batas waktu pembayaran terlewati. Pemesanan dibatalkan.');
    redirect('detail-pemesanan', ['id' => (int) $idBooking]);
}

$stmt = $pdo->prepare('SELECT * FROM booking_payment WHERE id_booking = ? LIMIT 1');
$stmt->execute([$idBooking]);
$pembayaran = $stmt->fetch();
if (!$pembayaran) {
    flash_set('error', 'Tagihan belum tersedia untuk pemesanan ini. Silakan hubungi pengelola.');
    redirect('detail-pemesanan', ['id' => (int) $idBooking]);
}
if ($pembayaran['status'] === 'Lunas') {
    flash_set('success', 'Pemesanan ini sudah lunas.');
    redirect('detail-pemesanan', ['id' => (int) $idBooking]);
}

$namaMerchant = trim((string) ($pembayaran['nama_merchant'] ?? ''));
if ($namaMerchant === '') {
    $namaMerchant = 'VELORA Demo';
}

$deadlineUnix = strtotime((string) $pembayaran['batas_bayar']);
$statusPembayaran = (string) $pembayaran['status'];

$tokenQr = null;
$tokenSesi = $_SESSION['qris_tokens'][(int) $pembayaran['id_payment']] ?? null;
if (is_string($tokenSesi)
    && preg_match('/^[A-Za-z0-9_-]{43}$/', $tokenSesi) === 1
    && $statusPembayaran === 'Menunggu Pembayaran'
    && $pembayaran['token_used_at'] === null
    && !empty($pembayaran['token_hash'])
    && hash_equals((string) $pembayaran['token_hash'], pemesanan_hash_token($tokenSesi))
    && !empty($pembayaran['token_expires_at'])
    && strtotime((string) $pembayaran['token_expires_at']) > time()) {
    $tokenQr = $tokenSesi;
}

$qrSvg = null;
$qrGalat = null;
if ($tokenQr !== null) {
    try {
        $qrSvg = velora_qr_svg(
            url_absolut('simulasi-qris', ['q' => $tokenQr]),
            'Kode QR pembayaran QRIS ' . $namaMerchant
        );
    } catch (Throwable $e) {
        error_log('[VELORA QRIS] Gagal membuat gambar QR: ' . $e->getMessage());
        $qrGalat = 'Kode QR belum dapat ditampilkan karena tautan publik aplikasi belum dikonfigurasi. Hubungi pengelola.';
    }
}

halaman_mulai('Pembayaran QRIS', 'page-payment', ['/assets/css/pages/pemesanan.css']);
?>
<main class="payment-page">
    <header class="payment-page__header">
        <a class="payment-brand" href="<?= e(url('dashboard')) ?>"><?= e(nama_aplikasi()) ?></a>
        <a class="payment-back" href="<?= e(url('detail-pemesanan', ['id' => (int) $booking['id_booking']])) ?>">
            <?= ikon('chevron-left', 'icon icon--sm') ?> Kembali ke detail
        </a>
    </header>

    <section class="payment-page__intro">
        <p class="booking-panel__eyebrow">PEMBAYARAN SIMULASI</p>
        <h1>Pembayaran QRIS</h1>
        <p>Pindai kode QRIS di bawah dengan ponsel, lalu tekan tombol simulasi pada halaman yang terbuka. Tidak ada uang yang dipindahkan.</p>
    </section>

    <div class="payment-grid" data-payment-poll
         data-booking-id="<?= (int) $booking['id_booking'] ?>"
         data-deadline="<?= (int) $deadlineUnix ?>">
        <section class="payment-panel payment-panel--qr" aria-labelledby="qris-title">
            <div class="payment-panel__heading">
                <div>
                    <p class="booking-panel__eyebrow">BAYAR DENGAN</p>
                    <h2 id="qris-title">QRIS Simulasi</h2>
                </div>
                <span data-payment-status-pill><?= pil_status_pembayaran($statusPembayaran) ?></span>
            </div>

            <?php if ($qrSvg !== null): ?>
                <div data-payment-qr-view>
                    <div class="qris-code" role="img" aria-label="Kode QR pembayaran QRIS <?= e($namaMerchant) ?>">
                        <?= $qrSvg ?>
                    </div>
                    <p class="qris-merchant"><?= e($namaMerchant) ?></p>
                    <p class="qris-amount"><?= e(rupiah((string) $pembayaran['nominal'])) ?></p>
                    <p class="payment-note payment-note--scan">Pindai kode QR ini dengan kamera ponsel Anda, lalu tekan tombol <strong>Simulasikan Pembayaran</strong> pada halaman yang terbuka.</p>
                    <a class="payment-simulation-link" href="<?= e(url('simulasi-qris', ['q' => $tokenQr])) ?>">
                        <?= ikon('arrow-up-right', 'icon icon--sm') ?> Buka halaman simulasi di perangkat ini
                    </a>
                </div>
            <?php else: ?>
                <div class="qris-placeholder">
                    <span class="qris-placeholder__icon"><?= ikon('qr-code', 'icon') ?></span>
                    <?php if ($qrGalat !== null): ?>
                        <h3>Kode QR belum dapat ditampilkan</h3>
                        <p><?= e($qrGalat) ?></p>
                        <?php if ($tokenQr !== null): ?>
                            <a class="payment-simulation-link" href="<?= e(url('simulasi-qris', ['q' => $tokenQr])) ?>">
                                <?= ikon('arrow-up-right', 'icon icon--sm') ?> Buka halaman simulasi di perangkat ini
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <h3>Kode QRIS belum dibuat</h3>
                        <p>Buat kode QR simulasi untuk menampilkan QRIS pembayaran. Kode berlaku sampai batas waktu pembayaran.</p>
                    <?php endif; ?>
                </div>
                <?php if ($qrGalat === null): ?>
                    <form method="post" action="/api/pemesanan.php?action=mulai-bayar" data-ajax data-payment-start-form>
                        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="id_booking" value="<?= (int) $booking['id_booking'] ?>">
                        <div class="alert" data-form-alert hidden></div>
                        <button class="btn btn--primary btn--block" type="submit">Tampilkan Kode QRIS</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>

            <div class="payment-success" data-payment-success hidden>
                <div class="simulation-result simulation-result--success">
                    <span class="simulation-result__icon"><?= ikon('circle-check', 'icon') ?></span>
                    <p class="booking-panel__eyebrow">PEMBAYARAN QRIS</p>
                    <h1>Pembayaran Berhasil</h1>
                    <p>Pemesanan <strong>#<?= e((string) $booking['kode']) ?></strong> sudah Lunas. Tiket masuk dapat dilihat pada halaman detail pemesanan.</p>
                </div>
                <div class="simulation-actions">
                    <a class="btn btn--primary btn--block" href="<?= e(url('detail-pemesanan', ['id' => (int) $booking['id_booking']])) ?>">Kembali ke detail pemesanan</a>
                </div>
            </div>

            <div class="payment-countdown">
                <span><?= ikon('clock', 'icon icon--sm') ?> Sisa waktu pembayaran</span>
                <strong data-payment-countdown><?= e(pemesanan_format_countdown($deadlineUnix - time())) ?></strong>
                <small>Batas <?= e(tanggal_indonesia((string) $pembayaran['batas_bayar'])) ?>, <?= e(date('H.i', $deadlineUnix)) ?> WIB</small>
            </div>
            <p class="payment-note" data-payment-notice>
                Kode QRIS ini hanya untuk simulasi dan tidak memindahkan uang; status pembayaran berubah menjadi Lunas setelah simulasi dikonfirmasi.
            </p>
        </section>

        <aside class="payment-panel payment-panel--summary">
            <div class="payment-panel__heading">
                <div>
                    <p class="booking-panel__eyebrow">RINGKASAN</p>
                    <h2>Tagihan Anda</h2>
                </div>
                <button class="btn btn--quiet booking-print-button" type="button" data-print-invoice><?= ikon('printer', 'icon icon--sm') ?> Cetak invoice</button>
            </div>
            <dl class="booking-facts booking-facts--compact">
                <div><dt>No. pemesanan</dt><dd>#<?= e((string) $booking['kode']) ?></dd></div>
                <div><dt>Ruangan</dt><dd><?= e((string) $booking['nama_ruangan']) ?></dd></div>
                <div><dt>Tanggal</dt><dd><?= e(rentang_tanggal((string) $booking['mulai'], (string) $booking['selesai'])) ?></dd></div>
                <div><dt>Waktu</dt><dd><?= e(jam_rentang((string) $booking['mulai'], (string) $booking['selesai'])) ?></dd></div>
                <div><dt>Jumlah peserta</dt><dd><?= (int) $booking['jumlah_peserta'] ?> orang</dd></div>
            </dl>
            <div class="invoice-lines">
                <div><dt>Sewa ruangan</dt><dd><?= e(rupiah((string) ($booking['nilai_sewa_snapshot'] ?? $booking['nominal']))) ?></dd></div>
                <?php if ((float) ($booking['nilai_diskon_snapshot'] ?? 0) > 0): ?>
                    <div><dt>Diskon sewa (<?= (int) $booking['diskon_persen_snapshot'] ?>%)</dt><dd>−<?= e(rupiah((string) $booking['nilai_diskon_snapshot'])) ?></dd></div>
                <?php endif; ?>
                <?php foreach ($rincianItem as $item): ?>
                    <?php $metadata = json_decode((string) ($item['metadata'] ?? ''), true); $metadata = is_array($metadata) ? $metadata : []; ?>
                    <div>
                        <dt><?= e((string) $item['nama_snapshot']) ?><?= (int) $item['jumlah'] > 1 ? ' × ' . (int) $item['jumlah'] : '' ?>
                            <?php if (!empty($metadata['vendor_nama'])): ?><small><?= e((string) $metadata['vendor_nama']) ?> · <?= e((string) ($metadata['layanan'] ?? '')) ?></small><?php endif; ?>
                            <?php if (!empty($metadata['permintaan'])): ?><small><?= e((string) $metadata['permintaan']) ?></small><?php endif; ?>
                        </dt>
                        <dd><?= $item['jenis'] === 'vendor_luar' ? 'Jasa dibayar langsung ke vendor' : ($item['subtotal_snapshot'] === null ? 'Menunggu penetapan Admin' : e(rupiah((string) $item['subtotal_snapshot']))) ?></dd>
                    </div>
                <?php endforeach; ?>
                <?php if ((float) ($booking['biaya_layanan_snapshot'] ?? 0) > 0): ?>
                    <div><dt>Biaya layanan</dt><dd><?= e(rupiah((string) $booking['biaya_layanan_snapshot'])) ?></dd></div>
                <?php endif; ?>
                <div class="invoice-lines__total"><dt>Total tagihan</dt><dd><?= e(rupiah((string) $booking['nominal'])) ?></dd></div>
            </div>
            <p class="payment-refund-warning">
                <?= ikon('info', 'icon icon--sm') ?> Pembayaran yang sudah Lunas tidak dapat dikembalikan dan pemesanan tidak dapat dibatalkan.
            </p>
        </aside>
    </div>

    <section class="print-invoice" aria-label="Invoice untuk dicetak">
        <header><strong><?= e(nama_aplikasi()) ?></strong><span>INVOICE PEMESANAN</span></header>
        <dl>
            <div><dt>Nomor pemesanan</dt><dd>#<?= e((string) $booking['kode']) ?></dd></div>
            <div><dt>Nama pengguna</dt><dd><?= e((string) auth_user()['nama_lengkap']) ?></dd></div>
            <div><dt>Ruangan</dt><dd><?= e((string) $booking['nama_ruangan']) ?></dd></div>
            <div><dt>Jadwal</dt><dd><?= e(rentang_jadwal((string) $booking['mulai'], (string) $booking['selesai'])) ?></dd></div>
            <div><dt>Durasi</dt><dd>
                <?php if ($booking['jenis_durasi'] === 'per_sesi' && $booking['jenis_sesi'] === 'half_day'): ?>Half-Day <?= e(ucfirst((string) $booking['periode_sesi'])) ?>
                <?php elseif ($booking['jenis_durasi'] === 'per_sesi'): ?>Full-Day
                <?php elseif ($booking['jenis_durasi'] === 'multi_hari'): ?><?= (int) $booking['jumlah_hari'] ?> hari
                <?php else: ?><?= $durasiJam ?> jam<?php endif; ?>
            </dd></div>
            <div><dt>Tarif snapshot</dt><dd>
                <?php if ($booking['jenis_durasi'] === 'per_sesi' && $booking['jenis_sesi'] === 'half_day'): ?><?= $booking['harga_per_sesi_snapshot'] === null ? 'Tidak tersedia (data pemesanan lama)' : e(rupiah((string) $booking['harga_per_sesi_snapshot'])) . ' / sesi' ?>
                <?php elseif ($booking['jenis_durasi'] === 'per_sesi' || $booking['jenis_durasi'] === 'multi_hari'): ?><?= $booking['harga_per_hari_snapshot'] === null ? 'Tidak tersedia (data pemesanan lama)' : e(rupiah((string) $booking['harga_per_hari_snapshot'])) . ' / hari' ?>
                <?php else: ?><?= $booking['harga_per_jam_snapshot'] === null ? 'Tidak tersedia (data pemesanan lama)' : e(rupiah((string) $booking['harga_per_jam_snapshot'])) . ' / jam' ?><?php endif; ?>
            </dd></div>
            <div><dt>Sewa ruangan</dt><dd><?= e(rupiah((string) ($booking['nilai_sewa_snapshot'] ?? $booking['nominal']))) ?></dd></div>
            <?php if ((float) ($booking['nilai_diskon_snapshot'] ?? 0) > 0): ?><div><dt>Diskon sewa</dt><dd>−<?= e(rupiah((string) $booking['nilai_diskon_snapshot'])) ?></dd></div><?php endif; ?>
            <?php foreach ($rincianItem as $item): ?>
                <?php $metadata = json_decode((string) ($item['metadata'] ?? ''), true); $metadata = is_array($metadata) ? $metadata : []; ?>
                <div><dt><?= e((string) $item['nama_snapshot']) ?><?= (int) $item['jumlah'] > 1 ? ' × ' . (int) $item['jumlah'] : '' ?><?php if (!empty($metadata['permintaan'])): ?> · <?= e((string) $metadata['permintaan']) ?><?php endif; ?></dt><dd><?= $item['jenis'] === 'vendor_luar' ? 'Jasa dibayar langsung ke vendor' : ($item['subtotal_snapshot'] === null ? 'Menunggu penetapan Admin' : e(rupiah((string) $item['subtotal_snapshot']))) ?></dd></div>
            <?php endforeach; ?>
            <?php if ((float) ($booking['biaya_layanan_snapshot'] ?? 0) > 0): ?><div><dt>Biaya layanan</dt><dd><?= e(rupiah((string) $booking['biaya_layanan_snapshot'])) ?></dd></div><?php endif; ?>
            <div><dt>Status pemesanan</dt><dd data-booking-status><?= e((string) $booking['status']) ?></dd></div>
            <div><dt>Status pembayaran</dt><dd data-payment-status><?= e($statusPembayaran) ?></dd></div>
            <div class="print-invoice__total"><dt>Total tagihan</dt><dd><?= e(rupiah((string) $booking['nominal'])) ?></dd></div>
        </dl>
        <p>Pembayaran simulasi QRIS. Pembayaran yang sudah Lunas tidak dapat dikembalikan.</p>
    </section>

    <p class="payment-page__footnote">Status pada halaman ini diperbarui otomatis setelah simulasi berhasil.</p>
</main>
<?php halaman_selesai(); ?>
