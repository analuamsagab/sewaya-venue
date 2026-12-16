<?php
declare(strict_types=1);

$kategoriRuangan = daftar_kategori_ruangan();
halaman_mulai('Beranda', 'page-landing', ['/assets/css/pages/landing.css']);
echo nav_public('beranda');

$layanan = [
    [
        'nomor' => '01',
        'judul' => 'Pendaftaran Anggota',
        'desk'  => 'Buat akun dan mulai rencanakan momen istimewa Anda.',
        'href'  => url('register'),
        'isi'   => false,
    ],
    [
        'nomor' => '02',
        'judul' => 'Pemesanan Venue',
        'desk'  => 'Pilih ruang, tentukan tanggal, dan ajukan pemesanan.',
        'href'  => url('katalog'),
        'isi'   => true,
    ],
    [
        'nomor' => '03',
        'judul' => 'Katalog Venue',
        'desk'  => 'Jelajahi tempat yang sesuai dengan kebutuhan acara.',
        'href'  => url('katalog'),
        'isi'   => false,
    ],
    [
        'nomor' => '04',
        'judul' => 'Riwayat Pemesanan',
        'desk'  => 'Lihat kembali dan kelola semua pemesanan Anda.',
        'href'  => url('pemesanan'),
        'isi'   => true,
    ],
    [
        'nomor' => '05',
        'judul' => 'Profil Pengguna',
        'desk'  => 'Kelola informasi pribadi dan akun keanggotaan.',
        'href'  => null,
        'isi'   => false,
    ],
];

$kartuLayanan = static function (array $kartu): string {
    $kelas = 'service-card' . ($kartu['isi'] ? ' service-card--filled' : '');
    $isi = '<span class="service-card__top">'
        . '<span class="service-card__num">' . e($kartu['nomor']) . '</span>'
        . ikon('arrow-up-right', 'service-card__arrow')
        . '</span>'
        . '<span class="service-card__body">'
        . '<span class="service-card__title">' . e($kartu['judul']) . '</span>'
        . '<span class="service-card__desc">' . e($kartu['desk']) . '</span>'
        . '</span>';

    if ($kartu['href'] !== null) {
        return '<a class="' . $kelas . '" href="' . e((string) $kartu['href']) . '">' . $isi . '</a>';
    }

    return '<div class="' . $kelas . ' is-disabled" aria-disabled="true" data-tooltip="Belum tersedia">'
        . $isi . '</div>';
};
?>

<main>
    <section class="hero">
        <div class="hero__bg" aria-hidden="true"></div>

        <div class="hero__inner">
            <p class="hero__eyebrow">Ruang istimewa, momen bermakna</p>
            <h1 class="hero__title">Temukan ruang<br>untuk cerita Anda.</h1>
            <span class="hero__rule" aria-hidden="true"></span>
            <p class="hero__lead">
                Selamat datang di <?= e(nama_aplikasi()) ?>. Dari rapat yang menginspirasi hingga
                perayaan berkesan, temukan venue pilihan Anda.
            </p>
        </div>
    </section>

    <div class="hero__search">
        <?= form_cari_ruangan($kategoriRuangan) ?>
    </div>

    <div class="wrap">
        <div class="kategori">
            <span>Rapat &amp; konferensi</span>
            <span class="kategori__pemisah">/</span>
            <span>Pernikahan</span>
            <span class="kategori__pemisah">/</span>
            <span>Acara privat</span>
        </div>

        <h2 class="section-title">Semua kebutuhan, satu tempat.</h2>
    </div>

    <section class="services">
        <div class="wrap">
            <div class="services__head">
                <p class="services__label">Layanan anggota <?= e(nama_aplikasi()) ?></p>
            </div>

            <div class="services__grid">
                <?php foreach ($layanan as $kartu): ?>
                    <?= $kartuLayanan($kartu) ?>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
</main>

<?= footer_publik() ?>

<?php
halaman_selesai();
