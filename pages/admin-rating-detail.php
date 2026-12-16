<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$idRating = pemesanan_integer($_GET['id'] ?? null);
if ($idRating === false) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

$pdo = db();
$stmt = $pdo->prepare(
    'SELECT x.id_rating, x.nilai, x.aspek, x.ulasan, x.created_at, x.id_room,
            u.nama_lengkap, b.kode AS kode_booking, b.mulai, b.selesai,
            b.status AS status_booking, r.nama AS nama_ruangan
     FROM rating x
     JOIN users u ON u.id_user = x.id_user
     JOIN booking b ON b.id_booking = x.id_booking
     JOIN room r ON r.id_room = x.id_room
     WHERE x.id_rating = ? LIMIT 1'
);
$stmt->execute([(int) $idRating]);
$ulasan = $stmt->fetch();
if (!$ulasan) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

$stmt = $pdo->prepare('SELECT COUNT(*) AS jumlah, AVG(nilai) AS rata FROM rating WHERE id_room = ?');
$stmt->execute([(int) $ulasan['id_room']]);
$ringkasanRuangan = $stmt->fetch() ?: [];
$aspek = json_decode((string) ($ulasan['aspek'] ?? ''), true);
$aspek = is_array($aspek) ? array_values(array_filter($aspek, 'is_string')) : [];

halaman_mulai(
    'Detail Ulasan ' . (string) $ulasan['nama_ruangan'],
    'page-dashboard page-admin-evaluasi',
    [
        '/assets/css/pages/dashboard.css',
        '/assets/css/pages/pemesanan.css',
        '/assets/css/pages/pelaporan.css',
        '/assets/css/pages/admin-pemesanan.css',
        '/assets/css/pages/rating.css',
        '/assets/css/pages/admin-evaluasi.css',
    ]
);
?>
<div class="app">
    <?= sidebar('admin-ulasan') ?>
    <div class="app__main">
        <?= topbar('Rating dan Evaluasi') ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('admin-rating-riwayat')) ?>">Kembali ke Riwayat Penilaian</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Detail Ulasan</span>
            </nav>

            <div class="admin-page-head">
                <div>
                    <p class="content__date">DETAIL ULASAN</p>
                    <h1 class="admin-page-head__title">Detail Ulasan</h1>
                    <p class="content__lead"><?= e((string) $ulasan['nama_ruangan']) ?> · <?= e((string) $ulasan['kode_booking']) ?></p>
                </div>
            </div>

            <?= flash_render() ?>

            <div class="eval-detail-grid">
                <section class="eval-detail-card">
                    <div class="eval-detail-card__lead">
                        <div><h2>Ulasan Pengguna</h2><p class="muted" style="font-size:var(--text-xs);"><?= e((string) $ulasan['nama_lengkap']) ?></p></div>
                        <p class="muted" style="font-size:var(--text-xs);">Diulas pada <?= e(tanggal_singkat((string) $ulasan['created_at'])) ?></p>
                    </div>

                    <div class="eval-rating-box">
                        <span>Rating keseluruhan</span>
                        <strong><?= rating_bintang((int) $ulasan['nilai']) ?> <?= (int) $ulasan['nilai'] ?> / 5</strong>
                    </div>

                    <p class="muted" style="margin-top:16px;font-size:var(--text-xs);font-weight:600;">Komentar</p>
                    <p class="eval-review-text"><?= $ulasan['ulasan'] === '' ? 'Pengguna tidak menuliskan komentar.' : e((string) $ulasan['ulasan']) ?></p>

                    <?php if ($aspek !== []): ?>
                        <p class="muted" style="margin-top:16px;font-size:var(--text-xs);font-weight:600;">Topik yang disebut</p>
                        <div class="eval-review-aspects">
                            <?php foreach ($aspek as $item): ?><span><?= e($item) ?></span><?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <aside class="eval-detail-card">
                    <h2>Informasi Pemesanan</h2>
                    <dl class="report-facts" style="grid-template-columns:1fr;">
                        <div style="display:flex;justify-content:space-between;gap:16px;">
                            <dt style="margin:0;">Kode pemesanan</dt>
                            <dd style="text-align:right;"><?= e((string) $ulasan['kode_booking']) ?></dd>
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:16px;">
                            <dt style="margin:0;">Ruangan</dt>
                            <dd style="text-align:right;"><?= e((string) $ulasan['nama_ruangan']) ?></dd>
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:16px;">
                            <dt style="margin:0;">Tanggal penggunaan</dt>
                            <dd style="text-align:right;"><?= e(rentang_tanggal((string) $ulasan['mulai'], (string) $ulasan['selesai'])) ?></dd>
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:16px;">
                            <dt style="margin:0;">Waktu penggunaan</dt>
                            <dd style="text-align:right;"><?= e(jam_rentang((string) $ulasan['mulai'], (string) $ulasan['selesai'])) ?></dd>
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:16px;">
                            <dt style="margin:0;">Status pemesanan</dt>
                            <dd style="text-align:right;"><?= pil_status((string) $ulasan['status_booking']) ?></dd>
                        </div>
                        <div class="report-facts__total">
                            <dt>Rata-rata rating ruangan</dt>
                            <dd><?= ($ringkasanRuangan['rata'] ?? null) === null ? '—' : e(number_format((float) $ringkasanRuangan['rata'], 1, ',', '.')) ?> / 5</dd>
                        </div>
                    </dl>
                    <p class="muted" style="margin-top:13px;font-size:var(--text-xs);line-height:1.55;"><?= (int) ($ringkasanRuangan['jumlah'] ?? 0) ?> ulasan tercatat untuk ruangan ini. Admin hanya dapat melihat, tidak mengubah rating atau ulasan pengguna.</p>
                </aside>
            </div>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
