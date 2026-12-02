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

halaman_mulai('Detail ' . (string) $ruangan['nama'], 'page-room-detail', ['/assets/css/pages/ruangan.css']);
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

    <div class="room-detail">
        <section class="room-detail__main">
            <div class="room-detail__photo">
                <img src="<?= e(foto_ruangan((string) ($ruangan['foto'] ?? ''))) ?>"
                     alt="Ruangan <?= e((string) $ruangan['nama']) ?>">
                <span class="catalog-card__status catalog-card__status--<?= e($statusKelas) ?>">
                    <?= e(label_status_ruangan((string) $ruangan['status'])) ?>
                </span>
            </div>

            <div class="room-detail__heading">
                <p class="room-detail__category"><?= e((string) $ruangan['kategori']) ?></p>
                <h1><?= e((string) $ruangan['nama']) ?></h1>
                <p class="room-detail__description"><?= e((string) $ruangan['deskripsi']) ?></p>
            </div>

            <dl class="room-facts">
                <div>
                    <dt><?= ikon('users', 'icon icon--sm') ?> Kapasitas</dt>
                    <dd><?= (int) $ruangan['kapasitas'] ?> orang</dd>
                </div>
                <?php if (!empty($ruangan['luas'])): ?>
                    <div>
                        <dt><?= ikon('ruler', 'icon icon--sm') ?> Luas</dt>
                        <dd><?= (int) $ruangan['luas'] ?> m²</dd>
                    </div>
                <?php endif; ?>
                <div>
                    <dt><?= ikon('door-open', 'icon icon--sm') ?> Lantai</dt>
                    <dd><?= e((string) $ruangan['lantai']) ?></dd>
                </div>
            </dl>

            <section class="room-detail__section">
                <h2>Fasilitas ruangan</h2>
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

            <section class="room-detail__section room-detail__duration">
                <h2>Pilih durasi untuk melihat harga</h2>
                <p>Harga di bawah merupakan pratinjau berdasarkan tarif dasar ruangan.</p>
                <fieldset class="duration-options" data-duration-options>
                    <legend class="sr-only">Pilihan durasi sewa</legend>
                    <label class="duration-option">
                        <input type="radio" name="durasi-harga" value="per_jam" checked
                               data-duration="per_jam">
                        <span><strong>Per Jam</strong><small>Fleksibel, mulai 1 jam</small></span>
                    </label>
                    <label class="duration-option">
                        <input type="radio" name="durasi-harga" value="half_day"
                               data-duration="half_day">
                        <span><strong>Half Day</strong><small>4 jam · dihitung per sesi</small></span>
                    </label>
                    <label class="duration-option">
                        <input type="radio" name="durasi-harga" value="full_day"
                               data-duration="full_day">
                        <span><strong>Full Day</strong><small>8 jam · dihitung per sesi</small></span>
                    </label>
                </fieldset>
            </section>
        </section>

        <aside class="room-booking-card" aria-label="Ringkasan harga dan pemesanan">
            <p class="room-booking-card__eyebrow">Ringkasan ruangan</p>
            <h2><?= e((string) $ruangan['nama']) ?></h2>
            <p class="room-booking-card__status">
                <span class="catalog-card__status catalog-card__status--<?= e($statusKelas) ?>">
                    <?= e(label_status_ruangan((string) $ruangan['status'])) ?>
                </span>
            </p>

            <div class="room-booking-card__price" aria-live="polite">
                <span>Harga terpilih</span>
                <strong data-price-display
                        data-price-hour="<?= e(rupiah($hargaPerJam)) ?>"
                        data-price-half="<?= e(rupiah($hargaHalfDay)) ?>"
                        data-price-full="<?= e(rupiah($hargaFullDay)) ?>">
                    <?= e(rupiah($hargaPerJam)) ?>
                </strong>
                <span data-price-unit>/jam</span>
            </div>

            <p class="room-booking-card__notice">
                Pilihan durasi ini hanya pratinjau harga. Pemesanan ruangan belum tersedia.
            </p>

            <?php if ($tersedia): ?>
                <a class="btn btn--primary btn--block" href="<?= e(url('dashboard')) ?>">
                    Pesan ruangan <?= ikon('arrow-up-right', 'icon icon--sm') ?>
                </a>
            <?php else: ?>
                <span class="btn btn--primary btn--block is-disabled" aria-disabled="true"
                      data-tooltip="Ruangan belum tersedia untuk dipesan">
                    Pesan ruangan
                </span>
            <?php endif; ?>
            <a class="room-booking-card__back" href="<?= e(url('katalog')) ?>">Kembali ke katalog</a>
        </aside>
    </div>
</main>

<?= footer_publik() ?>
<?php halaman_selesai(); ?>
