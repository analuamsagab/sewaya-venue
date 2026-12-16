<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$vendor = layanan_vendor_kebijakan(db());
$pengaturan = [];
$stmt = db()->query(
    "SELECT kunci, nilai FROM app_setting
     WHERE kunci IN ('vendor_loading_hours', 'vendor_unloading_hours', 'vendor_terms', 'vendor_corkage_fee', 'vendor_allowed')"
);
foreach ($stmt->fetchAll() as $baris) {
    $pengaturan[(string) $baris['kunci']] = (string) $baris['nilai'];
}
$vendorDiizinkanDiatur = array_key_exists('vendor_allowed', $pengaturan);

halaman_mulai('Ketentuan Vendor Luar & Corkage Fee', 'page-admin-services', ['/assets/css/pages/admin-layanan.css']);
?>
<div class="app">
    <?= sidebar('admin-vendor') ?>
    <div class="app__main">
        <?= topbar('Pengelolaan Layanan') ?>
        <main class="content admin-service-content admin-service-content--form">
            <nav class="admin-service-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('admin-layanan', ['jenis' => 'konsumsi'])) ?>">Pengelolaan</a><?= ikon('chevron-right', 'icon icon--sm') ?>
                <a href="<?= e(url('admin-layanan', ['jenis' => 'konsumsi'])) ?>">Paket Konsumsi &amp; Vendor</a><?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Ketentuan Vendor</span>
            </nav>
            <a class="admin-service-back" href="<?= e(url('admin-layanan', ['jenis' => 'konsumsi'])) ?>"><?= ikon('chevron-left', 'icon icon--sm') ?> Kembali ke Daftar Paket Konsumsi &amp; Vendor</a>
            <header class="admin-service-heading"><div><h1>Ketentuan Vendor Luar &amp; Corkage Fee</h1><p>Atur satu kebijakan vendor dan satu corkage fee global yang berlaku untuk semua ruangan.</p></div></header>
            <?php if (!$vendor['global']): ?>
                <div class="admin-service-alert admin-service-alert--warning" role="status">Aturan per ruangan masih berlaku. Saat kebijakan ini pertama kali disimpan, kebijakan global akan digunakan untuk semua pemesanan baru. Nilai contoh dari desain tidak diisi otomatis.</div>
            <?php endif; ?>
            <form class="admin-service-vendor-form" method="post" action="/api/admin-layanan.php?action=vendor-simpan" data-ajax>
                <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                <section class="admin-service-card">
                    <div class="admin-service-card__heading"><h2>Ketentuan Penggunaan Vendor Luar</h2><p>Ketentuan berikut berlaku lintas ruangan setelah disimpan.</p></div>
                    <fieldset class="admin-service-choice-group admin-service-choice-group--horizontal">
                        <legend>Kebijakan Izin Vendor Luar</legend>
                        <label class="admin-service-choice"><input type="radio" name="diizinkan" value="1"<?= $vendorDiizinkanDiatur && $pengaturan['vendor_allowed'] === '1' ? ' checked' : '' ?> required><span>Diizinkan dengan Syarat</span></label>
                        <label class="admin-service-choice"><input type="radio" name="diizinkan" value="0"<?= $vendorDiizinkanDiatur && $pengaturan['vendor_allowed'] === '0' ? ' checked' : '' ?>><span>Tidak Diizinkan</span></label>
                    </fieldset>
                    <div class="admin-service-fields admin-service-fields--two">
                        <label class="admin-service-field"><span>Jam Loading Masuk <small>Opsional</small></span><input type="text" name="jam_loading" maxlength="80" value="<?= e((string) ($pengaturan['vendor_loading_hours'] ?? '')) ?>" placeholder="Contoh: sesuai konfirmasi pengelola"></label>
                        <label class="admin-service-field"><span>Jam Bongkar Muat <small>Opsional</small></span><input type="text" name="jam_bongkar" maxlength="80" value="<?= e((string) ($pengaturan['vendor_unloading_hours'] ?? '')) ?>" placeholder="Masukkan jam yang ditetapkan pengelola"></label>
                        <label class="admin-service-field admin-service-field--wide"><span>Syarat &amp; Ketentuan Operasional Vendor</span><textarea name="ketentuan" rows="5" maxlength="3000" placeholder="Tuliskan aturan akses, keamanan, kebersihan, dan penggunaan vendor..."><?= e((string) ($pengaturan['vendor_terms'] ?? '')) ?></textarea></label>
                    </div>
                </section>
                <section class="admin-service-card">
                    <div class="admin-service-card__heading"><h2>Pengaturan Corkage Fee</h2><p>Satu tarif global per acara. Jika belum ditetapkan, Admin meninjau biayanya saat pemesanan.</p></div>
                    <label class="admin-service-field"><span>Corkage Fee (Rp / acara) <small>Opsional</small></span><input type="number" name="corkage_fee" min="0" max="9999999999" step="1" value="<?= e((string) ($pengaturan['vendor_corkage_fee'] ?? '')) ?>" placeholder="Belum ditetapkan"></label>
                    <p class="admin-service-hint">Deposit keamanan tidak dikelola pada fitur ini. Jasa vendor luar tetap dibayar langsung oleh penyewa kepada vendor.</p>
                </section>
                <div class="admin-service-form-actions">
                    <div data-form-alert class="alert" role="alert" hidden></div>
                    <a class="btn btn--quiet" href="<?= e(url('admin-layanan', ['jenis' => 'konsumsi'])) ?>">Batalkan</a>
                    <button class="btn btn--primary" type="submit">Simpan Ketentuan</button>
                </div>
            </form>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
