<?php
declare(strict_types=1);

$token = $_GET['q'] ?? null;
if (!is_string($token) || preg_match('/^[A-Za-z0-9_-]{43}$/', $token) !== 1) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

$pdo = db();
$hashToken = pemesanan_hash_token($token);
$stmt = $pdo->prepare(
    'SELECT p.id_payment, p.id_booking, p.nominal, p.status AS status_pembayaran,
            p.nama_merchant, p.batas_bayar, p.token_expires_at, p.token_used_at,
            b.kode, b.status AS status_pemesanan, b.mulai,
            r.nama AS nama_ruangan, t.email_status AS status_email_tiket
     FROM booking_payment p
     JOIN booking b ON b.id_booking = p.id_booking
     JOIN room r ON r.id_room = b.id_room
     LEFT JOIN booking_ticket t ON t.id_booking = b.id_booking
     WHERE p.token_hash = ? LIMIT 1'
);
$stmt->execute([$hashToken]);
$pembayaran = $stmt->fetch();
if (!$pembayaran) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

if ($pembayaran['status_pembayaran'] !== 'Lunas'
    && $pembayaran['status_pemesanan'] === 'Disetujui'
    && (strtotime((string) $pembayaran['batas_bayar']) <= time()
        || strtotime((string) $pembayaran['token_expires_at']) <= time())) {
    pemesanan_proses_kedaluwarsa($pdo, (int) $pembayaran['id_booking']);
    $stmt = $pdo->prepare('SELECT status FROM booking WHERE id_booking = ?');
    $stmt->execute([(int) $pembayaran['id_booking']]);
    $pembayaran['status_pemesanan'] = (string) $stmt->fetchColumn();
}

$sudahLunas = $pembayaran['status_pembayaran'] === 'Lunas';
$sudahKedaluwarsa = !$sudahLunas
    && ($pembayaran['status_pemesanan'] === 'Dibatalkan'
        || strtotime((string) $pembayaran['batas_bayar']) <= time()
        || strtotime((string) $pembayaran['token_expires_at']) <= time());
$bisaSimulasi = !$sudahLunas
    && !$sudahKedaluwarsa
    && $pembayaran['status_pemesanan'] === 'Disetujui'
    && $pembayaran['status_pembayaran'] === 'Menunggu Pembayaran'
    && $pembayaran['token_used_at'] === null;
if ($sudahLunas && !auth_check()) {
    $_SESSION['tujuan_setelah_masuk'] = [
        'page' => 'detail-pemesanan',
        'id' => (int) $pembayaran['id_booking'],
    ];
}

halaman_mulai('Simulasi QRIS', 'page-qris-simulation', ['/assets/css/pages/pemesanan.css']);
?>
<main class="simulation-page">
    <header class="simulation-page__header">
        <a class="payment-brand" href="<?= e(url('beranda')) ?>"><?= e(nama_aplikasi()) ?></a>
        <span class="simulation-badge">MODE SIMULASI</span>
    </header>

    <section class="simulation-card" aria-labelledby="simulation-title">
        <?php if ($sudahLunas): ?>
            <div class="simulation-result simulation-result--success">
                <span class="simulation-result__icon"><?= ikon('circle-check', 'icon') ?></span>
                <p class="booking-panel__eyebrow">TRANSAKSI SIMULASI</p>
                <h1 id="simulation-title">Pembayaran Berhasil</h1>
                <p>Status pembayaran untuk pemesanan <strong>#<?= e((string) $pembayaran['kode']) ?></strong> sudah Lunas.</p>
            </div>
            <?php if ($pembayaran['status_email_tiket'] === 'terkirim'): ?>
                <p class="ticket-email-notice ticket-email-notice--success">QR tiket masuk telah dikirim ke email akun Anda.</p>
            <?php elseif ($pembayaran['status_email_tiket'] === 'mengirim'): ?>
                <p class="ticket-email-notice">Email QR tiket sedang diproses. Anda juga dapat melihat tiket dari detail pemesanan.</p>
            <?php else: ?>
                <p class="ticket-email-notice">Pembayaran tetap Lunas, tetapi email tiket belum terkirim. Kirim ulang dari detail pemesanan.</p>
            <?php endif; ?>
            <div class="simulation-actions">
                <p class="simulation-disclaimer">Simpan nomor pemesanan Anda dan gunakan ruangan sesuai jadwal. Anda dapat melihat rincian dan status terbaru pada halaman detail pemesanan.</p>
                <a class="btn btn--primary btn--block" href="<?= e(url('detail-pemesanan', ['id' => (int) $pembayaran['id_booking']])) ?>">Kembali ke detail pemesanan</a>
            </div>
        <?php elseif ($sudahKedaluwarsa): ?>
            <div class="simulation-result simulation-result--expired">
                <span class="simulation-result__icon"><?= ikon('clock', 'icon') ?></span>
                <p class="booking-panel__eyebrow">KODE QR TIDAK AKTIF</p>
                <h1 id="simulation-title">Waktu pembayaran berakhir</h1>
                <p>Pemesanan <strong>#<?= e((string) $pembayaran['kode']) ?></strong> sudah dibatalkan atau batas pembayarannya terlewati.</p>
            </div>
        <?php elseif ($bisaSimulasi): ?>
            <div class="simulation-result">
                <span class="simulation-result__icon simulation-result__icon--pending"><?= ikon('scan-line', 'icon') ?></span>
                <p class="booking-panel__eyebrow">PEMBAYARAN QRIS</p>
                <h1 id="simulation-title">Pembayaran QRIS</h1>
                <p>Periksa rincian tagihan di bawah, lalu tekan tombol simulasikan untuk menyelesaikan pembayaran. Ini bukan transaksi sungguhan.</p>
            </div>
            <dl class="simulation-details">
                <div><dt>Merchant</dt><dd><?= e((string) $pembayaran['nama_merchant']) ?></dd></div>
                <div><dt>Pemesanan</dt><dd>#<?= e((string) $pembayaran['kode']) ?></dd></div>
                <div><dt>Ruangan</dt><dd><?= e((string) $pembayaran['nama_ruangan']) ?></dd></div>
                <div class="simulation-details__amount"><dt>Total pembayaran</dt><dd><?= e(rupiah((string) $pembayaran['nominal'])) ?></dd></div>
            </dl>
            <form method="post" action="/api/pemesanan.php?action=simulasi-bayar" data-ajax class="simulation-action">
                <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <div class="alert" data-form-alert hidden></div>
                <button class="btn btn--primary btn--block" type="submit">
                    Simulasikan Pembayaran <?= ikon('arrow-right', 'icon icon--sm') ?>
                </button>
            </form>
            <p class="simulation-disclaimer">Tidak ada uang yang ditarik. Tombol ini hanya memperbarui status pada aplikasi VELORA.</p>
        <?php else: ?>
            <div class="simulation-result simulation-result--expired">
                <span class="simulation-result__icon"><?= ikon('circle-alert', 'icon') ?></span>
                <p class="booking-panel__eyebrow">KODE QR TIDAK BERLAKU</p>
                <h1 id="simulation-title">Pembayaran tidak dapat diproses</h1>
                <p>Status pembayaran atau pemesanan sudah berubah. Kembali ke halaman VELORA untuk melihat status terbaru.</p>
            </div>
        <?php endif; ?>
    </section>
    <p class="simulation-page__footnote">Halaman simulasi pembayaran aman digunakan untuk demonstrasi; tidak terhubung ke payment gateway.</p>
</main>
<?php halaman_selesai(); ?>
