<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$idDenda = pemesanan_integer($_GET['id'] ?? null);
if ($idDenda === false) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

$pdo = db();
$stmt = $pdo->prepare(
    'SELECT d.id_denda, d.id_laporan, d.nominal, d.alasan, d.status, d.created_at, d.lunas_at,
            l.kode AS kode_laporan, l.kategori,
            b.kode AS kode_booking,
            u.nama_lengkap AS nama_pengguna
     FROM denda d
     JOIN laporan l ON l.id_laporan = d.id_laporan
     JOIN users u ON u.id_user = d.id_user
     LEFT JOIN booking b ON b.id_booking = l.id_booking
     WHERE d.id_denda = ? LIMIT 1'
);
$stmt->execute([(int) $idDenda]);
$denda = $stmt->fetch();
if (!$denda) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
if ((string) $denda['status'] === 'Lunas') {
    flash_set('info', 'Denda ini sudah tercatat Lunas.');
    redirect('admin-pembayaran', ['tab' => 'denda']);
}

halaman_mulai(
    'Catat Pembayaran Denda',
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
                <a href="<?= e(url('admin-pembayaran', ['tab' => 'denda'])) ?>">Kembali ke Denda &amp; Ganti Rugi</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Catat Pembayaran</span>
            </nav>

            <div class="admin-page-head">
                <div>
                    <p class="content__date">PENCATATAN PEMBAYARAN</p>
                    <h1 class="admin-page-head__title">Catat Pembayaran Denda</h1>
                    <p class="content__lead">Gunakan formulir ini setelah pembayaran denda diterima.</p>
                </div>
            </div>

            <?= flash_render() ?>

            <div class="eval-detail-grid">
                <section class="eval-detail-card">
                    <h2>Pencatatan Pembayaran</h2>
                    <p class="muted" style="margin-top:6px;font-size:var(--text-sm);">Konfirmasi perubahan status pembayaran untuk sanksi ini.</p>

                    <div class="eval-summary-grid" style="margin:17px 0 15px;">
                        <div class="eval-summary-card">
                            <span class="muted" style="font-size:var(--text-xs);font-weight:600;">Status saat ini</span>
                            <p style="margin-top:8px;"><span class="report-status is-waiting"><?= e((string) $denda['status']) ?></span></p>
                        </div>
                        <div class="eval-summary-card">
                            <span class="muted" style="font-size:var(--text-xs);font-weight:600;">Status setelah disimpan</span>
                            <p style="margin-top:8px;"><span class="report-status is-complete">Lunas</span></p>
                        </div>
                    </div>

                    <div class="field">
                        <label class="field__label" for="waktu_pencatatan">Waktu pencatatan</label>
                        <input class="input" id="waktu_pencatatan" type="text" value="<?= e(tanggal_indonesia(date('Y-m-d')) . ' · ' . date('H.i') . ' WIB') ?>" readonly>
                    </div>

                    <aside class="eval-notice" style="margin:16px 0 0;">
                        <?= ikon('info', 'icon icon--sm') ?>
                        <div><strong>Pencatatan ini hanya untuk denda.</strong><br>Status pemesanan tetap. Pembayaran denda yang sudah lunas tidak dapat dikembalikan.</div>
                    </aside>

                    <form method="post" action="/api/admin-pembayaran.php?action=denda-lunas" data-ajax class="profile-form" style="margin-top:16px;">
                        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="id_denda" value="<?= (int) $denda['id_denda'] ?>">
                        <div class="profile-form__alert" data-form-alert role="alert" hidden></div>
                        <div class="profile-form__actions">
                            <a class="btn btn--ghost" href="<?= e(url('admin-pembayaran', ['tab' => 'denda'])) ?>">Batal</a>
                            <button class="btn btn--primary" type="submit">Simpan Pembayaran</button>
                        </div>
                    </form>
                </section>

                <aside class="eval-detail-card">
                    <h2>Ringkasan Sanksi</h2>
                    <dl class="report-facts" style="grid-template-columns:1fr;">
                        <div style="display:flex;justify-content:space-between;gap:16px;">
                            <dt style="margin:0;">Nomor tagihan</dt>
                            <dd style="text-align:right;"><?= e(admin_evaluasi_nomor_denda((int) $denda['id_denda'], (string) $denda['kategori'])) ?></dd>
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:16px;">
                            <dt style="margin:0;">Nomor laporan</dt>
                            <dd style="text-align:right;"><a href="<?= e(url('laporan-detail', ['id' => (int) $denda['id_laporan']])) ?>"><?= e((string) $denda['kode_laporan']) ?></a></dd>
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:16px;">
                            <dt style="margin:0;">Kode pemesanan</dt>
                            <dd style="text-align:right;"><?= $denda['kode_booking'] ? e((string) $denda['kode_booking']) : '—' ?></dd>
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:16px;">
                            <dt style="margin:0;">Pemesan</dt>
                            <dd style="text-align:right;"><?= e((string) $denda['nama_pengguna']) ?></dd>
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:16px;">
                            <dt style="margin:0;">Jenis sanksi</dt>
                            <dd style="text-align:right;"><?= e(admin_evaluasi_jenis_sanksi((string) $denda['kategori'])) ?></dd>
                        </div>
                        <div class="report-facts__total">
                            <dt>Nominal denda</dt>
                            <dd><?= e(rupiah((string) $denda['nominal'])) ?></dd>
                        </div>
                    </dl>
                    <p class="muted" style="margin-top:13px;font-size:var(--text-xs);line-height:1.55;">Alasan: <?= nl2br(e((string) $denda['alasan'])) ?></p>
                </aside>
            </div>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
