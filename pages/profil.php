<?php
declare(strict_types=1);

auth_require();
$user = auth_user();
if (($user['role'] ?? '') === 'Superadmin') {
    redirect('superadmin-profil');
}
if (($user['role'] ?? '') === 'Admin') {
    redirect('admin-profil');
}
$profil = profil_ambil(db(), (int) $user['id_user']);
if ($profil === null) {
    auth_logout();
    redirect('login');
}
$user = array_merge($user, $profil);
$khususUser = ($user['role'] ?? '') === 'User';
$foto = profil_foto_url($user['foto_profil'] ?? null);
$halamanKembali = 'dashboard';

halaman_mulai('Profil pengguna', 'page-dashboard page-profile', ['/assets/css/pages/profil.css']);
?>
<div class="app">
    <?= sidebar('profil') ?>
    <div class="app__main">
        <?= topbar('Profil pengguna') ?>
        <main class="content profile-content">
            <nav class="profile-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url($halamanKembali)) ?>">Kembali</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Profil pengguna</span>
            </nav>

            <?= flash_render() ?>

            <section class="profile-hero panel">
                <?= avatar_profil($user, 'profile-hero__avatar') ?>
                <div class="profile-hero__identity">
                    <div class="profile-hero__title">
                        <h2><?= e((string) $profil['nama_lengkap']) ?></h2>
                        <span class="profile-status"><?= ikon('check', 'icon icon--sm') ?> Akun aktif</span>
                    </div>
                    <p><?= e((string) $profil['email']) ?> <span aria-hidden="true">·</span> Akun <?= e((string) $user['role']) ?></p>
                </div>
                <?php if ($khususUser): ?>
                    <button class="btn <?= $foto === null ? 'btn--primary' : 'btn--ghost' ?> profile-hero__photo"
                            type="button" data-open-photo-dialog>
                        <?= ikon('camera', 'icon icon--sm') ?> <?= $foto === null ? 'Tambah foto profil' : 'Ubah foto profil' ?>
                    </button>
                <?php endif; ?>
            </section>

            <?php if ($khususUser && $foto === null): ?>
                <p class="profile-photo-note">Foto profil bersifat opsional. Anda tetap dapat menggunakan semua fitur tanpa foto.</p>
            <?php endif; ?>

            <div class="profile-columns">
                <section class="profile-section" aria-labelledby="profile-info-title">
                    <div class="profile-section__heading">
                        <div>
                            <p class="profile-eyebrow">AKUN ANDA</p>
                            <h2 id="profile-info-title">Informasi akun</h2>
                        </div>
                    </div>
                    <dl class="profile-info-card panel">
                        <div class="profile-info-row">
                            <span class="profile-info-row__icon"><?= ikon('user-round', 'icon') ?></span>
                            <div><dt>Nama lengkap</dt><dd><?= e((string) $profil['nama_lengkap']) ?></dd></div>
                        </div>
                        <div class="profile-info-row">
                            <span class="profile-info-row__icon"><?= ikon('mail', 'icon') ?></span>
                            <div><dt>Email</dt><dd><?= e((string) $profil['email']) ?></dd></div>
                        </div>
                        <div class="profile-info-row">
                            <span class="profile-info-row__icon"><?= ikon('phone', 'icon') ?></span>
                            <div><dt>Nomor telepon</dt><dd><?= e((string) $profil['no_telp']) ?></dd></div>
                        </div>
                    </dl>
                </section>

                <section class="profile-section" aria-labelledby="profile-security-title">
                    <div class="profile-section__heading">
                        <div>
                            <p class="profile-eyebrow">PENGATURAN</p>
                            <h2 id="profile-security-title">Pengaturan &amp; keamanan</h2>
                        </div>
                    </div>
                    <div class="profile-settings">
                        <a class="profile-setting-card panel" href="<?= e(url('profil-informasi')) ?>">
                            <span class="profile-setting-card__icon"><?= ikon('pencil', 'icon') ?></span>
                            <span class="profile-setting-card__copy"><strong>Ubah informasi akun</strong><small>Perbarui nama, email, dan nomor telepon</small></span>
                            <?= ikon('chevron-right', 'icon icon--sm profile-setting-card__arrow') ?>
                        </a>
                        <a class="profile-setting-card panel" href="<?= e(url('profil-sandi')) ?>">
                            <span class="profile-setting-card__icon"><?= ikon('lock', 'icon') ?></span>
                            <span class="profile-setting-card__copy"><strong>Ubah kata sandi</strong><small>Ganti kata sandi untuk keamanan akun</small></span>
                            <?= ikon('chevron-right', 'icon icon--sm profile-setting-card__arrow') ?>
                        </a>
                        <section class="profile-setting-card profile-setting-card--session panel" aria-label="Sesi akun">
                            <span class="profile-setting-card__copy"><strong>Sesi akun</strong><small>Keluar dari perangkat ini</small></span>
                            <button class="btn btn--ghost profile-logout-button" type="button" data-open-logout-dialog>
                                <?= ikon('log-out', 'icon icon--sm') ?> Keluar
                            </button>
                        </section>
                    </div>
                </section>
            </div>
        </main>
    </div>
</div>
<?php if ($khususUser): ?>
    <?= dialog_foto_profil($user) ?>
<?php endif; ?>
<?php halaman_selesai(); ?>
