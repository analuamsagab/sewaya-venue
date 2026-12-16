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

halaman_mulai('Ubah informasi akun', 'page-dashboard page-profile', ['/assets/css/pages/profil.css']);
?>
<div class="app">
    <?= sidebar('profil') ?>
    <div class="app__main">
        <?= topbar('Profil pengguna') ?>
        <main class="content profile-content profile-content--form">
            <nav class="profile-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('profil')) ?>">Profil pengguna</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Ubah informasi akun</span>
            </nav>

            <header class="profile-page-heading">
                <p class="profile-eyebrow">INFORMASI AKUN</p>
                <h2>Perbarui data pribadi</h2>
                <p>Pastikan nama, email, dan nomor telepon Anda selalu terbaru untuk kebutuhan akun VELORA.</p>
            </header>

            <?php if ($khususUser): ?>
                <section class="profile-photo-strip panel">
                    <?= avatar_profil($user, 'profile-photo-strip__avatar') ?>
                    <div><strong>Foto profil <span>(opsional)</span></strong><p>JPG atau PNG, maksimal 2 MB.</p></div>
                    <button class="btn btn--ghost btn--sm" type="button" data-open-photo-dialog>
                        <?= $user['foto_profil'] === null ? 'Tambah foto' : 'Kelola foto' ?>
                    </button>
                </section>
            <?php endif; ?>

            <form class="profile-form panel" method="post" action="<?= e(api_profil('informasi')) ?>" data-ajax novalidate>
                <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                <div class="profile-form__fields">
                    <?= kolom_input([
                        'name' => 'nama_lengkap', 'label' => 'Nama lengkap', 'nilai' => (string) $profil['nama_lengkap'],
                        'autocomplete' => 'name', 'maks' => 100, 'wajib' => true, 'validasi' => 'nama',
                        'hint' => 'Nama ini digunakan pada akun dan bukti pemesanan.',
                    ]) ?>
                    <div class="profile-form__row">
                        <?= kolom_input([
                            'name' => 'email', 'label' => 'Email', 'tipe' => 'email', 'nilai' => (string) $profil['email'],
                            'autocomplete' => 'email', 'maks' => 100, 'wajib' => true, 'validasi' => 'email',
                            'hint' => 'Digunakan untuk masuk dan menerima informasi akun.',
                        ]) ?>
                        <?= kolom_input([
                            'name' => 'no_telp', 'label' => 'Nomor telepon', 'tipe' => 'tel', 'nilai' => (string) $profil['no_telp'],
                            'autocomplete' => 'tel', 'inputmode' => 'tel', 'maks' => 20, 'wajib' => true, 'validasi' => 'telepon',
                            'hint' => 'Masukkan nomor aktif, misalnya 08xxxxxxxxxx.',
                        ]) ?>
                    </div>
                </div>
                <div class="profile-form__footer">
                    <div class="profile-form__alert" data-form-alert role="alert" hidden></div>
                    <div class="profile-form__actions">
                        <a class="btn btn--ghost" href="<?= e(url('profil')) ?>">Batal</a>
                        <button class="btn btn--primary" type="submit">Simpan perubahan</button>
                    </div>
                </div>
            </form>
        </main>
    </div>
</div>
<?php if ($khususUser): ?>
    <?= dialog_foto_profil($user) ?>
<?php endif; ?>
<?php halaman_selesai(); ?>
