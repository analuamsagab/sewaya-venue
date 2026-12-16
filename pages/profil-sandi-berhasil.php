<?php
declare(strict_types=1);

auth_require();
if (empty($_SESSION['profil_sandi_berhasil'])) {
    redirect('profil');
}
unset($_SESSION['profil_sandi_berhasil']);
$user = auth_user();
$kembali = match ((string) ($user['role'] ?? '')) {
    'Superadmin' => 'superadmin-profil',
    'Admin' => 'admin-profil',
    default => 'profil',
};

halaman_mulai('Kata sandi berhasil diubah', 'page-dashboard page-profile', ['/assets/css/pages/profil.css']);
?>
<div class="app">
    <?= sidebar(($user['role'] ?? '') === 'Superadmin' ? 'superadmin-profil' : 'profil') ?>
    <div class="app__main">
        <?= topbar('Profil pengguna') ?>
        <main class="content profile-content">
            <nav class="profile-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url($kembali)) ?>">Profil pengguna</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Kata sandi berhasil diubah</span>
            </nav>
            <section class="profile-success panel">
                <span class="profile-success__icon"><?= ikon('check', 'icon icon--lg') ?></span>
                <p class="profile-eyebrow">KEAMANAN AKUN</p>
                <h2>Kata sandi berhasil diubah</h2>
                <p>Kata sandi baru untuk akun <strong><?= e((string) ($user['email'] ?? '')) ?></strong> sudah aktif dan siap digunakan.</p>
                <dl>
                    <div><dt>Nama akun</dt><dd><?= e((string) ($user['nama_lengkap'] ?? '')) ?></dd></div>
                    <div><dt>Status keamanan</dt><dd><span><?= ikon('badge-check', 'icon icon--sm') ?> Diperbarui baru saja</span></dd></div>
                </dl>
                <a class="btn btn--primary" href="<?= e(url($kembali)) ?>">Kembali ke profil pengguna</a>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
