<?php
declare(strict_types=1);

auth_require();
header('Cache-Control: no-store, private');
$pengguna = auth_user();
$role = (string) ($pengguna['role'] ?? '');
if (!in_array($role, ['User', 'Admin', 'Superadmin'], true)) {
    redirect('dashboard');
}
$admin = in_array($role, ['Admin', 'Superadmin'], true);
$pdo = db();
$idBookingAwal = pemesanan_integer($_GET['id_booking'] ?? null);
$kategoriAwal = is_string($_GET['kategori'] ?? null) ? trim($_GET['kategori']) : '';
$kategoriList = $admin ? laporan_kategori_admin() : laporan_kategori_user();
if (!in_array($kategoriAwal, $kategoriList, true)) {
    $kategoriAwal = 'Kerusakan';
}
$sql = 'SELECT b.id_booking, b.kode, b.mulai, b.selesai, r.nama AS nama_ruangan';
if ($admin) {
    $sql .= ', u.nama_lengkap AS nama_pemesan';
}
$sql .= ' FROM booking b JOIN room r ON r.id_room = b.id_room';
if ($admin) {
    $sql .= ' JOIN users u ON u.id_user = b.id_user';
} else {
    $sql .= ' WHERE b.id_user = ?';
}
$sql .= ' ORDER BY b.created_at DESC LIMIT 100';
$stmt = $pdo->prepare($sql);
$stmt->execute($admin ? [] : [(int) $pengguna['id_user']]);
$daftarBooking = $stmt->fetchAll();
$bookingDipilih = null;
if ($idBookingAwal !== false) {
    foreach ($daftarBooking as $item) {
        if ((int) $item['id_booking'] === $idBookingAwal) {
            $bookingDipilih = $item;
            break;
        }
    }
}
if ($admin) {
    $bookingDipilih = null;
}
$kategoriWajibBooking = laporan_kategori_wajib_booking($kategoriAwal, $admin);

halaman_mulai($admin ? 'Buat laporan Admin' : 'Buat laporan', 'page-dashboard page-reporting', ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css', '/assets/css/pages/pelaporan.css']);
?>
<div class="app">
    <?= sidebar('laporan-daftar') ?>
    <div class="app__main">
        <?= topbar('Buat laporan') ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('pelaporan')) ?>">Kembali ke pusat laporan</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Buat laporan</span>
            </nav>
            <div class="reporting-heading">
                <div>
                    <p class="content__date"><?= $admin ? 'PENCATATAN ADMIN' : 'PUSAT PELAPORAN' ?></p>
                    <h1 class="content__greeting"><?= $admin ? 'Catat laporan untuk pemesanan' : 'Buat laporan baru' ?></h1>
                    <p class="content__lead">
                        <?= $admin
                            ? 'Pilih pemesanan dan catat temuan. Denda tidak dihitung otomatis; Admin hanya dapat menetapkan nominal setelah pelanggaran terbukti.'
                            : 'Ceritakan kejadian dengan jelas agar tim pengelola dapat memeriksanya.' ?>
                    </p>
                </div>
            </div>
            <?= flash_render() ?>

            <section class="report-form-card" aria-labelledby="report-form-title">
                <div class="report-form-card__heading">
                    <div><h2 id="report-form-title">Formulir laporan</h2><p>Tanggal pembuatan laporan dicatat otomatis oleh sistem.</p></div>
                    <span class="report-category-tag" data-report-category-label>Kategori: <?= e($kategoriAwal) ?></span>
                </div>
                <form method="post" action="/api/pelaporan.php?action=buat" enctype="multipart/form-data" data-ajax class="report-form" data-report-form data-report-admin="<?= $admin ? '1' : '0' ?>">
                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                    <div class="report-form__grid">
                        <label class="booking-field">
                            <span>Kategori laporan <b aria-hidden="true">*</b></span>
                            <select name="kategori" required data-report-category>
                                <?php foreach ($kategoriList as $kategori): ?>
                                    <option value="<?= e($kategori) ?>" <?= $kategori === $kategoriAwal ? 'selected' : '' ?>><?= e($kategori) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <small class="booking-field__error" data-pesan hidden></small>
                        </label>
                        <label class="booking-field">
                            <span>Pemesanan terkait <b data-report-booking-required aria-hidden="true">*</b><small data-report-booking-hint> (opsional untuk kategori ini)</small></span>
                            <select name="id_booking" data-report-booking <?= $kategoriWajibBooking ? 'required' : '' ?>>
                                <option value="">Tanpa kaitan pemesanan</option>
                                <?php foreach ($daftarBooking as $booking): ?>
                                    <option value="<?= (int) $booking['id_booking'] ?>" <?= $bookingDipilih && (int) $booking['id_booking'] === (int) $bookingDipilih['id_booking'] ? 'selected' : '' ?>>
                                        #<?= e((string) $booking['kode']) ?> — Ruang <?= e((string) $booking['nama_ruangan']) ?> (<?= e(tanggal_singkat((string) $booking['mulai'])) ?>)<?= $admin ? ' — ' . e((string) $booking['nama_pemesan']) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="booking-field__error" data-pesan hidden></small>
                        </label>
                        <label class="booking-field">
                            <span>Tanggal kejadian <b aria-hidden="true">*</b></span>
                            <input type="date" name="tanggal_kejadian" max="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d')) ?>" required>
                            <small class="booking-field__error" data-pesan hidden></small>
                        </label>
                        <label class="booking-field report-form__description">
                            <span>Deskripsi kejadian <b aria-hidden="true">*</b></span>
                            <textarea name="deskripsi" rows="5" maxlength="5000" placeholder="Jelaskan lokasi dan kronologi kejadian secara singkat dan jelas." required></textarea>
                            <small class="booking-field__error" data-pesan hidden></small>
                        </label>
                        <label class="booking-field report-form__proof">
                            <span>Bukti dokumentasi foto <b data-report-proof-required aria-hidden="true">*</b></span>
                            <input type="file" name="bukti" accept="image/jpeg,image/png,image/webp" data-report-proof <?= $kategoriAwal === 'Kerusakan' ? 'required' : '' ?>>
                            <small>Format JPG, PNG, atau WebP; maksimal 2 MB. Wajib untuk Kerusakan, opsional untuk kategori lain.</small>
                            <small class="booking-field__error" data-pesan hidden></small>
                        </label>
                        <div class="upload-preview upload-preview--single report-proof-preview" data-report-proof-preview hidden></div>
                    </div>
                    <div class="alert" data-form-alert hidden></div>
                    <div class="report-form__footer">
                        <p><?= $admin ? 'Laporan Admin selalu dikaitkan dengan satu pemesanan.' : 'Bukti dan pemesanan membantu Admin memverifikasi kejadian.' ?></p>
                        <div>
                            <a class="btn btn--quiet" href="<?= e(url('pelaporan')) ?>">Batal</a>
                            <button class="btn btn--primary" type="submit"><?= ikon('send', 'icon icon--sm') ?> Kirim laporan</button>
                        </div>
                    </div>
                </form>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
