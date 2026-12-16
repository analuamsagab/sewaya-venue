<?php
declare(strict_types=1);

$idMasuk = $_GET['id'] ?? null;
$id = is_scalar($idMasuk)
    ? filter_var($idMasuk, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
if ($id === false) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

$stmt = db()->prepare(
    'SELECT id_room, nama, deskripsi, kapasitas, kategori, lantai,
            harga_per_jam, harga_per_sesi, harga_per_hari,
            vendor_luar_diizinkan, corkage_fee, ketentuan_vendor,
            foto, status, luas, fasilitas, tata_letak, spesifikasi_terverifikasi
     FROM room WHERE id_room = ? AND aktif = 1 LIMIT 1'
);
$stmt->execute([$id]);
$ruangan = $stmt->fetch();

if (!$ruangan) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

$stmt = db()->prepare(
    'SELECT COUNT(*) AS jumlah, AVG(nilai) AS rata_rata,
            SUM(nilai = 5) AS bintang_5, SUM(nilai = 4) AS bintang_4,
            SUM(nilai = 3) AS bintang_3, SUM(nilai = 2) AS bintang_2,
            SUM(nilai = 1) AS bintang_1
     FROM rating WHERE id_room = ?'
);
$stmt->execute([(int) $id]);
$ringkasanRating = $stmt->fetch() ?: [];
$jumlahRating = (int) ($ringkasanRating['jumlah'] ?? 0);
$rataRating = $ringkasanRating['rata_rata'] === null
    ? null
    : number_format((float) $ringkasanRating['rata_rata'], 1, ',', '.');
$stmt = db()->prepare(
    'SELECT x.nilai, x.aspek, x.ulasan, x.created_at,
            u.nama_lengkap, b.kode
     FROM rating x
     JOIN users u ON u.id_user = x.id_user
     JOIN booking b ON b.id_booking = x.id_booking
     WHERE x.id_room = ?
     ORDER BY x.created_at DESC, x.id_rating DESC
     LIMIT 5'
);
$stmt->execute([(int) $id]);
$ulasanTerbaru = $stmt->fetchAll();

$spesifikasiTerverifikasi = (bool) $ruangan['spesifikasi_terverifikasi'];
$fasilitas = $spesifikasiTerverifikasi ? fasilitas_ruangan($ruangan) : [];
$tataLetak = admin_ruangan_layout_decode($ruangan['tata_letak'] ?? null);
$opsiTataLetak = admin_ruangan_layout_opsi();
$maintenance = superadmin_maintenance_aktif();
$tersedia = strtolower((string) $ruangan['status']) === 'tersedia' && !$maintenance;
$stmt = db()->prepare('SELECT foto FROM room_photo WHERE id_room = ? ORDER BY urutan ASC, id_room_photo ASC LIMIT 5');
$stmt->execute([(int) $ruangan['id_room']]);
$galeriFoto = [foto_ruangan((string) ($ruangan['foto'] ?? ''))];
foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $fotoTambahan) {
    $galeriFoto[] = foto_ruangan(is_string($fotoTambahan) ? $fotoTambahan : null);
}
$drafPemesanan = $_SESSION['draf_pemesanan'] ?? [];
if (!is_array($drafPemesanan) || (int) ($drafPemesanan['id_room'] ?? 0) !== (int) $ruangan['id_room']) {
    $drafPemesanan = [];
}
if ($drafPemesanan === []) {
    $drafPemesanan = pemesanan_jadwal_default(db(), (int) $ruangan['id_room']);
}
$drafPemesanan = pemesanan_varian_bersihkan_draf($drafPemesanan);
$kapasitas = max(1, (int) $ruangan['kapasitas']);
$kursiSisi = min(2, $kapasitas);
$kursiSisiAtas = (int) ceil(max(0, $kapasitas - $kursiSisi) / 2);
$kursiSisiBawah = max(0, $kapasitas - $kursiSisi - $kursiSisiAtas);
$statusKelas = match (strtolower((string) $ruangan['status'])) {
    'tersedia' => 'available',
    'maintenance' => 'maintenance',
    default => 'unavailable',
};

halaman_mulai('Detail ' . (string) $ruangan['nama'], 'page-room-detail', [
    '/assets/css/pages/ruangan.css',
    '/assets/css/pages/pemesanan.css',
    '/assets/css/pages/ruangan-export.css',
    '/assets/css/pages/ruangan-gallery.css',
    '/assets/css/pages/rating.css',
]);
echo nav_public('katalog');
?>

<main class="room-detail-wrap">
    <nav class="catalog-breadcrumb" aria-label="Breadcrumb">
        <a href="<?= e(url('beranda')) ?>">Beranda</a>
        <?= ikon('chevron-right', 'icon icon--sm') ?>
        <a href="<?= e(url('katalog')) ?>">Katalog ruangan</a>
        <?= ikon('chevron-right', 'icon icon--sm') ?>
        <span aria-current="page">Ruang <?= e((string) $ruangan['nama']) ?></span>
    </nav>

    <header class="room-page-header">
        <div>
            <h1>Ruang <?= e((string) $ruangan['nama']) ?></h1>
            <p class="room-page-header__meta">
                <?= e((string) $ruangan['kategori']) ?>
                <span aria-hidden="true">&middot;</span>
                Lantai <?= e((string) $ruangan['lantai']) ?>
            </p>
            <a class="room-rating-link" href="#room-reviews">
                <?= rating_bintang($jumlahRating > 0 ? (int) round((float) $ringkasanRating['rata_rata']) : 0) ?>
                <strong><?= $rataRating ?? '—' ?></strong>
                <span><?= $jumlahRating ?> ulasan</span>
            </a>
        </div>
        <button class="room-share" type="button" data-share-room>
            Bagikan <?= ikon('arrow-up-right', 'icon icon--sm') ?>
        </button>
    </header>

    <div class="room-gallery<?= count($galeriFoto) === 1 ? ' room-gallery--single' : (count($galeriFoto) > 2 ? ' room-gallery--many' : '') ?>">
        <?php foreach ($galeriFoto as $indexFoto => $fotoGaleri): ?>
            <figure class="room-detail__photo <?= $indexFoto === 0 ? 'room-detail__photo--main' : 'room-detail__photo--secondary' ?>">
                <img src="<?= e($fotoGaleri) ?>"
                     alt="Foto <?= $indexFoto === 0 ? 'utama' : 'tambahan' ?> ruangan <?= e((string) $ruangan['nama']) ?>"<?= $indexFoto > 1 ? ' loading="lazy"' : '' ?>>
                <?php if ($indexFoto === 0): ?>
                    <span class="catalog-card__status catalog-card__status--<?= e($statusKelas) ?>">
                        <?= e($maintenance ? 'Pemesanan sedang ditutup' : ($tersedia ? 'Tersedia untuk disewa' : label_status_ruangan((string) $ruangan['status']))) ?>
                    </span>
                    <a class="room-detail__photo-link" href="<?= e($fotoGaleri) ?>" target="_blank"
                       rel="noopener noreferrer">
                        Lihat foto penuh <?= ikon('arrow-up-right', 'icon icon--sm') ?>
                    </a>
                <?php endif; ?>
            </figure>
        <?php endforeach; ?>
    </div>

    <div class="room-detail">
        <section class="room-detail__main">
            <dl class="room-facts">
                <div>
                    <dt>Kapasitas</dt>
                    <dd>Hingga <?= $kapasitas ?> orang</dd>
                </div>
                <?php if ($spesifikasiTerverifikasi && !empty($ruangan['luas'])): ?>
                    <div>
                        <dt>Luas ruangan</dt>
                        <dd><?= (int) $ruangan['luas'] ?> m²</dd>
                    </div>
                <?php endif; ?>
                <div>
                    <dt>Kategori</dt>
                    <dd><?= e((string) $ruangan['kategori']) ?></dd>
                </div>
                <div>
                    <dt>Jam operasional</dt>
                    <dd>Setiap hari, 08.00–17.00 WIB</dd>
                </div>
            </dl>

            <section class="room-detail__section">
                <h2>Tentang ruangan</h2>
                <p class="room-detail__description"><?= e((string) $ruangan['deskripsi']) ?></p>
            </section>

            <section class="room-detail__section">
                <h2>Fasilitas yang tersedia</h2>
                <?php if (!$spesifikasiTerverifikasi): ?>
                    <p class="room-detail__muted">Informasi fasilitas sedang diverifikasi.</p>
                <?php elseif ($fasilitas === []): ?>
                    <p class="room-detail__muted">Informasi fasilitas belum tersedia.</p>
                <?php else: ?>
                    <ul class="facility-list">
                        <?php foreach ($fasilitas as $namaFasilitas): ?>
                            <li><?= ikon('check', 'icon icon--sm') ?> <?= e($namaFasilitas) ?></li>
                    <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <section class="room-detail__section room-reviews" id="room-reviews" aria-labelledby="room-reviews-title">
                <h2 id="room-reviews-title">Ulasan pengguna terbaru</h2>
                <div class="room-reviews__grid">
                    <aside class="room-rating-summary" aria-label="Ringkasan rating ruangan">
                        <h3>Rata-rata rating</h3>
                        <div class="room-rating-summary__score">
                            <strong><?= $rataRating ?? '—' ?></strong>
                            <div>
                                <?= rating_bintang($jumlahRating > 0 ? (int) round((float) $ringkasanRating['rata_rata']) : 0) ?>
                                <small><?= $jumlahRating > 0 ? 'Dari ' . $jumlahRating . ' penilaian pengguna' : 'Belum ada penilaian' ?></small>
                            </div>
                        </div>
                        <ul class="room-rating-bars">
                            <?php for ($bintang = 5; $bintang >= 1; $bintang--): ?>
                                <?php
                                $jumlahBintang = (int) ($ringkasanRating['bintang_' . $bintang] ?? 0);
                                $persenBintang = $jumlahRating > 0 ? round(($jumlahBintang / $jumlahRating) * 100, 1) : 0;
                                ?>
                                <li>
                                    <span><?= $bintang ?>★</span>
                                    <span class="room-rating-bar"><span style="--rating-share: <?= $persenBintang ?>%"></span></span>
                                    <small><?= $jumlahBintang ?></small>
                                </li>
                            <?php endfor; ?>
                        </ul>
                    </aside>
                    <div class="room-review-list">
                        <?php if ($ulasanTerbaru === []): ?>
                            <p class="room-review-empty">Belum ada ulasan untuk ruangan ini. Ulasan akan tampil setelah pemesanan selesai dinilai.</p>
                        <?php else: ?>
                            <?php foreach ($ulasanTerbaru as $ulasan): ?>
                                <?php $aspekUlasan = rating_aspek_validasi(json_decode((string) ($ulasan['aspek'] ?? ''), true)); ?>
                                <article class="room-review-card">
                                    <div class="room-review-card__head">
                                        <div class="room-review-card__author">
                                            <strong><?= e(nama_singkat((string) $ulasan['nama_lengkap'])) ?></strong>
                                            <small>Pemesanan #<?= e((string) $ulasan['kode']) ?></small>
                                        </div>
                                        <time class="room-review-card__date" datetime="<?= e(date(DATE_ATOM, strtotime((string) $ulasan['created_at']))) ?>"><?= e(tanggal_singkat((string) $ulasan['created_at'])) ?></time>
                                    </div>
                                    <div class="room-review-card__rating">
                                        <?= rating_bintang((int) $ulasan['nilai']) ?>
                                        <strong><?= number_format((int) $ulasan['nilai'], 1, ',', '.') ?></strong>
                                    </div>
                                    <?php if ((string) $ulasan['ulasan'] !== ''): ?><p><?= nl2br(e((string) $ulasan['ulasan'])) ?></p><?php endif; ?>
                                    <?php if ($aspekUlasan !== []): ?><div class="room-review-card__aspects"><?php foreach ($aspekUlasan as $aspek): ?><span><?= e($aspek) ?></span><?php endforeach; ?></div><?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <section class="room-detail__section room-layout-section">
                <div class="room-layout-section__heading">
                    <div>
                        <h2>Tata letak ruangan</h2>
                        <p>Ilustrasi konfigurasi meja untuk membantu membayangkan ruang.</p>
                    </div>
                    <span><?= e((string) $ruangan['kategori']) ?></span>
                </div>
                <?php if ($tataLetak !== []): ?>
                    <ul class="room-layout-options" aria-label="Pilihan tata letak dan kapasitasnya">
                        <?php foreach ($tataLetak as $kunciLayout => $kapasitasLayout): ?>
                            <li><?= e($opsiTataLetak[$kunciLayout]) ?> <span><?= (int) $kapasitasLayout ?> orang</span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="room-detail__muted">Informasi tata letak belum tersedia.</p>
                <?php endif; ?>
                <div class="room-layout" role="img"
                     aria-label="Ilustrasi tata letak meja rapat untuk kapasitas <?= $kapasitas ?> orang">
                    <div class="room-layout__window"><span>Jendela</span></div>
                    <div class="room-layout__plan">
                        <span class="room-layout__screen">Layar</span>
                        <div class="room-layout__seats room-layout__seats--top" aria-hidden="true">
                            <?php for ($kursi = 0; $kursi < $kursiSisiAtas; $kursi++): ?>
                                <span></span>
                            <?php endfor; ?>
                        </div>
                        <div class="room-layout__middle">
                            <?php if ($kursiSisi > 0): ?><span class="room-layout__seat-side" aria-hidden="true"></span><?php endif; ?>
                            <div class="room-layout__table">Meja pertemuan</div>
                            <?php if ($kursiSisi > 1): ?><span class="room-layout__seat-side" aria-hidden="true"></span><?php endif; ?>
                        </div>
                        <div class="room-layout__seats room-layout__seats--bottom" aria-hidden="true">
                            <?php for ($kursi = 0; $kursi < $kursiSisiBawah; $kursi++): ?>
                                <span></span>
                            <?php endfor; ?>
                        </div>
                    </div>
                    <div class="room-layout__door"><span>Pintu</span></div>
                </div>
                <p class="room-layout__note">
                    Ilustrasi umum; denah dan tata letak final mengikuti informasi dari pengelola.
                </p>
            </section>

            <aside class="room-detail__reminder">
                <strong>Sebelum Anda memesan</strong>
                <p>Harga dan ketersediaan pada halaman ini merupakan pratinjau, bukan konfirmasi pemesanan.</p>
            </aside>
        </section>

        <aside class="room-detail__side">
            <?= panel_pemesanan_ruangan($ruangan, $tersedia, $drafPemesanan) ?>

            <section class="room-contact">
                <h2>Ada pertanyaan?</h2>
                <p>Tim kami siap membantu rencana Anda.</p>
                <a href="tel:+6281234567890">Hubungi <?= e(nama_aplikasi()) ?> <?= ikon('arrow-right', 'icon icon--sm') ?></a>
            </section>
        </aside>
    </div>
</main>

<?= footer_publik() ?>
<?php halaman_selesai(); ?>
