<?php
declare(strict_types=1);

if (!has_role('Superadmin')) {
    http_response_code(403);
    exit('Halaman ini hanya tersedia untuk Superadmin.');
}

header('Cache-Control: no-store, private');
$pdo = db();
$idUser = null;
if (is_string($_GET['id'] ?? null)) {
    $idUser = pemesanan_integer($_GET['id']);
    if ($idUser === false) {
        http_response_code(404);
        require APP_ROOT . '/pages/404.php';
        exit;
    }
}
$akun = $idUser === null ? null : superadmin_ambil_akun($pdo, (int) $idUser);
if ($idUser !== null && $akun === null) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
$daftarRole = superadmin_daftar_role($pdo);
$judul = $akun === null ? 'Tambah Akun' : 'Ubah Akun';

halaman_mulai(
    $judul,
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
    <?= sidebar('superadmin-akun') ?>
    <div class="app__main">
        <?= topbar($judul) ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('superadmin-akun')) ?>">Pengelolaan Akun</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page"><?= e($judul) ?></span>
            </nav>

            <div class="admin-page-head">
                <div>
                    <p class="content__date">DATA AKUN</p>
                    <h1 class="admin-page-head__title"><?= e($judul) ?></h1>
                    <p class="content__lead"><?= $akun === null ? 'Buat akun User atau Admin baru beserta kata sandi awalnya.' : 'Perbarui informasi akun, role, atau atur ulang kata sandi.' ?></p>
                </div>
            </div>

            <?= flash_render() ?>

            <form class="sa-config-form" method="post" action="<?= e(api_superadmin_akun('simpan')) ?>" data-ajax novalidate>
                <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                <?php if ($akun !== null): ?><input type="hidden" name="id_user" value="<?= (int) $akun['id_user'] ?>"><?php endif; ?>

                <section class="admin-service-card">
                    <div class="admin-service-card__heading">
                        <h2>Informasi Akun</h2>
                        <p>Nama, email, dan nomor telepon harus unik untuk setiap akun.</p>
                    </div>
                    <div class="admin-service-fields admin-service-fields--two">
                        <?= kolom_input([
                            'name' => 'nama_lengkap', 'label' => 'Nama lengkap', 'nilai' => (string) ($akun['nama_lengkap'] ?? ''),
                            'autocomplete' => 'name', 'maks' => 100, 'wajib' => true, 'validasi' => 'nama',
                        ]) ?>
                        <?= kolom_input([
                            'name' => 'email', 'label' => 'Email', 'tipe' => 'email', 'nilai' => (string) ($akun['email'] ?? ''),
                            'autocomplete' => 'email', 'maks' => 100, 'wajib' => true, 'validasi' => 'email',
                        ]) ?>
                        <?= kolom_input([
                            'name' => 'no_telp', 'label' => 'Nomor telepon', 'tipe' => 'tel', 'nilai' => (string) ($akun['no_telp'] ?? ''),
                            'autocomplete' => 'tel', 'inputmode' => 'tel', 'maks' => 20, 'wajib' => true, 'validasi' => 'telepon',
                        ]) ?>
                        <label class="admin-service-field">
                            <span>Role akun</span>
                            <select name="id_role" required>
                                <?php foreach ($daftarRole as $role): ?>
                                    <option value="<?= (int) $role['id_role'] ?>" <?= (int) ($akun['id_role'] ?? 0) === (int) $role['id_role'] ? 'selected' : '' ?>>
                                        <?= e((string) $role['nama_role']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                </section>

                <section class="admin-service-card">
                    <div class="admin-service-card__heading">
                        <h2><?= $akun === null ? 'Kata Sandi Awal' : 'Atur Ulang Kata Sandi' ?></h2>
                        <p><?= $akun === null ? 'Bagikan kata sandi awal kepada pemilik akun melalui kanal yang aman.' : 'Biarkan kosong apabila kata sandi tidak diubah.' ?></p>
                    </div>
                    <div class="admin-service-fields admin-service-fields--two">
                        <?= kolom_input([
                            'name' => 'password', 'label' => 'Kata sandi', 'tipe' => 'password',
                            'autocomplete' => 'new-password', 'min' => 8, 'wajib' => $akun === null,
                            'validasi' => 'sandi', 'toggle_sandi' => true,
                            'hint' => 'Minimal 8 karakter dengan huruf besar, huruf kecil, serta angka atau simbol.',
                        ]) ?>
                        <?= kolom_input([
                            'name' => 'ulangi_password', 'label' => 'Ulangi kata sandi', 'tipe' => 'password',
                            'autocomplete' => 'new-password', 'min' => 8, 'wajib' => $akun === null,
                            'validasi' => 'ulangi', 'toggle_sandi' => true,
                        ]) ?>
                    </div>
                </section>

                <?php if ($akun !== null): ?>
                    <aside class="eval-notice sa-form-notice">
                        <?= ikon('info', 'icon icon--sm') ?>
                        <div>
                            <strong>Status akun: <?= (string) $akun['status'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?></strong>
                            <p>Status akun diubah dari halaman daftar akun. Menonaktifkan akun juga membatalkan pemesanan yang belum lunas.</p>
                        </div>
                    </aside>
                <?php endif; ?>

                <div class="admin-service-form-actions">
                    <div data-form-alert class="alert" role="alert" hidden></div>
                    <a class="btn btn--quiet" href="<?= e(url('superadmin-akun')) ?>">Batalkan</a>
                    <button class="btn btn--primary" type="submit"><?= $akun === null ? 'Buat Akun' : 'Simpan Perubahan' ?></button>
                </div>
            </form>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
