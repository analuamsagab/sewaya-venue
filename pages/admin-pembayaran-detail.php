<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$idPayment = pemesanan_integer($_GET['id'] ?? null);
if ($idPayment === false) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

$pdo = db();
$stmt = $pdo->prepare(
    'SELECT p.id_payment, p.nominal, p.status AS status_pembayaran, p.nama_merchant,
            p.batas_bayar, p.lunas_at, p.created_at AS payment_created_at,
            b.id_booking, b.kode, b.status AS status_booking, b.mulai, b.selesai,
            b.total_biaya, b.nilai_sewa_snapshot, b.diskon_persen_snapshot,
            b.nilai_diskon_snapshot, b.biaya_layanan_snapshot, b.jumlah_jam,
            b.jenis_durasi, b.jenis_sesi, b.periode_sesi, b.jumlah_hari,
            b.harga_per_jam_snapshot, b.harga_per_sesi_snapshot, b.harga_per_hari_snapshot,
            u.nama_lengkap AS nama_pemesan, u.email AS email_pemesan,
            r.nama AS nama_ruangan
     FROM booking_payment p
     JOIN booking b ON b.id_booking = p.id_booking
     JOIN users u ON u.id_user = b.id_user
     JOIN room r ON r.id_room = b.id_room
     WHERE p.id_payment = ? LIMIT 1'
);
$stmt->execute([(int) $idPayment]);
$tagihan = $stmt->fetch();
if (!$tagihan) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

$stmt = $pdo->prepare(
    'SELECT jenis, nama_snapshot, jumlah, satuan_snapshot, subtotal_snapshot
     FROM booking_item WHERE id_booking = ? ORDER BY id_booking_item'
);
$stmt->execute([(int) $tagihan['id_booking']]);
$items = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT status_lama, status_baru, pelaku, catatan, created_at
     FROM booking_payment_status_log
     WHERE id_payment = ? ORDER BY created_at ASC, id_log ASC'
);
$stmt->execute([(int) $idPayment]);
$logPembayaran = $stmt->fetchAll();

$jumlahItem = 0;
foreach ($items as $item) {
    if ((string) $item['jenis'] !== 'vendor_luar' && $item['subtotal_snapshot'] !== null) {
        $jumlahItem += (int) round((float) $item['subtotal_snapshot']);
    }
}
$diskon = (int) round((float) ($tagihan['nilai_diskon_snapshot'] ?? 0));
$layanan = (int) round((float) ($tagihan['biaya_layanan_snapshot'] ?? 0));
$sewa = $tagihan['nilai_sewa_snapshot'] !== null
    ? (int) round((float) $tagihan['nilai_sewa_snapshot'])
    : max(0, (int) round((float) $tagihan['total_biaya']) - $jumlahItem - $layanan + $diskon);
$adaRincian = $tagihan['nilai_sewa_snapshot'] !== null || $items !== [] || $layanan > 0 || $diskon > 0;
$dibatalkan = (string) $tagihan['status_booking'] === 'Dibatalkan';

halaman_mulai(
    'Detail Pembayaran ' . admin_evaluasi_nomor_tagihan((string) $tagihan['kode']),
    'page-dashboard page-admin-evaluasi',
    [
        '/assets/css/pages/dashboard.css',
        '/assets/css/pages/pemesanan.css',
        '/assets/css/pages/pelaporan.css',
        '/assets/css/pages/admin-pemesanan.css',
        '/assets/css/pages/admin-evaluasi.css',
    ]
);
?>
<div class="app">
    <?= sidebar('admin-pembayaran') ?>
    <div class="app__main">
        <?= topbar('Pengelolaan Pembayaran') ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('admin-pembayaran', ['tab' => 'tagihan'])) ?>">Kembali ke Daftar Pembayaran</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Detail Pembayaran</span>
            </nav>

            <div class="admin-page-head">
                <div>
                    <p class="content__date">DETAIL PEMBAYARAN</p>
                    <h1 class="admin-page-head__title">Detail Pembayaran</h1>
                    <p class="content__lead">Lihat rincian tagihan dan riwayat perubahan status <?= e(admin_evaluasi_nomor_tagihan((string) $tagihan['kode'])) ?>.</p>
                </div>
            </div>

            <?= flash_render() ?>

            <div class="eval-detail-grid">
                <section class="eval-detail-card">
                    <div class="eval-detail-card__lead">
                        <h2>Ringkasan Tagihan</h2>
                        <?= pil_status_pembayaran((string) $tagihan['status_pembayaran']) ?>
                    </div>
                    <dl class="report-facts">
                        <div><dt>Nomor tagihan</dt><dd><?= e(admin_evaluasi_nomor_tagihan((string) $tagihan['kode'])) ?></dd></div>
                        <div><dt>Kode pemesanan</dt><dd><?= e((string) $tagihan['kode']) ?></dd></div>
                        <div><dt>Pemesan</dt><dd><?= e((string) $tagihan['nama_pemesan']) ?></dd></div>
                        <div><dt>Ruangan</dt><dd><?= e((string) $tagihan['nama_ruangan']) ?></dd></div>
                        <div><dt>Waktu mulai penggunaan</dt><dd><?= e(admin_evaluasi_waktu((string) $tagihan['mulai'])) ?></dd></div>
                        <div><dt>Status pemesanan</dt><dd><?= pil_status((string) $tagihan['status_booking']) ?><?php if ($dibatalkan): ?><small class="eval-cell-danger">Tagihan tidak lagi aktif</small><?php endif; ?></dd></div>
                        <div><dt>Metode pembayaran</dt><dd>QRIS simulasi</dd></div>
                        <div><dt>Waktu pembayaran</dt><dd><?= $tagihan['status_pembayaran'] === 'Lunas' ? e(admin_evaluasi_waktu((string) $tagihan['lunas_at'])) : '—' ?></dd></div>
                    </dl>

                    <h2 style="margin-top:22px;padding-top:16px;border-top:1px solid var(--border);">Rincian Harga Terkunci</h2>
                    <dl class="report-facts" style="grid-template-columns:1fr;">
                        <?php if ($adaRincian): ?>
                            <div style="display:flex;justify-content:space-between;gap:16px;border-bottom:1px solid var(--border-soft);">
                                <dt style="margin:0;">Sewa ruangan<?= (int) ($tagihan['jumlah_jam'] ?? 0) > 0 ? ' · ' . (int) $tagihan['jumlah_jam'] . ' jam' : '' ?></dt>
                                <dd style="text-align:right;"><?= e(rupiah($sewa)) ?></dd>
                            </div>
                            <?php if ($diskon > 0): ?>
                                <div style="display:flex;justify-content:space-between;gap:16px;border-bottom:1px solid var(--border-soft);">
                                    <dt style="margin:0;">Diskon sewa (<?= (int) $tagihan['diskon_persen_snapshot'] ?>%)</dt>
                                    <dd style="text-align:right;">−<?= e(rupiah($diskon)) ?></dd>
                                </div>
                            <?php endif; ?>
                            <?php foreach ($items as $item): ?>
                                <div style="display:flex;justify-content:space-between;gap:16px;border-bottom:1px solid var(--border-soft);">
                                    <dt style="margin:0;"><?= e((string) $item['nama_snapshot']) ?><?= (int) $item['jumlah'] > 1 ? ' × ' . (int) $item['jumlah'] : '' ?></dt>
                                    <dd style="text-align:right;"><?= $item['jenis'] === 'vendor_luar' ? 'Dibayar langsung' : ($item['subtotal_snapshot'] === null ? 'Menunggu Admin' : e(rupiah((string) $item['subtotal_snapshot']))) ?></dd>
                                </div>
                            <?php endforeach; ?>
                            <?php if ($layanan > 0): ?>
                                <div style="display:flex;justify-content:space-between;gap:16px;border-bottom:1px solid var(--border-soft);">
                                    <dt style="margin:0;">Biaya layanan</dt>
                                    <dd style="text-align:right;"><?= e(rupiah($layanan)) ?></dd>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                        <div class="report-facts__total" style="border-top:1px solid var(--border);">
                            <dt>Total tagihan</dt>
                            <dd><?= e(rupiah((string) $tagihan['nominal'])) ?></dd>
                        </div>
                    </dl>
                </section>

                <aside class="eval-detail-card">
                    <div class="eval-detail-card__lead">
                        <div><h2>Riwayat Pembayaran</h2><p class="muted" style="font-size:var(--text-xs);">Perubahan status dicatat otomatis.</p></div>
                    </div>
                    <?php if ($logPembayaran === []): ?>
                        <p class="eval-empty">Belum ada riwayat perubahan status.</p>
                    <?php else: ?>
                        <div style="display:grid;gap:10px;margin-top:14px;">
                            <?php foreach ($logPembayaran as $log): ?>
                                <article style="padding:12px 14px;border:1px solid var(--border-soft);border-radius:var(--r-md);background:var(--cream-100);">
                                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;">
                                        <?= pil_status_pembayaran((string) $log['status_baru']) ?>
                                        <small class="muted"><?= e(admin_evaluasi_waktu((string) $log['created_at'])) ?></small>
                                    </div>
                                    <p style="margin-top:7px;color:var(--text-soft);font-size:var(--text-xs);line-height:1.5;">
                                        <?= e((string) ($log['pelaku'] ?: 'Sistem')) ?><?= $log['catatan'] ? ' · ' . e((string) $log['catatan']) : '' ?>
                                    </p>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <aside class="eval-notice" style="margin:16px 0 0;">
                        <?= ikon('info', 'icon icon--sm') ?>
                        <div>Pembayaran pemesanan diproses otomatis. Admin tidak memverifikasi bukti pembayaran. Pembayaran yang sudah lunas tidak dapat dikembalikan.</div>
                    </aside>
                </aside>
            </div>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
