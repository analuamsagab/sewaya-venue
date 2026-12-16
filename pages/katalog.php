<?php
declare(strict_types=1);

$pdo = db();
$kategori = daftar_kategori_ruangan();
$daftarFasilitas = daftar_fasilitas_ruangan();
$rentangHarga = $pdo->query(
    'SELECT MIN(harga_per_jam) AS harga_min, MAX(harga_per_jam) AS harga_max FROM room WHERE aktif = 1'
)->fetch();
$hargaBatasMin = max(0, (int) ($rentangHarga['harga_min'] ?? 0));
$hargaBatasMax = max($hargaBatasMin + 10000, (int) ($rentangHarga['harga_max'] ?? 0));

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
if ($hargaMin !== null && $hargaMin <= $hargaBatasMin) {
    $hargaMin = null;
}
if ($hargaMax !== null && $hargaMax >= $hargaBatasMax) {
    $hargaMax = null;
}
$hargaSliderMin = $hargaMin ?? $hargaBatasMin;
$hargaSliderMax = $hargaMax ?? $hargaBatasMax;
if ($hargaSliderMin > $hargaSliderMax) {
    $hargaSliderMin = $hargaBatasMin;
    $hargaSliderMax = $hargaBatasMax;
}
$kapasitasMasuk = $_GET['kapasitas'] ?? [];
$kapasitasMasuk = is_array($kapasitasMasuk) ? $kapasitasMasuk : [];
$kapasitasAktif = array_values(array_unique(array_filter(
    $kapasitasMasuk,
    static fn (mixed $nilai): bool => is_string($nilai)
        && in_array($nilai, ['kecil', 'sedang', 'besar', 'sangat_besar'], true)
)));

$fasilitasMasuk = $_GET['fasilitas'] ?? [];
$fasilitasMasuk = is_array($fasilitasMasuk) ? $fasilitasMasuk : [];
$fasilitasAktif = array_values(array_unique(array_filter(
    $fasilitasMasuk,
    static fn (mixed $nilai): bool => is_string($nilai)
        && in_array($nilai, $daftarFasilitas, true)
)));

$statusMasuk = $_GET['status'] ?? [];
$statusMasuk = is_array($statusMasuk) ? $statusMasuk : [$statusMasuk];
$statusAktif = array_values(array_unique(array_filter(
    array_map(static fn (mixed $nilai): string => is_scalar($nilai) ? strtolower(trim((string) $nilai)) : '', $statusMasuk),
    static fn (string $nilai): bool => in_array($nilai, ['tersedia', 'tidak tersedia', 'maintenance'], true)
)));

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
$kondisi = ['r.aktif = 1'];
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
        $rentangKapasitas[] = match ($rentang) {
            'kecil' => 'r.kapasitas BETWEEN 1 AND 10',
            'sedang' => 'r.kapasitas BETWEEN 11 AND 30',
            'besar' => 'r.kapasitas BETWEEN 31 AND 50',
            default => 'r.kapasitas > 50',
        };
    }
    $kondisi[] = '(' . implode(' OR ', $rentangKapasitas) . ')';
}

foreach ($fasilitasAktif as $namaFasilitas) {
    $kondisi[] = 'r.spesifikasi_terverifikasi = 1';
    $kondisi[] = 'JSON_CONTAINS(r.fasilitas, JSON_QUOTE(?))';
    $parameter[] = $namaFasilitas;
}

if ($statusAktif !== []) {
    $kondisi[] = 'LOWER(r.status) IN (' . implode(', ', array_fill(0, count($statusAktif), '?')) . ')';
    array_push($parameter, ...$statusAktif);
}

$where = $kondisi === [] ? '' : ' WHERE ' . implode(' AND ', $kondisi);
$stmt = $pdo->prepare('SELECT COUNT(*) FROM room r' . $where);
$stmt->execute($parameter);
$jumlahCocok = (int) $stmt->fetchColumn();
$jumlahSemua = (int) $pdo->query('SELECT COUNT(*) FROM room WHERE aktif = 1')->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT r.id_room, r.nama, r.deskripsi, r.kapasitas, r.kategori, r.lantai,
            r.harga_per_jam, r.foto, r.status, r.luas, r.fasilitas,
            r.spesifikasi_terverifikasi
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
if ($statusAktif !== []) {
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

halaman_mulai('Daftar Ruangan', 'page-catalog', [
    '/assets/css/pages/katalog.css',
    '/assets/css/pages/katalog-export.css',
]);
echo nav_public('katalog');
?>

<main>
    <?php if ($filterPanel): ?>
        <nav class="catalog-breadcrumb catalog-breadcrumb--search catalog-wrap" aria-label="Breadcrumb">
            <a href="<?= e(url('beranda')) ?>">Beranda</a>
            <?= ikon('chevron-right', 'icon icon--sm') ?>
            <a href="<?= e(url('katalog')) ?>">Ruangan</a>
            <?= ikon('chevron-right', 'icon icon--sm') ?>
            <span aria-current="page">Hasil pencarian</span>
        </nav>
    <?php endif; ?>

    <section class="catalog-intro<?= $filterPanel ? ' catalog-intro--results' : '' ?>">
        <div class="catalog-wrap">
            <?php if ($filterPanel): ?>
                <h1 class="catalog-heading">Temukan ruang untuk ide besar.</h1>
            <?php else: ?>
                <div class="catalog-intro__copy">
                    <div>
                        <p class="catalog-eyebrow">Pilih ruang, wujudkan rencana</p>
                        <h1 class="catalog-heading">Ruang yang tepat untuk setiap momen Anda.</h1>
                    </div>
                    <p class="catalog-lead">Dari rapat kecil hingga perayaan istimewa, temukan ruang yang membuat setiap pertemuan lebih bermakna.</p>
                </div>
            <?php endif; ?>
            <?= form_cari_ruangan($kategori, [
                'q' => $q,
                'kategori' => $kategoriAktif,
                'tanggal' => $tanggal,
            ], 'room-search--catalog') ?>
        </div>
    </section>

    <section class="catalog-content catalog-wrap" aria-label="Daftar ruangan">
        <?php if (!$filterPanel): ?>
            <div class="catalog-category-row">
                <div>
                    <h2 class="catalog-picks-title">Pilihan ruang untuk Anda</h2>
                    <p class="catalog-picks-copy"><?= $jumlahSemua ?> ruangan, banyak kemungkinan.</p>
                </div>
                <div class="catalog-categories" aria-label="Kategori ruangan">
                    <?php
                    $parameterSemuaKategori = $parameterAktif;
                    unset($parameterSemuaKategori['kategori']);
                    $parameterSemuaKategori['f'] = '0';
                    ?>
                    <a class="category-chip<?= $kategoriAktif === '' ? ' is-active' : '' ?>"
                       href="<?= e(url('katalog', $parameterSemuaKategori)) ?>"
                       <?= $kategoriAktif === '' ? 'aria-current="page"' : '' ?>>Semua ruangan</a>
                    <?php foreach ($kategori as $namaKategori): ?>
                        <?php
                        $parameterKategori = $parameterAktif;
                        $parameterKategori['kategori'] = $namaKategori;
                        $parameterKategori['f'] = '0';
                        ?>
                        <a class="category-chip<?= $kategoriAktif === $namaKategori ? ' is-active' : '' ?>"
                           href="<?= e(url('katalog', $parameterKategori)) ?>"
                           <?= $kategoriAktif === $namaKategori ? 'aria-current="page"' : '' ?>>
                            <?= e($namaKategori) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="catalog-layout<?= $filterPanel ? ' catalog-layout--filtered' : '' ?>">
            <?php if ($filterPanel): ?>
                <aside class="filter-panel" aria-labelledby="filter-title">
                    <div class="filter-panel__head">
                        <h2 id="filter-title">Filter ruangan</h2>
                        <a href="<?= e(url('katalog', array_filter([
                            'q' => $q !== '' ? $q : null,
                            'kategori' => $kategoriAktif !== '' ? $kategoriAktif : null,
                            'tanggal' => $tanggal !== '' ? $tanggal : null,
                            'f' => '1',
                        ]))) ?>">Reset</a>
                    </div>
                    <form action="/" method="get" class="filter-form">
                        <input type="hidden" name="page" value="katalog">
                        <input type="hidden" name="f" value="1">
                        <input type="hidden" name="q" value="<?= e($q) ?>">
                        <input type="hidden" name="kategori" value="<?= e($kategoriAktif) ?>">
                        <input type="hidden" name="tanggal" value="<?= e($tanggal) ?>">
                        <input type="hidden" name="urut" value="<?= e($urut) ?>">

                        <fieldset class="filter-group filter-group--price">
                            <legend>Harga sewa / jam</legend>
                            <div class="filter-price-range" data-price-range>
                                <p class="filter-price-range__value" data-price-output>
                                    <?= e(rupiah($hargaSliderMin)) ?> – <?= e(rupiah($hargaSliderMax)) ?>
                                </p>
                                <div class="filter-price-range__track" data-price-track>
                                    <span class="filter-price-range__fill" data-price-fill></span>
                                    <input type="range" name="harga_min" aria-label="Harga minimum"
                                           min="<?= $hargaBatasMin ?>" max="<?= $hargaBatasMax ?>"
                                           step="10000" value="<?= $hargaSliderMin ?>" data-price-min>
                                    <input type="range" name="harga_max" aria-label="Harga maksimum"
                                           min="<?= $hargaBatasMin ?>" max="<?= $hargaBatasMax ?>"
                                           step="10000" value="<?= $hargaSliderMax ?>" data-price-max>
                                </div>
                            </div>
                        </fieldset>

                        <fieldset class="filter-group">
                            <legend>Kapasitas</legend>
                            <?php foreach ([
                                'kecil' => '1–10 orang',
                                'sedang' => '11–30 orang',
                                'besar' => '31–50 orang',
                                'sangat_besar' => 'Lebih dari 50 orang',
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
                            <?php foreach ([
                                'tersedia' => 'Tersedia',
                                'tidak tersedia' => 'Tidak tersedia',
                                'maintenance' => 'Maintenance',
                            ] as $nilaiStatus => $labelStatus): ?>
                                <label class="filter-check">
                                    <input type="checkbox" name="status[]" value="<?= e($nilaiStatus) ?>"
                                        <?= in_array($nilaiStatus, $statusAktif, true) ? 'checked' : '' ?>>
                                    <span><?= e($labelStatus) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>

                        <button class="btn btn--primary btn--block" type="submit">Terapkan filter</button>
                    </form>
                </aside>
            <?php endif; ?>

            <div class="catalog-results">
                <?php if ($filterPanel): ?>
                    <div class="catalog-results__toolbar">
                        <div>
                            <h2 class="catalog-results__title"><?= $jumlahCocok ?> ruangan ditemukan</h2>
                            <?php if ($tanggal !== ''): ?>
                                <p class="catalog-results__count">Untuk <?= e(tanggal_singkat($tanggal)) ?></p>
                            <?php endif; ?>
                        </div>
                        <label class="catalog-sort">
                            <span>Urutkan:</span>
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
                            <input type="hidden" name="f" value="1">
                        </form>
                    </div>

                    <?php if ($parameterAktif !== []): ?>
                        <div class="active-filters" aria-label="Filter aktif">
                            <span class="active-filters__label sr-only">Filter aktif:</span>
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
                                    <?= e(tanggal_singkat($tanggal)) ?> <?= ikon('x', 'icon icon--sm') ?>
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
                                    'kecil' => '1–10 orang',
                                    'sedang' => '11–30 orang',
                                    'besar' => '31–50 orang',
                                    default => 'Lebih dari 50 orang',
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
                            <?php foreach ($statusAktif as $status): ?>
                                <?php $statusSisa = array_values(array_diff($statusAktif, [$status])); ?>
                                <a class="active-filter" href="<?= e(url('katalog', array_merge(
                                    $parameterAktif,
                                    ['status' => $statusSisa, 'f' => '1']
                                ))) ?>">
                                    <?= e(label_status_ruangan($status)) ?> <?= ikon('x', 'icon icon--sm') ?>
                                </a>
                            <?php endforeach; ?>
                            <?php if ($urut !== 'nama'): ?>
                                <a class="active-filter" href="<?= e($urlHapusFilter(['urut'])) ?>">
                                    <?= $urut === 'harga-asc' ? 'Harga terendah' : ($urut === 'harga-desc' ? 'Harga tertinggi' : 'Kapasitas') ?>
                                    <?= ikon('x', 'icon icon--sm') ?>
                                </a>
                            <?php endif; ?>
                            <a class="active-filters__reset" href="<?= e(url('katalog')) ?>">Hapus semua</a>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($ruangan === []): ?>
                    <div class="catalog-empty">
                        <h2>Tidak Ada Ruangan Yang Sesuai Dengan Pilihan Anda</h2>
                    </div>
                <?php else: ?>
                    <div class="catalog-grid">
                        <?php foreach ($ruangan as $barisRuangan): ?>
                            <?= kartu_ruangan($barisRuangan) ?>
                        <?php endforeach; ?>
                        <?php if ($filterPanel): ?>
                            <aside class="catalog-help">
                                <h2>Belum menemukan ruang yang tepat?</h2>
                                <p>Ceritakan kebutuhan acara Anda.<br>Kami bantu menemukan pilihan terbaik.</p>
                                <a class="btn btn--primary" href="tel:+6281234567890">Konsultasi dengan kami <?= ikon('arrow-right', 'icon icon--sm') ?></a>
                            </aside>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!$filterPanel): ?>
            <div class="catalog-bottomline">
                <p>Menampilkan <?= $jumlahCocok ?> dari <?= $jumlahSemua ?> ruangan</p>
                <a href="tel:+6281234567890">Butuh rekomendasi?&nbsp; Hubungi tim <?= e(nama_aplikasi()) ?> <?= ikon('arrow-right', 'icon icon--sm') ?></a>
            </div>
        <?php endif; ?>
    </section>
</main>

<?= footer_publik() ?>
<?php halaman_selesai(); ?>
