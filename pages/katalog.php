<?php
declare(strict_types=1);

$pdo = db();
$kategori = daftar_kategori_ruangan();
$daftarFasilitas = daftar_fasilitas_ruangan();

$teksMasuk = static function (string $nama, string $bawaan = ''): string {
    $nilai = $_GET[$nama] ?? $bawaan;

    return is_scalar($nilai) ? trim((string) $nilai) : $bawaan;
};

$q = $teksMasuk('q');
$q = mb_substr($q, 0, 100);

$kategoriAktif = $teksMasuk('kategori');
if (!in_array($kategoriAktif, $kategori, true)) {
    $kategoriAktif = '';
}

$tanggal = $teksMasuk('tanggal');
$tanggalObj = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal);
if ($tanggalObj === false || $tanggalObj->format('Y-m-d') !== $tanggal) {
    $tanggal = '';
}

$angkaFilter = static function (mixed $nilai): ?int {
    if (!is_scalar($nilai)) {
        return null;
    }

    $nilai = (string) $nilai;
    if ($nilai === '' || !preg_match('/\A\d{1,9}\z/', $nilai)) {
        return null;
    }

    return (int) $nilai;
};

$hargaMin = $angkaFilter($_GET['harga_min'] ?? null);
$hargaMax = $angkaFilter($_GET['harga_max'] ?? null);
$kapasitasMasuk = $_GET['kapasitas'] ?? [];
$kapasitasMasuk = is_array($kapasitasMasuk) ? $kapasitasMasuk : [];
$kapasitasAktif = array_values(array_unique(array_filter(
    $kapasitasMasuk,
    static fn (mixed $nilai): bool => is_string($nilai)
        && in_array($nilai, ['kecil', 'sedang', 'besar'], true)
)));

$fasilitasMasuk = $_GET['fasilitas'] ?? [];
$fasilitasMasuk = is_array($fasilitasMasuk) ? $fasilitasMasuk : [];
$fasilitasAktif = array_values(array_unique(array_filter(
    $fasilitasMasuk,
    static fn (mixed $nilai): bool => is_string($nilai)
        && in_array($nilai, $daftarFasilitas, true)
)));

$statusAktif = strtolower($teksMasuk('status'));
if (!in_array($statusAktif, ['tersedia', 'tidak tersedia', 'maintenance'], true)) {
    $statusAktif = '';
}

$urut = $teksMasuk('urut', 'nama');
$urutanDiizinkan = [
    'nama' => 'r.nama ASC, r.id_room ASC',
    'harga-asc' => 'r.harga_per_jam ASC, r.nama ASC',
    'harga-desc' => 'r.harga_per_jam DESC, r.nama ASC',
    'kapasitas' => 'r.kapasitas DESC, r.nama ASC',
];
if (!isset($urutanDiizinkan[$urut])) {
    $urut = 'nama';
}

$filterPanel = $teksMasuk('f') === '1';
$kondisi = [];
$parameter = [];

if ($q !== '') {
    $kataKunci = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q);
    $pola = '%' . $kataKunci . '%';
    $kondisi[] = "(r.nama LIKE ? ESCAPE '!' OR r.deskripsi LIKE ? ESCAPE '!')";
    $parameter[] = $pola;
    $parameter[] = $pola;
}

if ($kategoriAktif !== '') {
    $kondisi[] = 'r.kategori = ?';
    $parameter[] = $kategoriAktif;
}

if ($tanggal !== '') {
    $kondisi[] = "NOT EXISTS (
        SELECT 1 FROM booking b
        WHERE b.id_room = r.id_room
          AND b.status = 'Disetujui'
          AND b.mulai < DATE_ADD(?, INTERVAL 1 DAY)
          AND b.selesai > ?
    )";
    $parameter[] = $tanggal;
    $parameter[] = $tanggal;
}

if ($hargaMin !== null) {
    $kondisi[] = 'r.harga_per_jam >= ?';
    $parameter[] = $hargaMin;
}
if ($hargaMax !== null) {
    $kondisi[] = 'r.harga_per_jam <= ?';
    $parameter[] = $hargaMax;
}

if ($kapasitasAktif !== []) {
    $rentangKapasitas = [];
    foreach ($kapasitasAktif as $rentang) {
        if ($rentang === 'kecil') {
            $rentangKapasitas[] = 'r.kapasitas <= 10';
        } elseif ($rentang === 'sedang') {
            $rentangKapasitas[] = 'r.kapasitas BETWEEN 11 AND 30';
        } else {
            $rentangKapasitas[] = 'r.kapasitas > 30';
        }
    }
    $kondisi[] = '(' . implode(' OR ', $rentangKapasitas) . ')';
}

foreach ($fasilitasAktif as $namaFasilitas) {
    $kondisi[] = 'JSON_CONTAINS(r.fasilitas, JSON_QUOTE(?))';
    $parameter[] = $namaFasilitas;
}

if ($statusAktif !== '') {
    $kondisi[] = 'LOWER(r.status) = ?';
    $parameter[] = $statusAktif;
}

$where = $kondisi === [] ? '' : ' WHERE ' . implode(' AND ', $kondisi);
$stmt = $pdo->prepare('SELECT COUNT(*) FROM room r' . $where);
$stmt->execute($parameter);
$jumlahCocok = (int) $stmt->fetchColumn();
$jumlahSemua = (int) $pdo->query('SELECT COUNT(*) FROM room')->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT r.id_room, r.nama, r.deskripsi, r.kapasitas, r.kategori, r.lantai,
            r.harga_per_jam, r.foto, r.status, r.luas, r.fasilitas
     FROM room r' . $where . ' ORDER BY ' . $urutanDiizinkan[$urut]
);
$stmt->execute($parameter);
$ruangan = $stmt->fetchAll();

$parameterAktif = [];
if ($q !== '') {
    $parameterAktif['q'] = $q;
}
if ($kategoriAktif !== '') {
    $parameterAktif['kategori'] = $kategoriAktif;
}
if ($tanggal !== '') {
    $parameterAktif['tanggal'] = $tanggal;
}
if ($hargaMin !== null) {
    $parameterAktif['harga_min'] = $hargaMin;
}
if ($hargaMax !== null) {
    $parameterAktif['harga_max'] = $hargaMax;
}
if ($kapasitasAktif !== []) {
    $parameterAktif['kapasitas'] = $kapasitasAktif;
}
if ($fasilitasAktif !== []) {
    $parameterAktif['fasilitas'] = $fasilitasAktif;
}
if ($statusAktif !== '') {
    $parameterAktif['status'] = $statusAktif;
}
if ($urut !== 'nama') {
    $parameterAktif['urut'] = $urut;
}

$urlHapusFilter = static function (array $hapus = []) use ($parameterAktif): string {
    $parameterBaru = $parameterAktif;
    foreach ($hapus as $kunci) {
        unset($parameterBaru[$kunci]);
    }
    $parameterBaru['f'] = '1';

    return url('katalog', $parameterBaru);
};

halaman_mulai('Daftar Ruangan', 'page-catalog', ['/assets/css/pages/katalog.css']);
echo nav_public('katalog');
?>

<main>
    <section class="catalog-intro">
        <div class="catalog-wrap">
            <p class="catalog-eyebrow">Katalog SEWAYA</p>
            <h1 class="catalog-heading">Ruang yang tepat untuk setiap momen Anda.</h1>
            <p class="catalog-lead">Jelajahi pilihan ruangan untuk rapat, lokakarya, dan momen istimewa.</p>
            <?= form_cari_ruangan($kategori, [
                'q' => $q,
                'kategori' => $kategoriAktif,
                'tanggal' => $tanggal,
            ]) ?>
        </div>
    </section>

    <section class="catalog-content catalog-wrap" aria-label="Daftar ruangan">
        <nav class="catalog-breadcrumb" aria-label="Breadcrumb">
            <a href="<?= e(url('beranda')) ?>">Beranda</a>
            <?= ikon('chevron-right', 'icon icon--sm') ?>
            <span aria-current="page">Katalog ruangan</span>
        </nav>

        <div class="catalog-category-row">
            <div class="catalog-categories" aria-label="Kategori ruangan">
                <?php
                $parameterSemuaKategori = $parameterAktif;
                unset($parameterSemuaKategori['kategori']);
                $parameterSemuaKategori['f'] = $filterPanel ? '1' : '0';
                ?>
                <a class="category-chip<?= $kategoriAktif === '' ? ' is-active' : '' ?>"
                   href="<?= e(url('katalog', $parameterSemuaKategori)) ?>"
                   <?= $kategoriAktif === '' ? 'aria-current="page"' : '' ?>>Semua ruangan</a>
                <?php foreach ($kategori as $namaKategori): ?>
                    <?php
                    $parameterKategori = $parameterAktif;
                    $parameterKategori['kategori'] = $namaKategori;
                    $parameterKategori['f'] = $filterPanel ? '1' : '0';
                    ?>
                    <a class="category-chip<?= $kategoriAktif === $namaKategori ? ' is-active' : '' ?>"
                       href="<?= e(url('katalog', $parameterKategori)) ?>"
                       <?= $kategoriAktif === $namaKategori ? 'aria-current="page"' : '' ?>>
                        <?= e($namaKategori) ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <p class="catalog-total">Koleksi <strong><?= $jumlahSemua ?></strong> ruangan</p>
        </div>

        <div class="catalog-layout<?= $filterPanel ? ' catalog-layout--filtered' : '' ?>">
            <?php if ($filterPanel): ?>
                <aside class="filter-panel" aria-labelledby="filter-title">
                    <div class="filter-panel__head">
                        <h2 id="filter-title">Filter ruangan</h2>
                        <a href="<?= e(url('katalog', array_filter([
                            'q' => $q !== '' ? $q : null,
                            'kategori' => $kategoriAktif !== '' ? $kategoriAktif : null,
                            'tanggal' => $tanggal !== '' ? $tanggal : null,
                        ]))) ?>">Reset</a>
                    </div>
                    <form action="/" method="get" class="filter-form">
                        <input type="hidden" name="page" value="katalog">
                        <input type="hidden" name="f" value="1">
                        <input type="hidden" name="q" value="<?= e($q) ?>">
                        <input type="hidden" name="kategori" value="<?= e($kategoriAktif) ?>">
                        <input type="hidden" name="tanggal" value="<?= e($tanggal) ?>">
                        <input type="hidden" name="urut" value="<?= e($urut) ?>">

                        <fieldset class="filter-group">
                            <legend>Rentang harga per jam</legend>
                            <div class="filter-price">
                                <label>
                                    <span class="sr-only">Harga minimum</span>
                                    <input type="number" name="harga_min" min="0" max="999999999"
                                           step="10000" placeholder="Minimum"
                                           value="<?= $hargaMin === null ? '' : $hargaMin ?>">
                                </label>
                                <span aria-hidden="true">—</span>
                                <label>
                                    <span class="sr-only">Harga maksimum</span>
                                    <input type="number" name="harga_max" min="0" max="999999999"
                                           step="10000" placeholder="Maksimum"
                                           value="<?= $hargaMax === null ? '' : $hargaMax ?>">
                                </label>
                            </div>
                        </fieldset>

                        <fieldset class="filter-group">
                            <legend>Kapasitas</legend>
                            <?php foreach ([
                                'kecil' => 'Hingga 10 orang',
                                'sedang' => '11–30 orang',
                                'besar' => 'Lebih dari 30 orang',
                            ] as $nilaiKapasitas => $labelKapasitas): ?>
                                <label class="filter-check">
                                    <input type="checkbox" name="kapasitas[]" value="<?= e($nilaiKapasitas) ?>"
                                        <?= in_array($nilaiKapasitas, $kapasitasAktif, true) ? 'checked' : '' ?>>
                                    <span><?= e($labelKapasitas) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>

                        <?php if ($daftarFasilitas !== []): ?>
                            <fieldset class="filter-group">
                                <legend>Fasilitas</legend>
                                <?php foreach ($daftarFasilitas as $namaFasilitas): ?>
                                    <label class="filter-check">
                                        <input type="checkbox" name="fasilitas[]" value="<?= e($namaFasilitas) ?>"
                                            <?= in_array($namaFasilitas, $fasilitasAktif, true) ? 'checked' : '' ?>>
                                        <span><?= e($namaFasilitas) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </fieldset>
                        <?php endif; ?>

                        <fieldset class="filter-group">
                            <legend>Status ruangan</legend>
                            <label class="filter-select-label" for="status-ruangan">Pilih status</label>
                            <select id="status-ruangan" name="status">
                                <option value="">Semua status</option>
                                <?php foreach ([
                                    'tersedia' => 'Tersedia',
                                    'tidak tersedia' => 'Tidak tersedia',
                                    'maintenance' => 'Maintenance',
                                ] as $nilaiStatus => $labelStatus): ?>
                                    <option value="<?= e($nilaiStatus) ?>"
                                        <?= $statusAktif === $nilaiStatus ? 'selected' : '' ?>>
                                        <?= e($labelStatus) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </fieldset>

                        <button class="btn btn--primary btn--block" type="submit">Terapkan filter</button>
                    </form>
                </aside>
            <?php endif; ?>

            <div class="catalog-results">
                <div class="catalog-results__toolbar">
                    <div>
                        <h2 class="catalog-results__title">
                            <?= $q !== '' ? 'Hasil pencarian' : 'Daftar ruangan' ?>
                        </h2>
                        <p class="catalog-results__count">
                            Menampilkan <strong><?= $jumlahCocok ?></strong> dari
                            <strong><?= $jumlahSemua ?></strong> ruangan
                        </p>
                    </div>
                    <div class="catalog-results__actions">
                        <?php
                        $parameterToggle = $parameterAktif;
                        if (!$filterPanel) {
                            $parameterToggle['f'] = '1';
                        }
                        ?>
                        <a class="btn btn--ghost catalog-filter-toggle"
                           href="<?= e(url('katalog', $parameterToggle)) ?>"
                           aria-expanded="<?= $filterPanel ? 'true' : 'false' ?>">
                            <?= ikon('sliders-horizontal', 'icon icon--sm') ?>
                            <span><?= $filterPanel ? 'Tutup filter' : 'Filter' ?></span>
                        </a>
                        <label class="catalog-sort">
                            <span>Urutkan</span>
                            <select name="urut" data-submit-change form="form-urut">
                                <option value="nama"<?= $urut === 'nama' ? ' selected' : '' ?>>Nama</option>
                                <option value="harga-asc"<?= $urut === 'harga-asc' ? ' selected' : '' ?>>Harga terendah</option>
                                <option value="harga-desc"<?= $urut === 'harga-desc' ? ' selected' : '' ?>>Harga tertinggi</option>
                                <option value="kapasitas"<?= $urut === 'kapasitas' ? ' selected' : '' ?>>Kapasitas</option>
                            </select>
                        </label>
                        <form id="form-urut" action="/" method="get" class="sr-only">
                            <input type="hidden" name="page" value="katalog">
                            <?php foreach ($parameterAktif as $namaParameter => $nilaiParameter): ?>
                                <?php if ($namaParameter === 'urut') continue; ?>
                                <?php if (is_array($nilaiParameter)): ?>
                                    <?php foreach ($nilaiParameter as $nilaiArray): ?>
                                        <input type="hidden" name="<?= e($namaParameter) ?>[]" value="<?= e((string) $nilaiArray) ?>">
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <input type="hidden" name="<?= e($namaParameter) ?>" value="<?= e((string) $nilaiParameter) ?>">
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <input type="hidden" name="f" value="<?= $filterPanel ? '1' : '0' ?>">
                        </form>
                    </div>
                </div>

                <?php if ($parameterAktif !== []): ?>
                    <div class="active-filters" aria-label="Filter aktif">
                        <span class="active-filters__label">Filter aktif:</span>
                        <?php if ($q !== ''): ?>
                            <a class="active-filter" href="<?= e($urlHapusFilter(['q'])) ?>">
                                “<?= e($q) ?>” <?= ikon('x', 'icon icon--sm') ?>
                            </a>
                        <?php endif; ?>
                        <?php if ($kategoriAktif !== ''): ?>
                            <a class="active-filter" href="<?= e($urlHapusFilter(['kategori'])) ?>">
                                <?= e($kategoriAktif) ?> <?= ikon('x', 'icon icon--sm') ?>
                            </a>
                        <?php endif; ?>
                        <?php if ($tanggal !== ''): ?>
                            <a class="active-filter" href="<?= e($urlHapusFilter(['tanggal'])) ?>">
                                <?= e($tanggal) ?> <?= ikon('x', 'icon icon--sm') ?>
                            </a>
                        <?php endif; ?>
                        <?php if ($hargaMin !== null || $hargaMax !== null): ?>
                            <a class="active-filter" href="<?= e($urlHapusFilter(['harga_min', 'harga_max'])) ?>">
                                Harga <?= $hargaMin === null ? 'Rp0' : e(rupiah($hargaMin)) ?>
                                – <?= $hargaMax === null ? 'tanpa batas' : e(rupiah($hargaMax)) ?>
                                <?= ikon('x', 'icon icon--sm') ?>
                            </a>
                        <?php endif; ?>
                        <?php foreach ($kapasitasAktif as $rentang): ?>
                            <?php
                            $labelRentang = match ($rentang) {
                                'kecil' => 'Hingga 10 orang',
                                'sedang' => '11–30 orang',
                                default => 'Lebih dari 30 orang',
                            };
                            $kapasitasSisa = array_values(array_diff($kapasitasAktif, [$rentang]));
                            ?>
                            <a class="active-filter" href="<?= e(url('katalog', array_merge(
                                $parameterAktif,
                                ['kapasitas' => $kapasitasSisa, 'f' => '1']
                            ))) ?>"><?= e($labelRentang) ?> <?= ikon('x', 'icon icon--sm') ?></a>
                        <?php endforeach; ?>
                        <?php foreach ($fasilitasAktif as $fasilitas): ?>
                            <?php $fasilitasSisa = array_values(array_diff($fasilitasAktif, [$fasilitas])); ?>
                            <a class="active-filter" href="<?= e(url('katalog', array_merge(
                                $parameterAktif,
                                ['fasilitas' => $fasilitasSisa, 'f' => '1']
                            ))) ?>"><?= e($fasilitas) ?> <?= ikon('x', 'icon icon--sm') ?></a>
                        <?php endforeach; ?>
                        <?php if ($statusAktif !== ''): ?>
                            <a class="active-filter" href="<?= e($urlHapusFilter(['status'])) ?>">
                                <?= e(label_status_ruangan($statusAktif)) ?> <?= ikon('x', 'icon icon--sm') ?>
                            </a>
                        <?php endif; ?>
                        <?php if ($urut !== 'nama'): ?>
                            <a class="active-filter" href="<?= e($urlHapusFilter(['urut'])) ?>">
                                <?= $urut === 'harga-asc' ? 'Harga terendah' : ($urut === 'harga-desc' ? 'Harga tertinggi' : 'Kapasitas') ?>
                                <?= ikon('x', 'icon icon--sm') ?>
                            </a>
                        <?php endif; ?>
                        <a class="active-filters__reset" href="<?= e(url('katalog')) ?>">Hapus semua</a>
                    </div>
                <?php endif; ?>

                <?php if ($ruangan === []): ?>
                    <div class="catalog-empty">
                        <span class="catalog-empty__icon"><?= ikon('door-open', 'icon icon--lg') ?></span>
                        <p class="catalog-empty__eyebrow">Belum menemukan ruangan</p>
                        <h3>Tidak ada ruangan yang cocok dengan pencarian Anda.</h3>
                        <p>Coba ubah kata kunci atau hapus beberapa filter.</p>
                        <a class="btn btn--primary" href="<?= e(url('katalog')) ?>">Lihat semua ruangan</a>
                    </div>
                <?php else: ?>
                    <div class="catalog-grid">
                        <?php foreach ($ruangan as $barisRuangan): ?>
                            <?= kartu_ruangan($barisRuangan) ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <aside class="catalog-help">
            <div>
                <p class="catalog-help__eyebrow">Butuh rekomendasi?</p>
                <h2>Tim SEWAYA siap membantu menemukan ruang yang sesuai.</h2>
            </div>
            <a href="tel:+6281234567890">Hubungi tim SEWAYA <?= ikon('arrow-up-right', 'icon icon--sm') ?></a>
        </aside>
    </section>
</main>

<?= footer_publik() ?>
<?php halaman_selesai(); ?>
