<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$pdo = db();
$jumlah = (int) $pdo->query('SELECT COUNT(*) FROM rating')->fetchColumn();
$pagination = pagination_state($jumlah);
$sql = 'SELECT x.id_rating, x.nilai, x.ulasan, x.created_at,
            u.nama_lengkap, b.kode AS kode_booking, r.nama AS nama_ruangan
     FROM rating x
     JOIN users u ON u.id_user = x.id_user
     JOIN booking b ON b.id_booking = x.id_booking
     JOIN room r ON r.id_room = x.id_room
     ORDER BY x.created_at DESC, x.id_rating DESC';
if ($pagination['batas'] !== null) {
    $sql .= ' LIMIT ' . (int) $pagination['batas'] . ' OFFSET ' . (int) $pagination['offset'];
}
$daftar = $pdo->query($sql)->fetchAll();

halaman_mulai(
    'Riwayat Penilaian',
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
                <a href="<?= e(url('admin-rating')) ?>">Ringkasan Evaluasi</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Riwayat Penilaian</span>
            </nav>

            <div class="admin-page-head">
                <div>
                    <p class="content__date">RIWAYAT PENILAIAN</p>
                    <h1 class="admin-page-head__title">Riwayat Penilaian</h1>
                    <p class="content__lead">Tinjau rating dan ulasan yang dikirim pengguna setelah pemesanan selesai.</p>
                </div>
            </div>

            <nav class="eval-tabs" aria-label="Bagian rating">
                <a class="eval-tab" href="<?= e(url('admin-rating')) ?>">Ringkasan Evaluasi</a>
                <a class="eval-tab is-active" href="<?= e(url('admin-rating-riwayat')) ?>" aria-current="page">Riwayat Penilaian</a>
            </nav>

            <?= flash_render() ?>

            <div class="eval-section-head">
                <div><h2>Daftar Penilaian</h2><p><?= $jumlah ?> penilaian dari pemesanan Selesai, diurutkan dari yang terbaru.</p></div>
                <span class="report-list-count"><?= $jumlah ?> ulasan</span>
            </div>

            <section class="eval-panel eval-table-panel">
                <?php if ($daftar === []): ?>
                    <div class="eval-empty">Belum ada penilaian yang dikirim pengguna.</div>
                <?php else: ?>
                    <div class="report-table-scroll">
                        <table class="report-table" style="min-width:1050px;">
                            <thead><tr><th scope="col">Pengguna</th><th scope="col">Ruangan</th><th scope="col">Rating</th><th scope="col">Tanggal Ulasan</th><th scope="col">Ulasan</th><th scope="col">Aksi</th></tr></thead>
                            <tbody>
                                <?php foreach ($daftar as $ulasan): ?>
                                    <tr>
                                        <td><strong><?= e((string) $ulasan['nama_lengkap']) ?></strong><small><?= e((string) $ulasan['kode_booking']) ?></small></td>
                                        <td><?= e((string) $ulasan['nama_ruangan']) ?></td>
                                        <td><span class="eval-rating-row"><?= rating_bintang((int) $ulasan['nilai']) ?> <?= (int) $ulasan['nilai'] ?> / 5</span></td>
                                        <td><?= e(tanggal_singkat((string) $ulasan['created_at'])) ?></td>
                                        <td><span class="eval-review-quote"><?= $ulasan['ulasan'] === '' ? '<span class="muted">Tanpa komentar</span>' : '“' . e((string) $ulasan['ulasan']) . '”' ?></span></td>
                                        <td><div class="eval-actions"><a class="btn btn--quiet btn--sm" href="<?= e(url('admin-rating-detail', ['id' => (int) $ulasan['id_rating']])) ?>">Lihat detail</a></div></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?= pagination_render($pagination, 'admin-rating-riwayat') ?>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
