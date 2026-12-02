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
$hargaPerJam = (int) round((float) $ruangan['harga_per_jam']);
$hargaHalfDay = $hargaPerJam * 4;
$hargaFullDay = $hargaPerJam * 8;
$tersedia = strtolower((string) $ruangan['status']) === 'tersedia';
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
        <span aria-current="page"><?= e((string) $ruangan['nama']) ?></span>
    </nav>

    <header class="room-page-header">
        <div>
            <h1><?= e((string) $ruangan['nama']) ?></h1>
        </div>
        <button class="room-share" type="button" data-share-room>
            Bagikan <?= ikon('arrow-up-right', 'icon icon--sm') ?>
        </button>
    </header>

    <div class="room-gallery">
        <figure class="room-detail__photo">
            <img src="<?= e(foto_ruangan((string) ($ruangan['foto'] ?? ''))) ?>"
                 alt="Ruangan <?= e((string) $ruangan['nama']) ?>">
            <span class="catalog-card__status catalog-card__status--<?= e($statusKelas) ?>">
                <?= e(label_status_ruangan((string) $ruangan['status'])) ?>
            </span>
        </figure>
    </div>

    <div class="room-detail">
        <section class="room-detail__main">
            <dl class="room-facts">
                <div>
                    <dt>Kapasitas</dt>
                    <dd><?= (int) $ruangan['kapasitas'] ?> orang</dd>
                </div>
                <?php if (!empty($ruangan['luas'])): ?>
                    <div>
                        <dt>Luas ruangan</dt>
                        <dd><?= (int) $ruangan['luas'] ?> m²</dd>
                    </div>
                <?php endif; ?>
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
        </section>

        <aside class="room-detail__side">
            <section class="room-booking-card" aria-label="Harga dan pemesanan ruangan">
                <p class="room-booking-card__eyebrow">Mulai dari</p>
                <div class="room-booking-card__price" aria-live="polite">
                    <strong data-price-display
                            data-price-hour="<?= e(rupiah($hargaPerJam)) ?>"
                            data-price-half="<?= e(rupiah($hargaHalfDay)) ?>"
                            data-price-full="<?= e(rupiah($hargaFullDay)) ?>">
                        <?= e(rupiah($hargaPerJam)) ?>
                    </strong>
                    <span data-price-unit>/jam</span>
                </div>

                <fieldset class="duration-options" data-duration-options>
                    <legend>Jenis durasi</legend>
                    <label class="duration-option" data-duration="per_jam">
                        <input type="radio" name="durasi-harga" value="per_jam" checked>
                        <span><strong>Per Jam</strong><small>Sesuai jam sewa</small></span>
                    </label>
                    <div class="duration-option duration-option--sessions">
                        <span class="duration-option__title">Per Sesi</span>
                        <div class="duration-option__session-list">
                            <label data-duration="half_day">
                                <input type="radio" name="durasi-harga" value="half_day">
                                <span>Half-Day</span>
                            </label>
                            <label data-duration="full_day">
                                <input type="radio" name="durasi-harga" value="full_day">
                                <span>Full-Day</span>
                            </label>
                        </div>
                    </div>
                </fieldset>

                <p class="room-booking-card__notice">
                    Harga Half-Day dan Full-Day adalah pratinjau. Pemesanan belum tersedia.
                </p>

                <?php if ($tersedia): ?>
                    <a class="btn btn--primary btn--block" href="<?= e(url('dashboard')) ?>">
                        Pesan ruangan <?= ikon('arrow-right', 'icon icon--sm') ?>
                    </a>
                <?php else: ?>
                    <span class="btn btn--primary btn--block is-disabled" aria-disabled="true"
                          data-tooltip="Ruangan belum tersedia untuk dipesan">
                        Pesan ruangan
                    </span>
                <?php endif; ?>
                <a class="room-booking-card__back" href="<?= e(url('katalog')) ?>">Kembali ke katalog</a>
            </section>

            <section class="room-contact">
                <h2>Ada pertanyaan?</h2>
                <p>Tim kami siap membantu rencana Anda.</p>
                <a href="tel:+6281234567890">Hubungi SEWAYA <?= ikon('arrow-right', 'icon icon--sm') ?></a>
            </section>
        </aside>
    </div>
</main>

<?= footer_publik() ?>
<?php halaman_selesai(); ?>
