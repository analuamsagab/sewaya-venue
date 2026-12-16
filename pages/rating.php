<?php
declare(strict_types=1);

auth_require();
header('Cache-Control: no-store, private');
if (!has_role('User')) {
    redirect('dashboard');
}

$pdo = db();
$idUser = (int) auth_user()['id_user'];
$filter = is_string($_GET['filter'] ?? null) ? (string) $_GET['filter'] : '';
if (!in_array($filter, ['', 'perlu', 'riwayat'], true)) {
    $filter = '';
}

$stmt = $pdo->prepare(
    'SELECT b.id_booking, b.kode, b.mulai, b.selesai, b.status,
            b.jam_keluar_aktual, b.terlambat, b.jumlah_peserta,
            r.id_room, r.nama AS nama_ruangan, r.kategori, r.lantai, r.foto,
            p.status AS status_pembayaran, t.checked_in_at, t.checked_out_at,
            x.id_rating, x.nilai, x.aspek, x.ulasan, x.created_at AS rating_created_at
     FROM booking b
     JOIN room r ON r.id_room = b.id_room
     LEFT JOIN booking_payment p ON p.id_booking = b.id_booking
     LEFT JOIN booking_ticket t ON t.id_booking = b.id_booking
     LEFT JOIN rating x ON x.id_booking = b.id_booking
     WHERE b.id_user = ?
     ORDER BY b.created_at DESC, b.id_booking DESC'
);
$stmt->execute([$idUser]);
$semuaPemesanan = $stmt->fetchAll();
$jumlahPerlu = 0;
$jumlahRiwayat = 0;
foreach ($semuaPemesanan as $booking) {
    if ($booking['status'] === 'Selesai' && $booking['id_rating'] === null) {
        $jumlahPerlu++;
    }
    if ($booking['id_rating'] !== null) {
        $jumlahRiwayat++;
    }
}

$daftar = array_values(array_filter($semuaPemesanan, static function (array $booking) use ($filter): bool {
    if ($filter === 'perlu') {
        return $booking['status'] === 'Selesai' && $booking['id_rating'] === null;
    }
    if ($filter === 'riwayat') {
        return $booking['id_rating'] !== null;
    }
    return true;
}));

$ratingTerkirim = null;
$idTerkirim = pemesanan_integer($_GET['terkirim'] ?? null);
if ($idTerkirim !== false) {
    $stmt = $pdo->prepare(
        'SELECT x.nilai, x.ulasan, x.created_at, r.nama AS nama_ruangan,
                r.id_room, b.kode, AVG(semua.nilai) AS rata_rata, COUNT(semua.id_rating) AS jumlah_rating
         FROM rating x
         JOIN booking b ON b.id_booking = x.id_booking
         JOIN room r ON r.id_room = b.id_room
         LEFT JOIN rating semua ON semua.id_room = r.id_room
         WHERE x.id_booking = ? AND b.id_user = ?
         GROUP BY x.id_rating, x.nilai, x.ulasan, x.created_at, r.nama, r.id_room, b.kode
         LIMIT 1'
    );
    $stmt->execute([(int) $idTerkirim, $idUser]);
    $ratingTerkirim = $stmt->fetch() ?: null;
}

halaman_mulai('Rating & Ulasan', 'page-dashboard page-rating', ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css', '/assets/css/pages/rating.css']);
?>
<div class="app">
    <?= sidebar('rating') ?>
    <div class="app__main">
        <?= topbar('Rating & Ulasan') ?>
        <main class="content">
            <div class="rating-page-head">
                <div>
                    <p class="content__date">PENGALAMAN ANDA</p>
                    <h1 class="content__greeting">Rating &amp; ulasan</h1>
                    <p class="content__lead">Nilai ruangan setelah pemesanan berstatus Selesai. Setiap pemesanan hanya dapat dinilai satu kali.</p>
                </div>
                <a class="btn btn--quiet" href="<?= e(url('pemesanan')) ?>">Lihat pemesanan saya <?= ikon('arrow-up-right', 'icon icon--sm') ?></a>
            </div>

            <?php if ($ratingTerkirim !== null): ?>
                <section class="rating-success-card" aria-labelledby="rating-success-title">
                    <span class="rating-success-card__icon"><?= ikon('circle-check', 'icon') ?></span>
                    <div class="rating-success-card__main">
                        <p class="booking-panel__eyebrow">TERKIRIM</p>
                        <h2 id="rating-success-title">Rating &amp; ulasan berhasil dikirim</h2>
                        <p>Terima kasih telah membantu penyewa lain memilih ruangan.</p>
                        <div class="rating-success-card__facts">
                            <div><span>Kode pemesanan</span><strong><?= e((string) $ratingTerkirim['kode']) ?></strong></div>
                            <div><span>Penilaian Anda</span><strong><?= rating_bintang((int) $ratingTerkirim['nilai']) ?> <?= number_format((int) $ratingTerkirim['nilai'], 1, ',', '.') ?> / 5</strong></div>
                            <div><span>Ruangan</span><strong><?= e((string) $ratingTerkirim['nama_ruangan']) ?></strong></div>
                            <div><span>Rata-rata terbaru</span><strong><?= number_format((float) $ratingTerkirim['rata_rata'], 1, ',', '.') ?> · <?= (int) $ratingTerkirim['jumlah_rating'] ?> ulasan</strong></div>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <div class="rating-list-head">
                <div><h2>Daftar pemesanan Anda</h2><p><?= count($daftar) ?> pemesanan ditampilkan</p></div>
                <nav class="rating-filters" aria-label="Filter rating">
                    <?php foreach ([
                        '' => ['Semua', count($semuaPemesanan)],
                        'perlu' => ['Perlu dinilai', $jumlahPerlu],
                        'riwayat' => ['Riwayat ulasan', $jumlahRiwayat],
                    ] as $nilaiFilter => [$labelFilter, $jumlahFilter]): ?>
                        <a class="rating-filter<?= $filter === $nilaiFilter ? ' is-active' : '' ?>" href="<?= e(url('rating', $nilaiFilter === '' ? [] : ['filter' => $nilaiFilter])) ?>"<?= $filter === $nilaiFilter ? ' aria-current="page"' : '' ?>>
                            <?= e($labelFilter) ?><span><?= (int) $jumlahFilter ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>
            </div>

            <?php if ($daftar === []): ?>
                <section class="rating-empty">
                    <?= ikon('star', 'icon') ?>
                    <h2><?= $filter === 'perlu' ? 'Belum ada pemesanan yang perlu dinilai' : ($filter === 'riwayat' ? 'Belum ada ulasan yang dikirim' : 'Belum ada riwayat pemesanan') ?></h2>
                    <p><?= $filter === 'perlu' ? 'Tombol rating akan aktif setelah pemesanan selesai digunakan.' : 'Pemesanan dan ulasan Anda akan tampil di halaman ini.' ?></p>
                    <?php if ($filter === ''): ?><a class="btn btn--primary" href="<?= e(url('katalog')) ?>">Jelajahi ruangan</a><?php endif; ?>
                </section>
            <?php else: ?>
                <div class="rating-booking-list">
                    <?php foreach ($daftar as $booking): ?>
                        <?php
                        $sudahSelesai = $booking['status'] === 'Selesai';
                        $sudahDinilai = $booking['id_rating'] !== null;
                        $statusTampilan = booking_status_tampilan($booking);
                        $berlangsung = $statusTampilan === 'Berlangsung';
                        $aspek = rating_aspek_validasi(json_decode((string) ($booking['aspek'] ?? ''), true));
                        ?>
                        <article class="rating-booking-card">
                            <img src="<?= e(foto_ruangan((string) ($booking['foto'] ?? ''))) ?>" alt="Ruangan <?= e((string) $booking['nama_ruangan']) ?>" loading="lazy">
                            <div class="rating-booking-card__content">
                                <div class="rating-booking-card__title">
                                    <h3>Ruang <?= e((string) $booking['nama_ruangan']) ?></h3>
                                    <?= pil_status($statusTampilan) ?>
                                    <?php if ($sudahSelesai): ?><span class="rating-state-pill<?= $sudahDinilai ? ' is-rated' : '' ?>"><?= $sudahDinilai ? 'Sudah dinilai' : 'Belum dinilai' ?></span><?php endif; ?>
                                </div>
                                <p class="rating-booking-card__meta">#<?= e((string) $booking['kode']) ?> · <?= e(rentang_jadwal((string) $booking['mulai'], (string) $booking['selesai'])) ?> · Lantai <?= e((string) $booking['lantai']) ?></p>
                                <?php if ($berlangsung): ?><p class="rating-booking-card__hint">Rating tersedia setelah pemesanan berstatus Selesai.</p><?php endif; ?>
                                <?php if ($sudahDinilai): ?>
                                    <div class="rating-booking-card__review">
                                        <?= rating_bintang((int) $booking['nilai']) ?>
                                        <strong><?= number_format((int) $booking['nilai'], 1, ',', '.') ?> / 5</strong>
                                        <?php if ($aspek !== []): ?><p><?= e(implode(' · ', $aspek)) ?></p><?php endif; ?>
                                        <?php if ((string) $booking['ulasan'] !== ''): ?><p class="rating-booking-card__quote">“<?= e((string) $booking['ulasan']) ?>”</p><?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="rating-booking-card__action">
                                <?php if ($sudahSelesai && !$sudahDinilai): ?>
                                    <a class="btn btn--primary" href="<?= e(url('beri-rating', ['id' => (int) $booking['id_booking']])) ?>">
                                        <?= ikon('star', 'icon icon--sm') ?> Beri rating &amp; ulasan
                                    </a>
                                <?php elseif ($sudahDinilai): ?>
                                    <a class="btn btn--quiet" href="<?= e(url('detail-pemesanan', ['id' => (int) $booking['id_booking']])) ?>#booking-review">Lihat ulasan</a>
                                <?php else: ?>
                                    <button class="btn btn--quiet" type="button" disabled aria-disabled="true" title="Tersedia setelah pemesanan Selesai">
                                        <?= ikon('lock', 'icon icon--sm') ?> Belum dapat dinilai
                                    </button>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
