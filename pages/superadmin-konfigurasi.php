<?php
declare(strict_types=1);

if (!has_role('Superadmin')) {
    http_response_code(403);
    exit('Halaman ini hanya tersedia untuk Superadmin.');
}

header('Cache-Control: no-store, private');
$pdo = db();
$tab = is_string($_GET['tab'] ?? null) ? (string) $_GET['tab'] : 'aplikasi';
if (!in_array($tab, ['aplikasi', 'master', 'pemesanan', 'diskon'], true)) {
    $tab = 'aplikasi';
}
$pengaturan = superadmin_pengaturan_semua($pdo);

$jumlahRuangan = (int) $pdo->query('SELECT COUNT(*) FROM room')->fetchColumn();
$jumlahKategori = (int) $pdo->query('SELECT COUNT(DISTINCT kategori) FROM room WHERE kategori IS NOT NULL AND kategori <> \'\'')->fetchColumn();
$jumlahAddon = (int) $pdo->query('SELECT COUNT(*) FROM service_addon')->fetchColumn();
$jumlahPaket = (int) $pdo->query('SELECT COUNT(*) FROM consumption_package')->fetchColumn();
$kategoriRuangan = $pdo->query(
    'SELECT kategori, COUNT(*) AS jumlah FROM room WHERE kategori IS NOT NULL AND kategori <> \'\'
     GROUP BY kategori ORDER BY jumlah DESC, kategori ASC LIMIT 10'
)->fetchAll();

halaman_mulai(
    'Konfigurasi Sistem',
    'page-dashboard page-admin-evaluasi page-superadmin',
    [
        '/assets/css/pages/dashboard.css',
        '/assets/css/pages/pemesanan.css',
        '/assets/css/pages/pelaporan.css',
        '/assets/css/pages/admin-pemesanan.css',
        '/assets/css/pages/admin-evaluasi.css',
        '/assets/css/pages/admin-layanan.css',
        '/assets/css/pages/superadmin.css',
    ]
);
?>
<div class="app">
    <?= sidebar('superadmin-konfigurasi') ?>
    <div class="app__main">
        <?= topbar('Konfigurasi Sistem') ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('dashboard')) ?>">Dashboard</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Konfigurasi Sistem</span>
            </nav>

            <div class="admin-page-head">
                <div>
                    <p class="content__date">ATURAN &amp; KEBIJAKAN</p>
                    <h1 class="admin-page-head__title">Konfigurasi Sistem</h1>
                    <p class="content__lead">Atur identitas platform, jam operasional, batas pemesanan, diskon, dan denda keterlambatan.</p>
                </div>
            </div>

            <?= flash_render() ?>

            <nav class="eval-tabs" aria-label="Bagian konfigurasi">
                <a class="eval-tab<?= $tab === 'aplikasi' ? ' is-active' : '' ?>" href="<?= e(url('superadmin-konfigurasi', ['tab' => 'aplikasi'])) ?>" <?= $tab === 'aplikasi' ? 'aria-current="page"' : '' ?>>Aplikasi &amp; Jam Operasional</a>
                <a class="eval-tab<?= $tab === 'master' ? ' is-active' : '' ?>" href="<?= e(url('superadmin-konfigurasi', ['tab' => 'master'])) ?>" <?= $tab === 'master' ? 'aria-current="page"' : '' ?>>Data Master</a>
                <a class="eval-tab<?= $tab === 'pemesanan' ? ' is-active' : '' ?>" href="<?= e(url('superadmin-konfigurasi', ['tab' => 'pemesanan'])) ?>" <?= $tab === 'pemesanan' ? 'aria-current="page"' : '' ?>>Pemesanan &amp; Pembayaran</a>
                <a class="eval-tab<?= $tab === 'diskon' ? ' is-active' : '' ?>" href="<?= e(url('superadmin-konfigurasi', ['tab' => 'diskon'])) ?>" <?= $tab === 'diskon' ? 'aria-current="page"' : '' ?>>Diskon &amp; Denda Keterlambatan</a>
            </nav>

            <?php if ($tab === 'aplikasi'): ?>
                <form class="sa-config-form sa-config-form--split" method="post" action="<?= e(api_superadmin_konfigurasi('simpan')) ?>" data-ajax>
                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="tab" value="aplikasi">

                    <section class="admin-service-card">
                        <div class="admin-service-card__heading">
                            <h2>Identitas Platform</h2>
                            <p>Nama dan email ini digunakan pada tampilan serta pemberitahuan sistem.</p>
                        </div>
                        <div class="admin-service-fields admin-service-fields--two">
                            <label class="admin-service-field"><span>Nama Platform</span><input type="text" name="nama_platform" minlength="2" maxlength="100" required value="<?= e($pengaturan['nama_platform']) ?>"></label>
                            <label class="admin-service-field"><span>Email Notifikasi Sistem</span><input type="email" name="email_notifikasi" maxlength="100" required value="<?= e($pengaturan['email_notifikasi']) ?>"></label>
                            <label class="admin-service-field">
                                <span>Zona Waktu</span>
                                <select name="zona_waktu" aria-describedby="zona-waktu-note">
                                    <option value="Asia/Jakarta" selected>WIB — Asia/Jakarta</option>
                                </select>
                                <small class="sa-field-note" id="zona-waktu-note">Server dan basis data VELORA berjalan pada WIB (UTC+07:00).</small>
                            </label>
                        </div>
                    </section>

                    <section class="admin-service-card">
                        <div class="admin-service-card__heading">
                            <h2>Mode Pemeliharaan</h2>
                            <p>Saat aktif, User tidak dapat membuat pemesanan baru. Admin dan Superadmin tetap dapat masuk.</p>
                        </div>
                        <label class="admin-service-toggle">
                            <input type="hidden" name="maintenance_mode" value="0">
                            <input type="checkbox" name="maintenance_mode" value="1" <?= $pengaturan['maintenance_mode'] === '1' ? 'checked' : '' ?>>
                            <span>Aktifkan mode pemeliharaan</span>
                        </label>
                    </section>

                    <section class="admin-service-card">
                        <div class="admin-service-card__heading">
                            <h2>Jam Operasional</h2>
                            <p>Jam operasional menjadi acuan kebijakan venue. Sesi pemesanan per jam tetap mengikuti slot 08.00–17.00.</p>
                        </div>
                        <div class="admin-service-fields admin-service-fields--two">
                            <label class="admin-service-field"><span>Buka Senin–Jumat</span><input type="time" name="jam_buka_weekday" required value="<?= e($pengaturan['jam_buka_weekday']) ?>"></label>
                            <label class="admin-service-field"><span>Tutup Senin–Jumat</span><input type="time" name="jam_tutup_weekday" required value="<?= e($pengaturan['jam_tutup_weekday']) ?>"></label>
                            <label class="admin-service-field"><span>Buka Sabtu–Minggu</span><input type="time" name="jam_buka_weekend" required value="<?= e($pengaturan['jam_buka_weekend']) ?>"></label>
                            <label class="admin-service-field"><span>Tutup Sabtu–Minggu</span><input type="time" name="jam_tutup_weekend" required value="<?= e($pengaturan['jam_tutup_weekend']) ?>"></label>
                        </div>
                        <label class="admin-service-toggle">
                            <input type="hidden" name="tutup_hari_libur" value="0">
                            <input type="checkbox" name="tutup_hari_libur" value="1" <?= $pengaturan['tutup_hari_libur'] === '1' ? 'checked' : '' ?>>
                            <span>Venue tutup pada hari libur nasional</span>
                        </label>
                        <small class="sa-field-note">Kalender hari libur belum tersedia, sehingga kebijakan ini baru tersimpan sebagai acuan dan belum memblokir tanggal secara otomatis.</small>
                    </section>

                    <div class="admin-service-form-actions">
                        <div data-form-alert class="alert" role="alert" hidden></div>
                        <button class="btn btn--primary" type="submit">Simpan Konfigurasi</button>
                    </div>
                </form>
            <?php elseif ($tab === 'master'): ?>
                <div class="sa-master-grid">
                    <article class="eval-card">
                        <span>Ruangan</span>
                        <strong><?= $jumlahRuangan ?></strong>
                        <small>Total ruangan terdaftar</small>
                        <a class="sa-card-link" href="<?= e(url('admin-ruangan')) ?>">Kelola ruangan <?= ikon('arrow-right', 'icon icon--sm') ?></a>
                    </article>
                    <article class="eval-card">
                        <span>Kategori Ruangan</span>
                        <strong><?= $jumlahKategori ?></strong>
                        <small>Kategori aktif pada katalog</small>
                    </article>
                    <article class="eval-card">
                        <span>Layanan / Add-on</span>
                        <strong><?= $jumlahAddon ?></strong>
                        <small>Fasilitas dan layanan tambahan</small>
                        <a class="sa-card-link" href="<?= e(url('admin-layanan')) ?>">Kelola layanan <?= ikon('arrow-right', 'icon icon--sm') ?></a>
                    </article>
                    <article class="eval-card">
                        <span>Paket Konsumsi</span>
                        <strong><?= $jumlahPaket ?></strong>
                        <small>Paket menu yang tersedia</small>
                        <a class="sa-card-link" href="<?= e(url('admin-layanan', ['jenis' => 'konsumsi'])) ?>">Kelola konsumsi <?= ikon('arrow-right', 'icon icon--sm') ?></a>
                    </article>
                </div>

                <section class="eval-panel sa-master-panel">
                    <div class="eval-panel__title">
                        <div>
                            <h2>Sebaran Kategori Ruangan</h2>
                            <p>Data master ruangan dan layanan dikelola dari modul Admin agar tidak terjadi duplikasi input.</p>
                        </div>
                    </div>
                    <?php if ($kategoriRuangan === []): ?>
                        <div class="eval-empty">Belum ada kategori ruangan yang tercatat.</div>
                    <?php else: ?>
                        <div class="sa-master-list">
                            <?php foreach ($kategoriRuangan as $kategori): ?>
                                <div class="sa-master-row">
                                    <span><?= e((string) $kategori['kategori']) ?></span>
                                    <strong><?= (int) $kategori['jumlah'] ?> ruangan</strong>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php elseif ($tab === 'pemesanan'): ?>
                <form class="sa-config-form" method="post" action="<?= e(api_superadmin_konfigurasi('simpan')) ?>" data-ajax>
                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="tab" value="pemesanan">

                    <section class="admin-service-card">
                        <div class="admin-service-card__heading">
                            <h2>Batas Pemesanan</h2>
                            <p>Nilai ini langsung digunakan pada validasi pemesanan per jam dan rentang tanggal.</p>
                        </div>
                        <div class="admin-service-fields admin-service-fields--two">
                            <label class="admin-service-field">
                                <span>Durasi Maksimal per Pemesanan (jam)</span>
                                <input type="number" name="batas_durasi_jam" min="1" max="12" step="1" required value="<?= e($pengaturan['batas_durasi_jam']) ?>">
                                <small class="sa-field-note">Slot per jam tersedia 08.00–17.00, sehingga durasi efektif maksimal 9 jam.</small>
                            </label>
                            <label class="admin-service-field">
                                <span>Batas Pemesanan ke Depan (hari)</span>
                                <input type="number" name="batas_pemesanan_hari" min="1" max="365" step="1" required value="<?= e($pengaturan['batas_pemesanan_hari']) ?>">
                            </label>
                            <label class="admin-service-field">
                                <span>Batas Waktu Pembayaran (jam)</span>
                                <input type="number" name="batas_bayar_jam" min="1" max="168" step="1" required value="<?= e($pengaturan['batas_bayar_jam']) ?>">
                                <small class="sa-field-note">Tagihan tetap dibatasi paling lambat sebelum jadwal pemesanan dimulai.</small>
                            </label>
                        </div>
                    </section>

                    <div class="admin-service-form-actions">
                        <div data-form-alert class="alert" role="alert" hidden></div>
                        <button class="btn btn--primary" type="submit">Simpan Konfigurasi</button>
                    </div>
                </form>
            <?php else: ?>
                <form class="sa-config-form" method="post" action="<?= e(api_superadmin_konfigurasi('simpan')) ?>" data-ajax>
                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="tab" value="diskon">

                    <section class="admin-service-card">
                        <div class="admin-service-card__heading">
                            <h2>Diskon Durasi</h2>
                            <p>Diskon dihitung dari harga sewa ruangan sebelum biaya layanan, konsumsi, dan corkage.</p>
                        </div>
                        <label class="admin-service-toggle">
                            <input type="hidden" name="diskon_aktif" value="0">
                            <input type="checkbox" name="diskon_aktif" value="1" <?= $pengaturan['diskon_aktif'] === '1' ? 'checked' : '' ?>>
                            <span>Berlaku otomatis pada pemesanan baru</span>
                        </label>
                        <div class="admin-service-fields admin-service-fields--two">
                            <label class="admin-service-field"><span>Durasi Minimum Diskon per Jam</span><input type="number" name="diskon_minimal_jam" min="1" max="24" step="1" value="<?= e($pengaturan['diskon_minimal_jam']) ?>"></label>
                            <label class="admin-service-field"><span>Diskon Pemesanan per Jam (%)</span><input type="number" name="diskon_persen_harian" min="0" max="100" step="1" value="<?= e($pengaturan['diskon_persen_harian']) ?>"></label>
                            <label class="admin-service-field"><span>Diskon Full-Day (%)</span><input type="number" name="diskon_persen_full_day" min="0" max="100" step="1" value="<?= e($pengaturan['diskon_persen_full_day']) ?>"></label>
                            <label class="admin-service-field"><span>Diskon Multi-Hari ≥ 3 Hari (%)</span><input type="number" name="diskon_persen_multihari" min="0" max="100" step="1" value="<?= e($pengaturan['diskon_persen_multihari']) ?>"></label>
                            <label class="admin-service-field"><span>Diskon Multi-Hari 7 Hari (%)</span><input type="number" name="diskon_persen_mingguan" min="0" max="100" step="1" value="<?= e($pengaturan['diskon_persen_mingguan']) ?>"></label>
                        </div>
                        <label class="admin-service-field">
                            <span>Keterangan Kebijakan Diskon</span>
                            <textarea name="diskon_keterangan" rows="3" maxlength="255"><?= e($pengaturan['diskon_keterangan']) ?></textarea>
                        </label>
                    </section>

                    <section class="admin-service-card">
                        <div class="admin-service-card__heading">
                            <h2>Denda Keterlambatan</h2>
                            <p>Toleransi dan tarif digunakan saat Admin menetapkan denda keterlambatan checkout.</p>
                        </div>
                        <div class="admin-service-fields admin-service-fields--two">
                            <label class="admin-service-field"><span>Toleransi Keterlambatan (menit)</span><input type="number" name="toleransi_keterlambatan_menit" min="0" max="240" step="1" required value="<?= e($pengaturan['toleransi_keterlambatan_menit']) ?>"></label>
                            <label class="admin-service-field">
                                <span>Tarif Denda per Jam (Rp)</span>
                                <input type="number" name="tarif_denda_per_jam" min="0" max="100000000" step="1" required value="<?= e($pengaturan['tarif_denda_per_jam']) ?>">
                                <small class="sa-field-note">Dipakai bila tarif snapshot ruangan pada pemesanan lama tidak tersedia.</small>
                            </label>
                        </div>
                    </section>

                    <div class="admin-service-form-actions">
                        <div data-form-alert class="alert" role="alert" hidden></div>
                        <button class="btn btn--primary" type="submit">Simpan Konfigurasi</button>
                    </div>
                </form>
            <?php endif; ?>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
