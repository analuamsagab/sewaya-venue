<?php
declare(strict_types=1);

function daftar_kategori_ruangan(): array
{
    $stmt = db()->query(
        "SELECT DISTINCT kategori FROM room
         WHERE aktif = 1 AND kategori IS NOT NULL AND kategori <> ''
         ORDER BY kategori ASC"
    );

    return array_map(
        static fn (array $baris): string => (string) $baris['kategori'],
        $stmt->fetchAll()
    );
}

function fasilitas_ruangan(array $ruangan): array
{
    $fasilitas = json_decode((string) ($ruangan['fasilitas'] ?? ''), true);

    if (!is_array($fasilitas)) {
        return [];
    }

    return array_values(array_filter(
        $fasilitas,
        static fn (mixed $item): bool => is_string($item) && trim($item) !== ''
    ));
}

function daftar_fasilitas_ruangan(): array
{
    $stmt = db()->query(
        'SELECT fasilitas FROM room
         WHERE aktif = 1 AND spesifikasi_terverifikasi = 1 AND fasilitas IS NOT NULL'
    );
    $hasil = [];

    foreach ($stmt->fetchAll() as $baris) {
        foreach (fasilitas_ruangan($baris) as $nama) {
            $hasil[$nama] = $nama;
        }
    }

    natcasesort($hasil);

    return array_values($hasil);
}

function foto_ruangan(string|null $foto): string
{
    $foto = (string) $foto;
    if (preg_match('#\Auploads/ruangan/[a-f0-9]{32}\.(?:jpg|png|webp)\z#D', $foto) === 1
        && is_file(APP_ROOT . '/' . $foto)) {
        return '/' . $foto;
    }

    $nama = basename($foto);
    $ekstensi = strtolower(pathinfo($nama, PATHINFO_EXTENSION));
    $diizinkan = ['jpg', 'jpeg', 'png', 'webp'];

    if (
        $nama === ''
        || !in_array($ekstensi, $diizinkan, true)
        || !is_file(APP_ROOT . '/assets/img/' . $nama)
    ) {
        $nama = 'room-arunika.jpg';
    }

    return asset('/assets/img/' . $nama);
}

function label_status_ruangan(string $status): string
{
    return match (strtolower(trim($status))) {
        'tersedia' => 'Tersedia',
        'tidak tersedia' => 'Tidak tersedia',
        'maintenance' => 'Maintenance',
        default => ucfirst($status),
    };
}

function kartu_ruangan(array $ruangan): string
{
    $id = (int) ($ruangan['id_room'] ?? 0);
    $nama = (string) ($ruangan['nama'] ?? 'Ruangan');
    $terverifikasi = (bool) ($ruangan['spesifikasi_terverifikasi'] ?? false);
    $fasilitas = $terverifikasi ? array_slice(fasilitas_ruangan($ruangan), 0, 2) : [];
    $meta = [
        (int) ($ruangan['kapasitas'] ?? 0) . ' orang',
        'Setiap hari · 08.00–17.00 WIB',
    ];

    if ($terverifikasi && !empty($ruangan['luas'])) {
        $meta[] = (int) $ruangan['luas'] . ' m²';
    }
    foreach ($fasilitas as $namaFasilitas) {
        $meta[] = $namaFasilitas;
    }

    $status = (string) ($ruangan['status'] ?? '');
    $statusNormal = strtolower(trim($status));
    $statusKelas = match ($statusNormal) {
        'tersedia' => 'available',
        'maintenance' => 'maintenance',
        default => 'unavailable',
    };

    $kelasKartu = 'catalog-card' . ($statusNormal === 'maintenance' ? ' catalog-card--maintenance' : '');
    $html = '<article class="' . e($kelasKartu) . '">';
    $html .= '<a class="catalog-card__media" href="' . e(url('ruangan', ['id' => $id])) . '"'
        . ' aria-label="Lihat detail ' . e($nama) . '">';
    $html .= '<img src="' . e(foto_ruangan((string) ($ruangan['foto'] ?? ''))) . '"'
        . ' alt="Ruangan ' . e($nama) . '" loading="lazy">';
    $html .= '<span class="catalog-card__status catalog-card__status--' . $statusKelas . '">'
        . e(label_status_ruangan($status)) . '</span></a>';
    $html .= '<div class="catalog-card__body">';
    $html .= '<p class="catalog-card__category">' . e((string) ($ruangan['kategori'] ?? '')) . '</p>';
    $html .= '<h2 class="catalog-card__title"><a href="' . e(url('ruangan', ['id' => $id])) . '">'
        . e($nama) . '</a></h2>';
    $html .= '<p class="catalog-card__description">' . e((string) ($ruangan['deskripsi'] ?? '')) . '</p>';
    $html .= '<p class="catalog-card__meta">' . implode(
        '<span aria-hidden="true">&middot;</span>',
        array_map(static fn (string $nilai): string => e($nilai), $meta)
    ) . '</p>';
    $html .= '<div class="catalog-card__bottom"><div><span class="catalog-card__price-label">'
        . 'Mulai dari</span><strong class="catalog-card__price">'
        . e(rupiah($ruangan['harga_per_jam'] ?? 0)) . '</strong>'
        . '<span class="catalog-card__price-unit">/jam</span></div>';
    $html .= '<a class="catalog-card__link" href="' . e(url('ruangan', ['id' => $id])) . '">'
        . 'Lihat detail ' . ikon('arrow-right', 'icon icon--sm') . '</a></div>';
    $html .= '</div></article>';

    return $html;
}

function form_cari_ruangan(array $kategori, array $nilai = [], string $kelas = ''): string
{
    $q = (string) ($nilai['q'] ?? '');
    $kategoriTerpilih = (string) ($nilai['kategori'] ?? '');
    $tanggal = (string) ($nilai['tanggal'] ?? '');
    $modeKatalog = str_contains($kelas, 'room-search--catalog');

    ob_start();
    ?>
    <form class="searchbar room-search<?= $kelas !== '' ? ' ' . e($kelas) : '' ?>"
          action="/" method="get" role="search">
        <input type="hidden" name="page" value="katalog">
        <?php if ($modeKatalog): ?>
            <input type="hidden" name="f" value="1">
        <?php endif; ?>
        <div class="searchbar__field">
            <label class="searchbar__label" for="cari-ruangan">Nama ruangan</label>
            <input class="searchbar__control" id="cari-ruangan" name="q" type="search"
                   value="<?= e($q) ?>" placeholder="Cari nama ruangan">
        </div>
        <div class="searchbar__field">
            <label class="searchbar__label" for="kategori-ruangan"><?= $modeKatalog ? 'Jenis acara' : 'Kategori ruangan' ?></label>
            <div class="searchbar__select">
                <select class="searchbar__control" id="kategori-ruangan" name="kategori">
                    <option value="">Semua kategori</option>
                    <?php foreach ($kategori as $namaKategori): ?>
                        <option value="<?= e($namaKategori) ?>"<?= $kategoriTerpilih === $namaKategori ? ' selected' : '' ?>>
                            <?= e($namaKategori) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= ikon('chevron-down') ?>
            </div>
        </div>
        <div class="searchbar__field">
            <label class="searchbar__label" for="tanggal-ruangan">Tanggal sewa</label>
            <input class="searchbar__control" id="tanggal-ruangan" name="tanggal" type="date"
                   value="<?= e($tanggal) ?>">
        </div>
        <button class="searchbar__button" type="submit">
            <?= ikon($modeKatalog ? 'arrow-right' : 'search', 'icon icon--sm') ?><span>Cari ruangan</span>
        </button>
    </form>
    <?php
    return (string) ob_get_clean();
}

function footer_publik(): string
{
    ob_start();
    ?>
    <footer class="site-footer">
        <div class="site-footer__inner">
            <div>
                <p class="brand"><?= e(nama_aplikasi()) ?></p>
                <p class="site-footer__tagline">Penyewa Venue Terpercaya</p>
                <p class="site-footer__contact">
                    Hubungi Kami : <a href="tel:+6281234567890">081234567890</a>
                </p>
            </div>

            <div class="testimonial">
                <div class="testimonial__author">
                    <span class="testimonial__avatar"><?= ikon('user-round', 'icon icon--sm') ?></span>
                    <span>Mischa Andanu &middot; Tiktok</span>
                </div>
                <p class="testimonial__quote">&ldquo;Pelayanan sangat ramah&rdquo;</p>
                <div class="testimonial__rating">
                    <span>4,5</span>
                    <span class="testimonial__stars" aria-label="4,5 dari 5">
                        &#9733;&#9733;&#9733;&#9733;<span class="testimonial__half">&#9733;</span>
                    </span>
                </div>
            </div>
        </div>

        <p class="site-footer__bottom">&copy; <?= date('Y') ?> <?= e(nama_aplikasi()) ?>. Seluruh hak cipta dilindungi.</p>
    </footer>
    <?php
    return (string) ob_get_clean();
}
