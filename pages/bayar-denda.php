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
    'SELECT d.id_denda, d.id_user, d.nominal, d.alasan, d.status, d.nama_merchant,
            d.gambar_qris_snapshot, d.token_expires_at, d.token_used_at, d.lunas_at, d.created_at,
            l.kode AS kode_laporan, l.kategori,
            b.kode AS kode_booking, r.nama AS nama_ruangan, u.nama_lengkap
     FROM denda d
     JOIN laporan l ON l.id_laporan = d.id_laporan
     JOIN users u ON u.id_user = d.id_user
     LEFT JOIN booking b ON b.id_booking = l.id_booking
     LEFT JOIN room r ON r.id_room = b.id_room
     WHERE d.token_hash = ? LIMIT 1'
);
$stmt->execute([$hashToken]);
$denda = $stmt->fetch();
if (!$denda) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

$sudahLunas = (string) $denda['status'] === 'Lunas';
$sudahKedaluwarsa = !$sudahLunas
    && (empty($denda['token_expires_at']) || strtotime((string) $denda['token_expires_at']) <= time());
$bisaSimulasi = !$sudahLunas
    && !$sudahKedaluwarsa
    && $denda['token_used_at'] === null;

$gambar = pembayaran_qris_gambar_url($denda['gambar_qris_snapshot']);
if ($gambar === null) {
    $qris = pembayaran_qris_pengaturan($pdo);
    $gambar = pembayaran_qris_gambar_url($qris['gambar']);
}

$qrSvg = null;
if ($bisaSimulasi) {
    try {
        $qrSvg = velora_qr_svg(
            url_absolut('bayar-denda', ['q' => $token]),
            'Kode QR pembayaran denda ' . nama_aplikasi()
        );
    } catch (Throwable $e) {
        error_log('[VELORA FINE QRIS] Gagal membuat gambar QR: ' . $e->getMessage());
    }
}

halaman_mulai('Pembayaran Denda', 'page-qris-simulation', ['/assets/css/pages/pemesanan.css', '/assets/css/pages/pelaporan.css']);
?>
<main class="simulation-page">
    <header class="simulation-page__header">
        <a class="payment-brand" href="<?= e(url('beranda')) ?>"><?= e(nama_aplikasi()) ?></a>
        <span class="simulation-badge">SIMULASI QRIS</span>
    </header>

    <section class="simulation-card" aria-labelledby="simulation-title">
        <?php if ($sudahLunas): ?>
            <div class="simulation-result simulation-result--success">
                <span class="simulation-result__icon"><?= ikon('circle-check', 'icon') ?></span>
                <p class="booking-panel__eyebrow">PEMBAYARAN DENDA</p>
                <h1 id="simulation-title">Denda Sudah Lunas</h1>
                <p>Denda untuk laporan <strong>#<?= e((string) $denda['kode_laporan']) ?></strong> sebesar <strong><?= e(rupiah((string) $denda['nominal'])) ?></strong> sudah tercatat Lunas.</p>
            </div>
            <dl class="simulation-details">
                <div><dt>Nama pengguna</dt><dd><?= e((string) $denda['nama_lengkap']) ?></dd></div>
                <div><dt>Kategori laporan</dt><dd><?= e((string) $denda['kategori']) ?></dd></div>
                <?php if (!empty($denda['kode_booking'])): ?>
                    <div><dt>Pemesanan</dt><dd>#<?= e((string) $denda['kode_booking']) ?> · <?= e((string) ($denda['nama_ruangan'] ?? '')) ?></dd></div>
                <?php endif; ?>
                <div class="simulation-details__amount"><dt>Nominal</dt><dd><?= e(rupiah((string) $denda['nominal'])) ?></dd></div>
            </dl>
            <div class="simulation-actions">
                <p class="simulation-disclaimer">Denda yang sudah Lunas tidak dapat dikembalikan. Pembayaran denda tidak mengubah status pembayaran pemesanan.</p>
                <a class="btn btn--primary btn--block" href="<?= e(url(auth_check() ? 'denda' : 'login')) ?>"><?= auth_check() ? 'Kembali ke daftar denda' : 'Masuk ke akun VELORA' ?></a>
            </div>
        <?php elseif ($sudahKedaluwarsa): ?>
            <div class="simulation-result simulation-result--expired">
                <span class="simulation-result__icon"><?= ikon('clock', 'icon') ?></span>
                <p class="booking-panel__eyebrow">KODE QR TIDAK AKTIF</p>
                <h1 id="simulation-title">Kode pembayaran kedaluwarsa</h1>
                <p>Kode QRIS untuk denda <strong>#<?= e((string) $denda['kode_laporan']) ?></strong> sudah tidak berlaku. Buka halaman denda untuk membuat kode baru.</p>
            </div>
            <div class="simulation-actions">
                <a class="btn btn--primary btn--block" href="<?= e(url(auth_check() ? 'denda' : 'login')) ?>">Buka halaman denda</a>
            </div>
        <?php elseif ($bisaSimulasi): ?>
            <div class="simulation-result">
                <span class="simulation-result__icon simulation-result__icon--pending"><?= ikon('qr-code', 'icon') ?></span>
                <p class="booking-panel__eyebrow">PEMBAYARAN DENDA</p>
                <h1 id="simulation-title">Pindai QRIS VELORA</h1>
                <p>Pembayaran denda terpisah dari tagihan pemesanan. Pindai kode QR di bawah dengan ponsel, lalu tekan tombol simulasi pada halaman yang terbuka.</p>
            </div>

            <?php if ($qrSvg !== null): ?>
                <div class="qris-code" role="img" aria-label="Kode QR pembayaran denda <?= e((string) $denda['nama_merchant']) ?>">
                    <?= $qrSvg ?>
                </div>
                <p class="qris-merchant"><?= e((string) $denda['nama_merchant']) ?></p>
            <?php elseif ($gambar !== null): ?>
                <div class="qris-code qris-code--image">
                    <img src="<?= e($gambar) ?>" alt="Kode QRIS pembayaran denda">
                </div>
                <p class="qris-merchant"><?= e((string) $denda['nama_merchant']) ?></p>
            <?php else: ?>
                <div class="qris-placeholder">
                    <span class="qris-placeholder__icon"><?= ikon('qr-code', 'icon') ?></span>
                    <h3>Kode QR belum dapat ditampilkan</h3>
                    <p>Muat ulang halaman beberapa saat lagi. Untuk demonstrasi, gunakan tombol simulasi di bawah.</p>
                </div>
            <?php endif; ?>

            <p class="qris-amount"><?= e(rupiah((string) $denda['nominal'])) ?></p>

            <dl class="simulation-details">
                <div><dt>Nama pengguna</dt><dd><?= e((string) $denda['nama_lengkap']) ?></dd></div>
                <div><dt>Laporan</dt><dd>#<?= e((string) $denda['kode_laporan']) ?> · <?= e((string) $denda['kategori']) ?></dd></div>
                <?php if (!empty($denda['kode_booking'])): ?>
                    <div><dt>Pemesanan</dt><dd>#<?= e((string) $denda['kode_booking']) ?> · <?= e((string) ($denda['nama_ruangan'] ?? '')) ?></dd></div>
                <?php endif; ?>
                <div><dt>Alasan denda</dt><dd><?= e((string) $denda['alasan']) ?></dd></div>
                <div><dt>Berlaku sampai</dt><dd><?= e(admin_evaluasi_waktu((string) $denda['token_expires_at'])) ?></dd></div>
            </dl>

            <form method="post" action="/api/pelaporan.php?action=simulasi-bayar-denda" data-ajax class="simulation-action">
                <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <div class="alert" data-form-alert hidden></div>
                <button class="btn btn--primary btn--block" type="submit">
                    Simulasikan Pembayaran Denda <?= ikon('arrow-right', 'icon icon--sm') ?>
                </button>
            </form>
            <p class="simulation-disclaimer">Mode demonstrasi: tidak ada uang yang ditarik. Tombol ini hanya memperbarui status denda pada aplikasi VELORA.</p>
        <?php else: ?>
            <div class="simulation-result simulation-result--expired">
                <span class="simulation-result__icon"><?= ikon('circle-alert', 'icon') ?></span>
                <p class="booking-panel__eyebrow">KODE QR TIDAK BERLAKU</p>
                <h1 id="simulation-title">Pembayaran tidak dapat diproses</h1>
                <p>Kode QRIS ini sudah digunakan atau status denda sudah berubah. Buka halaman denda untuk melihat status terbaru.</p>
            </div>
        <?php endif; ?>
    </section>
    <p class="simulation-page__footnote">Halaman simulasi pembayaran aman digunakan untuk demonstrasi; tidak terhubung ke payment gateway.</p>
</main>
<?php halaman_selesai(); ?>
