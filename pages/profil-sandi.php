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

halaman_mulai('Ubah kata sandi', 'page-dashboard page-profile', ['/assets/css/pages/profil.css']);
?>
<div class="app">
    <?= sidebar('profil') ?>
    <div class="app__main">
        <?= topbar('Profil pengguna') ?>
        <main class="content profile-content profile-content--form">
            <nav class="profile-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('profil')) ?>">Profil pengguna</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Ubah kata sandi</span>
            </nav>

            <header class="profile-page-heading">
                <p class="profile-eyebrow">KEAMANAN AKUN</p>
                <h2>Perbarui kata sandi</h2>
                <p>Gunakan kombinasi huruf besar, huruf kecil, dan angka atau simbol untuk menjaga keamanan akun Anda.</p>
            </header>

            <form class="profile-form panel profile-password-form" method="post" action="<?= e(api_profil('sandi')) ?>" data-ajax novalidate>
                <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                <?= kolom_input([
                    'name' => 'password_lama', 'label' => 'Kata sandi saat ini', 'tipe' => 'password',
                    'autocomplete' => 'current-password', 'wajib' => true, 'toggle_sandi' => true,
                ]) ?>
                <?= kolom_input([
                    'name' => 'password_baru', 'label' => 'Kata sandi baru', 'tipe' => 'password',
                    'placeholder' => 'Minimal 8 karakter', 'autocomplete' => 'new-password', 'min' => 8,
                    'wajib' => true, 'validasi' => 'sandi', 'toggle_sandi' => true,
                ]) ?>
                <?= meter_sandi('password_baru') ?>
                <ul class="profile-password-rules" aria-label="Persyaratan kata sandi">
                    <li><?= ikon('check', 'icon icon--sm') ?> Minimal 8 karakter</li>
                    <li><?= ikon('check', 'icon icon--sm') ?> Huruf besar dan kecil</li>
                    <li><?= ikon('check', 'icon icon--sm') ?> Angka atau simbol</li>
                    <li><?= ikon('check', 'icon icon--sm') ?> Maksimal 72 byte</li>
                </ul>
                <?= kolom_input([
                    'name' => 'ulangi_password', 'label' => 'Konfirmasi kata sandi baru', 'tipe' => 'password',
                    'autocomplete' => 'new-password', 'min' => 8, 'wajib' => true, 'validasi' => 'ulangi',
                    'toggle_sandi' => true,
                ]) ?>
                <div class="profile-form__footer">
                    <div class="profile-form__alert" data-form-alert role="alert" hidden></div>
                    <div class="profile-form__actions">
                        <a class="btn btn--ghost" href="<?= e(url('profil')) ?>">Batal</a>
                        <button class="btn btn--primary" type="submit">Perbarui kata sandi</button>
                    </div>
                </div>
            </form>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
