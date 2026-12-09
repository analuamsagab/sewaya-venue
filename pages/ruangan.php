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
            harga_per_jam, foto, status, luas, fasilitas
     FROM room WHERE id_room = ? LIMIT 1'
);
$stmt->execute([$id]);
$ruangan = $stmt->fetch();

if (!$ruangan) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

$fasilitas = fasilitas_ruangan($ruangan);
$tersedia = strtolower((string) $ruangan['status']) === 'tersedia';
$kapasitas = max(1, (int) $ruangan['kapasitas']);
$kursiSisi = min(2, $kapasitas);
$kursiSisiAtas = (int) ceil(max(0, $kapasitas - $kursiSisi) / 2);
$kursiSisiBawah = max(0, $kapasitas - $kursiSisi - $kursiSisiAtas);
$fotoRuangan = foto_ruangan((string) ($ruangan['foto'] ?? ''));
$statusKelas = match (strtolower((string) $ruangan['status'])) {
    'tersedia' => 'available',
    'maintenance' => 'maintenance',
    default => 'unavailable',
};

halaman_mulai('Detail ' . (string) $ruangan['nama'], 'page-room-detail', [
    '/assets/css/pages/ruangan.css',
    '/assets/css/pages/ruangan-export.css',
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
        </div>
        <button class="room-share" type="button" data-share-room>
            Bagikan <?= ikon('arrow-up-right', 'icon icon--sm') ?>
        </button>
    </header>

    <div class="room-gallery">
        <figure class="room-detail__photo room-detail__photo--main">
            <img src="<?= e($fotoRuangan) ?>"
                 alt="Ruangan <?= e((string) $ruangan['nama']) ?>">
            <span class="catalog-card__status catalog-card__status--<?= e($statusKelas) ?>">
                <?= e($tersedia ? 'Tersedia untuk disewa' : label_status_ruangan((string) $ruangan['status'])) ?>
            </span>
            <a class="room-detail__photo-link" href="<?= e($fotoRuangan) ?>" target="_blank"
               rel="noopener noreferrer">
                Lihat foto penuh <?= ikon('arrow-up-right', 'icon icon--sm') ?>
            </a>
        </figure>
        <figure class="room-detail__photo room-detail__photo--secondary">
            <img src="<?= e($fotoRuangan) ?>"
                 alt="Foto ruangan <?= e((string) $ruangan['nama']) ?>">
        </figure>
    </div>

    <div class="room-detail">
        <section class="room-detail__main">
            <dl class="room-facts">
                <div>
                    <dt>Kapasitas</dt>
                    <dd>Hingga <?= $kapasitas ?> orang</dd>
                </div>
                <?php if (!empty($ruangan['luas'])): ?>
                    <div>
                        <dt>Luas ruangan</dt>
                        <dd><?= (int) $ruangan['luas'] ?> m²</dd>
                    </div>
                <?php endif; ?>
                <div>
                    <dt>Kategori</dt>
                    <dd><?= e((string) $ruangan['kategori']) ?></dd>
                </div>
            </dl>

            <section class="room-detail__section">
                <h2>Tentang ruangan</h2>
                <p class="room-detail__description"><?= e((string) $ruangan['deskripsi']) ?></p>
            </section>

            <section class="room-detail__section">
                <h2>Fasilitas yang tersedia</h2>
                <?php if ($fasilitas === []): ?>
                    <p class="room-detail__muted">Informasi fasilitas belum tersedia.</p>
                <?php else: ?>
                    <ul class="facility-list">
                        <?php foreach ($fasilitas as $namaFasilitas): ?>
                            <li><?= ikon('check', 'icon icon--sm') ?> <?= e($namaFasilitas) ?></li>
                    <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <section class="room-detail__section room-layout-section">
                <div class="room-layout-section__heading">
                    <div>
                        <h2>Tata letak ruangan</h2>
                        <p>Ilustrasi konfigurasi meja untuk membantu membayangkan ruang.</p>
                    </div>
                    <span><?= e((string) $ruangan['kategori']) ?></span>
                </div>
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
            <?= panel_pemesanan_ruangan($ruangan, $tersedia) ?>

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
