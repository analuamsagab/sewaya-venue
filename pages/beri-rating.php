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
    'SELECT b.id_booking, b.kode, b.status, b.mulai, b.selesai,
            b.jam_keluar_aktual, b.jumlah_peserta, b.keperluan, b.total_biaya,
            b.terlambat, r.id_room, r.nama AS nama_ruangan, r.kapasitas,
            r.kategori, r.lantai, r.foto, p.status AS status_pembayaran,
            x.id_rating
     FROM booking b
     JOIN room r ON r.id_room = b.id_room
     LEFT JOIN booking_payment p ON p.id_booking = b.id_booking
     LEFT JOIN rating x ON x.id_booking = b.id_booking
     WHERE b.id_booking = ? AND b.id_user = ? LIMIT 1'
);
$stmt->execute([(int) $idBooking, $idUser]);
$booking = $stmt->fetch();
if (!$booking) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
if ($booking['status'] !== 'Selesai') {
    flash_set('info', 'Rating tersedia setelah pemesanan berstatus Selesai.');
    redirect('detail-pemesanan', ['id' => (int) $idBooking]);
}
if ($booking['id_rating'] !== null) {
    redirect('detail-pemesanan', ['id' => (int) $idBooking]);
}

$stmt = $pdo->prepare('SELECT AVG(nilai) AS rata_rata, COUNT(*) AS jumlah FROM rating WHERE id_room = ?');
$stmt->execute([(int) $booking['id_room']]);
$statRating = $stmt->fetch() ?: ['rata_rata' => null, 'jumlah' => 0];
$aspekTersedia = rating_aspek_tersedia();

halaman_mulai('Beri rating ' . (string) $booking['nama_ruangan'], 'page-dashboard page-rating-form', ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css', '/assets/css/pages/rating.css']);
?>
<div class="app">
    <?= sidebar('rating') ?>
    <div class="app__main">
        <?= topbar('Beri rating & ulasan') ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('rating')) ?>">Rating &amp; ulasan</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">#<?= e((string) $booking['kode']) ?></span>
            </nav>
            <div class="rating-form-page-head">
                <div>
                    <p class="content__date">PEMESANAN SELESAI</p>
                    <h1 class="content__greeting">Beri ulasan ruangan</h1>
                    <p class="content__lead">Pemesanan #<?= e((string) $booking['kode']) ?> · Ruang <?= e((string) $booking['nama_ruangan']) ?></p>
                </div>
                <?= pil_status('Selesai') ?>
            </div>

            <div class="rating-form-layout">
                <section class="booking-panel rating-form-panel" aria-labelledby="rating-form-title">
                    <div class="rating-form-panel__heading">
                        <div><p class="booking-panel__eyebrow">PENGALAMAN ANDA</p><h2 id="rating-form-title">Bagaimana pengalaman Anda?</h2></div>
                        <span class="rating-state-pill">Belum dinilai</span>
                    </div>
                    <p class="rating-form-panel__lead">Bagikan rating dan komentar untuk membantu penyewa lain memilih ruangan.</p>

                    <form class="rating-form" data-rating-form action="/api/rating.php" method="post">
                        <input type="hidden" name="id_booking" value="<?= (int) $booking['id_booking'] ?>">
                        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">

                        <fieldset class="rating-fieldset">
                            <legend>Rating bintang (1 sampai 5)</legend>
                            <div class="rating-star-picker" role="radiogroup" aria-label="Pilih rating bintang">
                                <?php for ($bintang = 5; $bintang >= 1; $bintang--): ?>
                                    <input id="rating-value-<?= $bintang ?>" type="radio" name="nilai" value="<?= $bintang ?>" required>
                                    <label for="rating-value-<?= $bintang ?>" aria-label="<?= $bintang ?> dari 5 bintang">★</label>
                                <?php endfor; ?>
                            </div>
                            <p class="rating-form__score" data-rating-label>Pilih bintang untuk menilai</p>
                            <small class="rating-field-error" data-rating-error="nilai" hidden></small>
                        </fieldset>

                        <fieldset class="rating-fieldset rating-aspects">
                            <legend>Hal yang paling berkesan <span>(opsional)</span></legend>
                            <div class="rating-aspect-options">
                                <?php foreach ($aspekTersedia as $urutan => $aspek): ?>
                                    <label class="rating-aspect-option" for="rating-aspect-<?= $urutan ?>">
                                        <input id="rating-aspect-<?= $urutan ?>" type="checkbox" name="aspek[]" value="<?= e($aspek) ?>">
                                        <span><?= e($aspek) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>

                        <label class="rating-comment-field" for="rating-comment">
                            <span>Ulasan atau komentar <small><span data-rating-count>0</span>/500</small></span>
                            <textarea id="rating-comment" name="ulasan" rows="5" maxlength="500" placeholder="Ceritakan pengalaman Anda selama menggunakan ruangan ini…"></textarea>
                            <small>Ulasan Anda membantu penyewa lain saat memilih ruangan.</small>
                            <small class="rating-field-error" data-rating-error="ulasan" hidden></small>
                        </label>

                        <div class="rating-form-notice">
                            <?= ikon('info', 'icon icon--sm') ?>
                            <p>Satu pemesanan hanya dapat diberi <strong>1 penilaian</strong>. Setelah dikirim, rating dan ulasan tidak dapat diubah.</p>
                        </div>
                        <div class="alert" data-rating-alert role="status" hidden></div>
                        <div class="rating-form-actions">
                            <button class="btn btn--primary" type="submit"><?= ikon('star', 'icon icon--sm') ?> Kirim rating &amp; ulasan</button>
                            <a class="btn btn--quiet" href="<?= e(url('detail-pemesanan', ['id' => (int) $booking['id_booking']])) ?>">Batal</a>
                        </div>
                    </form>
                </section>

                <aside class="booking-panel rating-booking-summary" aria-labelledby="rating-summary-title">
                    <div class="rating-booking-summary__head">
                        <div><p class="booking-panel__eyebrow">INFORMASI RUANGAN</p><h2 id="rating-summary-title">Yang Anda nilai</h2></div>
                    </div>
                    <div class="rating-room-summary">
                        <img src="<?= e(foto_ruangan((string) ($booking['foto'] ?? ''))) ?>" alt="Ruangan <?= e((string) $booking['nama_ruangan']) ?>">
                        <div><span>Ruang</span><strong><?= e((string) $booking['nama_ruangan']) ?></strong><small><?= e((string) $booking['kategori']) ?> · Lantai <?= e((string) $booking['lantai']) ?></small></div>
                        <div class="rating-room-summary__avg"><strong><?= $statRating['rata_rata'] === null ? '—' : number_format((float) $statRating['rata_rata'], 1, ',', '.') ?></strong><small><?= (int) $statRating['jumlah'] ?> ulasan</small></div>
                    </div>
                    <dl class="rating-summary-facts">
                        <div><dt>Kapasitas &amp; peserta</dt><dd><?= (int) $booking['kapasitas'] ?> orang · <?= (int) $booking['jumlah_peserta'] ?> peserta</dd></div>
                        <div><dt>Tanggal penggunaan</dt><dd><?= e(rentang_tanggal((string) $booking['mulai'], (string) $booking['selesai'])) ?></dd></div>
                        <div><dt>Waktu penggunaan</dt><dd><?= e(jam_rentang((string) $booking['mulai'], (string) $booking['selesai'])) ?></dd></div>
                        <div><dt>Keperluan</dt><dd><?= e((string) ($booking['keperluan'] ?: '—')) ?></dd></div>
                        <div><dt>Total biaya</dt><dd><?= e(rupiah((string) $booking['total_biaya'])) ?> · <?= e((string) ($booking['status_pembayaran'] ?? 'Tidak ada tagihan')) ?></dd></div>
                    </dl>
                    <a class="rating-summary-link" href="<?= e(url('ruangan', ['id' => (int) $booking['id_room']])) ?>">Lihat halaman ruangan <?= ikon('arrow-up-right', 'icon icon--sm') ?></a>
                </aside>
            </div>
        </main>
    </div>
</div>
<script src="<?= e(asset('/assets/js/rating-form.js')) ?>"></script>
<?php halaman_selesai(); ?>
