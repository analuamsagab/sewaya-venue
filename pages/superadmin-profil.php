<?php
declare(strict_types=1);

if (!has_role('Superadmin')) {
    http_response_code(403);
    exit('Halaman ini hanya tersedia untuk Superadmin.');
}
header('Cache-Control: no-store, private');

$user = auth_user();
$pdo = db();
$profil = profil_ambil($pdo, (int) $user['id_user']);
if ($profil === null) {
    auth_logout();
    redirect('login');
}
$user = array_merge($user, $profil);
$stmt = $pdo->prepare(
    'SELECT created_at, last_login_at, last_login_ip FROM users WHERE id_user = ? LIMIT 1'
);
$stmt->execute([(int) $user['id_user']]);
$jejak = $stmt->fetch() ?: [];
$loginTerakhir = !empty($jejak['last_login_at'])
    ? admin_evaluasi_waktu((string) $jejak['last_login_at'])
    : 'Belum pernah masuk';
if (!empty($jejak['last_login_ip'])) {
    $loginTerakhir .= ' dari IP ' . (string) $jejak['last_login_ip'];
}

halaman_mulai(
    'Profil Superadmin',
    'page-dashboard page-profile page-admin-evaluasi page-superadmin',
    [
        '/assets/css/pages/dashboard.css',
        '/assets/css/pages/profil.css',
        '/assets/css/pages/admin-evaluasi.css',
        '/assets/css/pages/superadmin.css',
    ]
);
?>
<div class="app">
    <?= sidebar('superadmin-profil') ?>
    <div class="app__main">
        <?= topbar('Profil Superadmin') ?>
        <main class="content profile-content">
            <nav class="profile-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('dashboard')) ?>">Dashboard</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Profil Superadmin</span>
            </nav>

            <div class="admin-page-head">
                <div>
                    <p class="content__date">AKUN SUPERADMIN</p>
                    <h1 class="admin-page-head__title">Profil &amp; Keamanan Superadmin</h1>
                    <p class="content__lead">Kelola informasi akun utama Anda, perbarui kata sandi, atau akhiri sesi akses Superadmin.</p>
                </div>
            </div>

            <?= flash_render() ?>

            <section class="eval-profile-hero">
                <?= avatar_profil($user, 'profile-hero__avatar') ?>
                <div class="eval-profile-hero__main">
                    <div class="eval-profile-hero__name">
                        <h2><?= e((string) $user['nama_lengkap']) ?></h2>
                        <span class="eval-tag">Superadmin Utama</span>
                    </div>
                    <p><?= e((string) $user['email']) ?> · <?= e(superadmin_id_akun((int) $user['id_user'], 'Superadmin')) ?></p>
                    <p>Login terakhir: <?= e($loginTerakhir) ?></p>
                </div>
                <button class="btn btn--ghost" type="button" data-open-logout-dialog>
                    <?= ikon('log-out', 'icon icon--sm') ?> Logout
                </button>
            </section>

            <div class="eval-profile-grid">
                <form class="profile-form panel" method="post" action="<?= e(api_profil('informasi')) ?>" data-ajax novalidate>
                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                    <h2>Ubah Informasi Akun</h2>
                    <div class="profile-form__fields">
                        <?= kolom_input([
                            'name' => 'nama_lengkap', 'label' => 'Nama Lengkap', 'nilai' => (string) $profil['nama_lengkap'],
                            'autocomplete' => 'name', 'maks' => 100, 'wajib' => true, 'validasi' => 'nama',
                        ]) ?>
                        <?= kolom_input([
                            'name' => 'email', 'label' => 'Email Superadmin', 'tipe' => 'email', 'nilai' => (string) $profil['email'],
                            'autocomplete' => 'email', 'maks' => 100, 'wajib' => true, 'validasi' => 'email',
                        ]) ?>
                        <?= kolom_input([
                            'name' => 'no_telp', 'label' => 'Nomor Telepon', 'tipe' => 'tel', 'nilai' => (string) $profil['no_telp'],
                            'autocomplete' => 'tel', 'inputmode' => 'tel', 'maks' => 20, 'wajib' => true, 'validasi' => 'telepon',
                        ]) ?>
                    </div>
                    <div class="profile-form__footer">
                        <div class="profile-form__alert" data-form-alert role="alert" hidden></div>
                        <div class="profile-form__actions">
                            <button class="btn btn--primary" type="submit">Simpan Informasi Akun</button>
                        </div>
                    </div>
                </form>

                <form class="profile-form panel" method="post" action="<?= e(api_profil('sandi')) ?>" data-ajax novalidate>
                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                    <h2>Ubah Password</h2>
                    <div class="profile-form__fields">
                        <?= kolom_input([
                            'name' => 'password_lama', 'label' => 'Password Saat Ini', 'tipe' => 'password',
                            'autocomplete' => 'current-password', 'wajib' => true, 'toggle_sandi' => true,
                        ]) ?>
                        <?= kolom_input([
                            'name' => 'password_baru', 'label' => 'Password Baru', 'tipe' => 'password',
                            'placeholder' => 'Minimal 8 karakter', 'autocomplete' => 'new-password', 'min' => 8,
                            'wajib' => true, 'validasi' => 'sandi', 'toggle_sandi' => true,
                        ]) ?>
                        <?= kolom_input([
                            'name' => 'ulangi_password', 'label' => 'Konfirmasi Password Baru', 'tipe' => 'password',
                            'autocomplete' => 'new-password', 'min' => 8, 'wajib' => true, 'validasi' => 'ulangi',
                            'toggle_sandi' => true,
                        ]) ?>
                        <p class="eval-profile-note">Gunakan minimal 8 karakter dengan huruf besar, huruf kecil, serta angka atau simbol.</p>
                    </div>
                    <div class="profile-form__footer">
                        <div class="profile-form__alert" data-form-alert role="alert" hidden></div>
                        <div class="profile-form__actions">
                            <button class="btn btn--primary" type="submit">Perbarui Password</button>
                        </div>
                    </div>
                </form>
            </div>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
