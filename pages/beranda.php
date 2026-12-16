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

    <section class="about" id="tentang" aria-labelledby="tentang-title">
        <div class="wrap about__inner">
            <div class="about__intro">
                <p class="about__eyebrow">Tentang <?= e(nama_aplikasi()) ?></p>
                <h2 class="about__title" id="tentang-title">Lebih mudah menemukan ruang untuk setiap momen.</h2>
                <p class="about__lead">
                    <?= e(nama_aplikasi()) ?> adalah layanan pemesanan ruang dan venue yang membantu Anda
                    menemukan tempat sesuai kebutuhan acara, dari rapat kecil hingga perayaan bersama orang terdekat.
                </p>
                <p class="about__text">
                    Melalui satu tempat, Anda dapat melihat pilihan ruangan beserta kapasitas, fasilitas, dan
                    kisaran harganya, mengajukan jadwal pemakaian, lalu memantau proses persetujuan hingga
                    pembayaran. Tim pengelola juga dapat mengatur ketersediaan ruangan dan mendampingi
                    setiap pemesanan agar pengalaman Anda berjalan lancar.
                </p>
            </div>
            <div class="about__points">
                <article class="about__point">
                    <span class="about__num">01</span>
                    <h3>Pilihan yang jelas</h3>
                    <p>Bandingkan ruangan berdasarkan kapasitas, fasilitas, tata letak, dan harga sebelum memesan.</p>
                </article>
                <article class="about__point">
                    <span class="about__num">02</span>
                    <h3>Proses yang terarah</h3>
                    <p>Ajukan jadwal, ikuti status pemesanan, dan selesaikan pembayaran tanpa langkah yang membingungkan.</p>
                </article>
                <article class="about__point">
                    <span class="about__num">03</span>
                    <h3>Dikelola dengan baik</h3>
                    <p>Pengelola membantu memeriksa jadwal, menjaga ketersediaan ruangan, dan menangani kebutuhan acara Anda.</p>
                </article>
            </div>
        </div>
    </section>
</main>

<?= footer_publik() ?>

<?php
halaman_selesai();
