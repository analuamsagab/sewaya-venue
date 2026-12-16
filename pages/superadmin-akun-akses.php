<?php
declare(strict_types=1);

if (!has_role('Superadmin')) {
    http_response_code(403);
    exit('Halaman ini hanya tersedia untuk Superadmin.');
}

header('Cache-Control: no-store, private');
$pdo = db();

$idUser = is_string($_GET['id'] ?? null) ? pemesanan_integer($_GET['id']) : false;
$idRole = is_string($_GET['role'] ?? null) ? pemesanan_integer($_GET['role']) : false;
$akun = null;
if ($idUser !== false && $idUser !== null) {
    $akun = superadmin_ambil_akun($pdo, (int) $idUser);
    if ($akun === null) {
        http_response_code(404);
        require APP_ROOT . '/pages/404.php';
        exit;
    }
    $idRole = (int) $akun['id_role'];
} elseif ($idRole === false) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

$role = null;
foreach (superadmin_daftar_role($pdo) as $baris) {
    if ((int) $baris['id_role'] === (int) $idRole) {
        $role = $baris;
        break;
    }
}
if ($role === null) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

$permission = json_decode((string) $role['permission'], true);
$permission = is_array($permission) ? $permission : [];
$katalog = superadmin_katalog_permission();
$grup = [];
foreach ($katalog as $kunci => $info) {
    $grup[$info['grup']][$kunci] = $info['label'];
}

halaman_mulai(
    'Hak Akses Role',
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
        <?= topbar('Hak Akses') ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('superadmin-akun')) ?>">Pengelolaan Akun</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Hak Akses</span>
            </nav>

            <div class="admin-page-head">
                <div>
                    <p class="content__date">KEWENANGAN ROLE</p>
                    <h1 class="admin-page-head__title">Hak Akses <?= e((string) $role['nama_role']) ?></h1>
                    <p class="content__lead">
                        <?php if ($akun !== null): ?>
                            Mengatur hak akses untuk <?= e((string) $akun['nama_lengkap']) ?> (<?= e((string) $role['nama_role']) ?>).
                        <?php else: ?>
                            Mengatur hak akses seluruh akun dengan role <?= e((string) $role['nama_role']) ?>.
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <?= flash_render() ?>

            <aside class="eval-notice">
                <?= ikon('info', 'icon icon--sm') ?>
                <div>
                    <strong>Hak akses tersimpan pada role</strong>
                    <p>Daftar ini menjadi acuan kewenangan role <?= e((string) $role['nama_role']) ?> dan berlaku untuk semua akun dengan role tersebut. Pembatasan menu dan aksi utama tetap mengikuti role akun. Superadmin selalu memiliki akses penuh.</p>
                </div>
            </aside>

            <form class="sa-access-form" method="post" action="<?= e(api_superadmin_akun('akses')) ?>" data-ajax>
                <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id_role" value="<?= (int) $role['id_role'] ?>">

                <?php foreach ($grup as $namaGrup => $daftar): ?>
                    <section class="eval-panel sa-access-group">
                        <div class="eval-panel__title">
                            <div>
                                <h2><?= e((string) $namaGrup) ?></h2>
                                <p>Pilih kewenangan yang dimiliki role ini.</p>
                            </div>
                        </div>
                        <div class="sa-access-list">
                            <?php foreach ($daftar as $kunci => $label): ?>
                                <label class="sa-access-item">
                                    <input type="checkbox" name="permission_<?= e($kunci) ?>" value="1" <?= in_array($kunci, $permission, true) ? 'checked' : '' ?>>
                                    <span>
                                        <strong><?= e($label) ?></strong>
                                        <small><?= e($kunci) ?></small>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>

                <div class="admin-service-form-actions">
                    <div data-form-alert class="alert" role="alert" hidden></div>
                    <a class="btn btn--quiet" href="<?= e(url('superadmin-akun', $akun !== null ? ['cari' => (string) $akun['email']] : [])) ?>">Batalkan</a>
                    <button class="btn btn--primary" type="submit">Simpan Hak Akses</button>
                </div>
            </form>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
