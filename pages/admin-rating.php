<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$pdo = db();
$ringkasan = $pdo->query('SELECT COUNT(*) AS jumlah, AVG(nilai) AS rata FROM rating')->fetch() ?: [];
$jumlahRating = (int) ($ringkasan['jumlah'] ?? 0);
$rataKeseluruhan = $ringkasan['rata'] === null ? null : (float) $ringkasan['rata'];

$perRuangan = $pdo->query(
    'SELECT r.id_room, r.nama, COUNT(x.id_rating) AS jumlah, AVG(x.nilai) AS rata
     FROM room r JOIN rating x ON x.id_room = r.id_room
     GROUP BY r.id_room, r.nama
     ORDER BY rata DESC, r.nama ASC'
)->fetchAll();

$ulasan = $pdo->query(
    'SELECT x.id_rating, x.nilai, x.aspek, x.ulasan, x.created_at,
            u.nama_lengkap, b.kode AS kode_booking, r.nama AS nama_ruangan
     FROM rating x
     JOIN users u ON u.id_user = x.id_user
     JOIN booking b ON b.id_booking = x.id_booking
     JOIN room r ON r.id_room = x.id_room
     ORDER BY x.created_at DESC, x.id_rating DESC'
)->fetchAll();

$aspekHitung = [];
foreach ($ulasan as $baris) {
    $aspek = json_decode((string) ($baris['aspek'] ?? ''), true);
    if (!is_array($aspek)) {
        continue;
    }
    foreach ($aspek as $item) {
        if (is_string($item) && $item !== '') {
            $aspekHitung[$item] = ($aspekHitung[$item] ?? 0) + 1;
        }
    }
}

$aspekLayanan = ['Petugas ramah', 'Proses check-in lancar'];
$aspekFasilitas = ['Ruangan bersih', 'AC sejuk', 'Proyektor lancar', 'Wi-Fi stabil', 'Pencahayaan nyaman'];
$layananCount = 0;
foreach ($aspekLayanan as $item) {
    $layananCount += $aspekHitung[$item] ?? 0;
}
$fasilitasHitung = [];
foreach ($aspekFasilitas as $item) {
    if (($aspekHitung[$item] ?? 0) > 0) {
        $fasilitasHitung[$item] = $aspekHitung[$item];
    }
}
arsort($fasilitasHitung);
$fasilitasCount = array_sum($fasilitasHitung);
$ruanganTerendah = null;
foreach ($perRuangan as $ruangan) {
    if ((float) $ruangan['rata'] < 4.0) {
        $ruanganTerendah = $ruangan;
        break;
    }
}
$terbaru = array_slice($ulasan, 0, 5);

halaman_mulai(
    'Rating dan Evaluasi',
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
                <a href="<?= e(url('dashboard')) ?>">Dashboard</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Rating &amp; Ulasan</span>
            </nav>

            <div class="admin-page-head">
                <div>
                    <p class="content__date">RATING &amp; ULASAN</p>
                    <h1 class="admin-page-head__title">Rating dan Evaluasi</h1>
                    <p class="content__lead">Pantau penilaian pengguna dan evaluasi kualitas pelayanan serta kondisi ruangan.</p>
                </div>
            </div>

            <nav class="eval-tabs" aria-label="Bagian rating">
                <a class="eval-tab is-active" href="<?= e(url('admin-rating')) ?>" aria-current="page">Ringkasan Evaluasi</a>
                <a class="eval-tab" href="<?= e(url('admin-rating-riwayat')) ?>">Riwayat Penilaian</a>
            </nav>

            <?= flash_render() ?>

            <div class="eval-section-head">
                <div>
                    <h2>Rata-rata Rating per Ruangan</h2>
                    <p>Rating pengguna sepanjang waktu, dibulatkan satu angka desimal.</p>
                </div>
                <span class="report-list-count"><?= $jumlahRating ?> ulasan · rata-rata <?= $rataKeseluruhan === null ? '—' : e(number_format($rataKeseluruhan, 1, ',', '.')) ?>/5</span>
            </div>

            <?php if ($perRuangan === []): ?>
                <section class="eval-panel"><p class="eval-empty">Belum ada rating yang dikirim pengguna.</p></section>
            <?php else: ?>
                <section class="eval-room-grid" aria-label="Rata-rata rating per ruangan">
                    <?php foreach ($perRuangan as $ruangan): ?>
                        <article class="eval-room-card">
                            <span><?= e((string) $ruangan['nama']) ?></span>
                            <strong><span aria-hidden="true" style="color:var(--brown-400);">★</span> <?= e(number_format((float) $ruangan['rata'], 1, ',', '.')) ?><small>/ 5</small></strong>
                            <span><?= (int) $ruangan['jumlah'] ?> ulasan</span>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>

            <div class="eval-section-head">
                <div><h2>Ringkasan Evaluasi</h2><p>Temuan dari <?= $jumlahRating ?> ulasan yang masuk.</p></div>
            </div>

            <section class="eval-summary-grid" aria-label="Ringkasan evaluasi">
                <article class="eval-summary-card">
                    <div class="eval-summary-card__head">
                        <h3>Pelayanan</h3>
                        <span class="eval-tag <?= $layananCount > 0 ? 'eval-tag--safe' : '' ?>"><?= $layananCount > 0 ? 'Ada masukan' : 'Belum cukup masukan' ?></span>
                    </div>
                    <?php if ($jumlahRating === 0): ?>
                        <p>Belum ada ulasan yang dapat menyimpulkan kualitas pelayanan.</p>
                    <?php elseif ($layananCount === 0): ?>
                        <p>Belum ada ulasan yang menyebut aspek pelayanan staf atau proses check-in.</p>
                    <?php else: ?>
                        <p><?= $layananCount ?> sebutan aspek pelayanan dari <?= $jumlahRating ?> ulasan.</p>
                        <ul>
                            <?php foreach ($aspekLayanan as $item): ?>
                                <?php if (($aspekHitung[$item] ?? 0) > 0): ?><li><?= e($item) ?> · <?= (int) $aspekHitung[$item] ?> ulasan</li><?php endif; ?>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </article>

                <article class="eval-summary-card">
                    <div class="eval-summary-card__head">
                        <h3>Kondisi Ruangan</h3>
                        <span class="eval-tag <?= $ruanganTerendah !== null ? 'eval-tag--found' : 'eval-tag--safe' ?>"><?= $ruanganTerendah !== null ? 'Temuan fasilitas' : ($jumlahRating > 0 ? 'Tidak ada temuan' : 'Belum cukup masukan') ?></span>
                    </div>
                    <?php if ($jumlahRating === 0): ?>
                        <p>Belum ada ulasan yang dapat menyimpulkan kondisi ruangan.</p>
                    <?php else: ?>
                        <p><?= $fasilitasCount > 0 ? $fasilitasCount . ' sebutan aspek fasilitas dari ' . $jumlahRating . ' ulasan.' : 'Tidak ada aspek fasilitas yang disebut pada ulasan.' ?></p>
                        <?php if ($fasilitasHitung !== []): ?>
                            <ul>
                                <?php foreach (array_slice($fasilitasHitung, 0, 3, true) as $item => $jumlah): ?>
                                    <li><?= e((string) $item) ?> · <?= (int) $jumlah ?> ulasan</li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <?php if ($ruanganTerendah !== null): ?>
                            <p>Rata-rata terendah: <strong><?= e((string) $ruanganTerendah['nama']) ?></strong> (<?= e(number_format((float) $ruanganTerendah['rata'], 1, ',', '.')) ?>/5).</p>
                        <?php endif; ?>
                    <?php endif; ?>
                </article>
            </section>

            <div class="eval-section-head">
                <div><h2>Ulasan Terbaru</h2><p>Lima ulasan terakhir dari pemesanan yang sudah selesai.</p></div>
                <a class="btn btn--quiet btn--sm" href="<?= e(url('admin-rating-riwayat')) ?>">Lihat riwayat</a>
            </div>

            <section class="eval-panel eval-table-panel">
                <?php if ($terbaru === []): ?>
                    <div class="eval-empty">Belum ada ulasan terbaru.</div>
                <?php else: ?>
                    <div class="report-table-scroll">
                        <table class="report-table">
                            <thead><tr><th scope="col">Pengguna / Pemesanan</th><th scope="col">Ruangan</th><th scope="col">Rating</th><th scope="col">Tanggal Ulasan</th><th scope="col">Aksi</th></tr></thead>
                            <tbody>
                                <?php foreach ($terbaru as $ulasanBaris): ?>
                                    <tr>
                                        <td><strong><?= e((string) $ulasanBaris['nama_lengkap']) ?></strong><small><?= e((string) $ulasanBaris['kode_booking']) ?></small></td>
                                        <td><?= e((string) $ulasanBaris['nama_ruangan']) ?></td>
                                        <td><span class="eval-rating-row"><?= rating_bintang((int) $ulasanBaris['nilai']) ?> <?= (int) $ulasanBaris['nilai'] ?> / 5</span></td>
                                        <td><?= e(tanggal_singkat((string) $ulasanBaris['created_at'])) ?></td>
                                        <td><div class="eval-actions"><a class="btn btn--quiet btn--sm" href="<?= e(url('admin-rating-detail', ['id' => (int) $ulasanBaris['id_rating']])) ?>">Lihat detail</a></div></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
