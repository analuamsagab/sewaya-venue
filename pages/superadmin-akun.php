<?php
declare(strict_types=1);

if (!has_role('Superadmin')) {
    http_response_code(403);
    exit('Halaman ini hanya tersedia untuk Superadmin.');
}

header('Cache-Control: no-store, private');
$pdo = db();
$ringkasan = superadmin_ringkasan_akun($pdo);
$daftarRole = superadmin_daftar_role($pdo);

$cari = is_string($_GET['cari'] ?? null) ? mb_substr(trim((string) $_GET['cari']), 0, 100) : '';
$idRole = is_string($_GET['role'] ?? null) ? pemesanan_integer($_GET['role']) : false;
$idRole = $idRole === false ? 0 : (int) $idRole;
$status = is_string($_GET['status'] ?? null) ? (string) $_GET['status'] : '';
if (!in_array($status, ['', 'aktif', 'nonaktif'], true)) {
    $status = '';
}
$jumlahAkun = superadmin_jumlah_akun($pdo, $cari, $idRole, $status);
$pagination = pagination_state($jumlahAkun);
$daftarAkun = superadmin_daftar_akun(
    $pdo,
    $cari,
    $idRole,
    $status,
    $pagination['batas'],
    $pagination['offset']
);

halaman_mulai(
    'Pengelolaan Akun',
    'page-dashboard page-admin-evaluasi page-superadmin',
    [
        '/assets/css/pages/dashboard.css',
        '/assets/css/pages/pemesanan.css',
        '/assets/css/pages/pelaporan.css',
        '/assets/css/pages/admin-pemesanan.css',
        '/assets/css/pages/admin-evaluasi.css',
        '/assets/css/pages/superadmin.css',
    ]
);
?>
<div class="app">
    <?= sidebar('superadmin-akun') ?>
    <div class="app__main">
        <?= topbar('Pengelolaan Akun') ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('dashboard')) ?>">Dashboard</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Pengelolaan Akun</span>
            </nav>

            <div class="admin-page-head">
                <div>
                    <p class="content__date">AKSES &amp; KEWENANGAN</p>
                    <h1 class="admin-page-head__title">Pengelolaan Akun</h1>
                    <p class="content__lead">Kelola akun User dan Admin, atur role, serta tentukan hak akses setiap role.</p>
                </div>
                <a class="btn btn--primary" href="<?= e(url('superadmin-akun-form')) ?>">
                    <?= ikon('user-plus', 'icon icon--sm') ?> Tambah Akun
                </a>
            </div>

            <?= flash_render() ?>

            <section class="eval-cards sa-account-cards" aria-label="Ringkasan akun">
                <article class="eval-card">
                    <span>Akun Pengguna</span>
                    <strong><?= (int) $ringkasan['user'] ?></strong>
                    <small>Akun dengan role User</small>
                </article>
                <article class="eval-card">
                    <span>Akun Admin</span>
                    <strong><?= (int) $ringkasan['admin'] ?></strong>
                    <small>Akun dengan role Admin</small>
                </article>
                <article class="eval-card eval-card--success">
                    <span>Akun Aktif</span>
                    <strong><?= (int) $ringkasan['aktif'] ?></strong>
                    <small>+<?= (int) $ringkasan['baru_bulan_ini'] ?> pendaftar baru bulan ini</small>
                </article>
                <article class="eval-card eval-card--attention">
                    <span>Akun Nonaktif</span>
                    <strong><?= (int) $ringkasan['nonaktif'] ?></strong>
                    <small>Tidak dapat masuk ke aplikasi</small>
                </article>
            </section>

            <aside class="eval-notice">
                <?= ikon('info', 'icon icon--sm') ?>
                <div>
                    <strong>Kebijakan penonaktifan akun</strong>
                    <p>Menonaktifkan akun akan membatalkan seluruh pemesanan berstatus Menunggu atau Disetujui yang belum lunas. Pemesanan yang sudah lunas tetap tersimpan sebagai riwayat.</p>
                </div>
            </aside>

            <section class="eval-panel eval-table-panel">
                <div class="eval-panel__title">
                    <div>
                        <h2>Daftar Akun</h2>
                        <p>Hanya akun User dan Admin yang dapat dikelola dari halaman ini.</p>
                    </div>
                    <span class="report-list-count">Menampilkan <?= count($daftarAkun) ?> dari <?= $jumlahAkun ?> akun</span>
                </div>

                <form class="sa-filter" method="get" action="/">
                    <input type="hidden" name="page" value="superadmin-akun">
                    <label class="eval-activity-search" for="akun-cari">
                        <?= ikon('search', 'icon icon--sm') ?>
                        <input id="akun-cari" name="cari" type="search" maxlength="100" value="<?= e($cari) ?>" placeholder="Cari nama, email, atau nomor telepon…">
                    </label>
                    <select class="eval-activity-filter" name="role" aria-label="Filter role">
                        <option value="">Semua role</option>
                        <?php foreach ($daftarRole as $role): ?>
                            <option value="<?= (int) $role['id_role'] ?>" <?= $idRole === (int) $role['id_role'] ? 'selected' : '' ?>><?= e((string) $role['nama_role']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select class="eval-activity-filter" name="status" aria-label="Filter status">
                        <option value="" <?= $status === '' ? 'selected' : '' ?>>Semua status</option>
                        <option value="aktif" <?= $status === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                        <option value="nonaktif" <?= $status === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                    </select>
                    <button class="btn btn--quiet btn--sm" type="submit">Terapkan</button>
                </form>

                <?php if ($daftarAkun === []): ?>
                    <div class="eval-empty">Tidak ada akun yang cocok dengan pencarian.</div>
                <?php else: ?>
                    <div class="report-table-scroll">
                        <table class="report-table sa-account-table">
                            <thead>
                                <tr>
                                    <th scope="col">Akun</th>
                                    <th scope="col">Role &amp; Hak Akses</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Terakhir Masuk</th>
                                    <th scope="col">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($daftarAkun as $akun): ?>
                                    <?php
                                    $permission = json_decode((string) $akun['permission'], true);
                                    $permission = is_array($permission) ? $permission : [];
                                    $aktif = (string) $akun['status'] === 'aktif';
                                    $roleNama = (string) $akun['nama_role'];
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?= e((string) $akun['nama_lengkap']) ?></strong>
                                            <small><?= e((string) $akun['email']) ?></small>
                                            <small><?= e(superadmin_id_akun((int) $akun['id_user'], $roleNama)) ?> · <?= e((string) $akun['no_telp']) ?></small>
                                        </td>
                                        <td>
                                            <strong><?= e($roleNama) ?></strong>
                                            <small><?= e(superadmin_ringkasan_permission($permission)) ?></small>
                                        </td>
                                        <td>
                                            <span class="report-status <?= $aktif ? 'is-complete' : 'is-waiting' ?>"><?= $aktif ? 'Aktif' : 'Nonaktif' ?></span>
                                            <?php if (!$aktif && !empty($akun['deactivated_at'])): ?>
                                                <small>Sejak <?= e(tanggal_singkat((string) $akun['deactivated_at'])) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($akun['last_login_at'])): ?>
                                                <strong><?= e(admin_evaluasi_waktu((string) $akun['last_login_at'])) ?></strong>
                                            <?php else: ?>
                                                <span class="muted">Belum pernah masuk</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="sa-row-actions">
                                                <a class="btn btn--quiet btn--sm" href="<?= e(url('superadmin-akun-form', ['id' => (int) $akun['id_user']])) ?>">Ubah</a>
                                                <a class="btn btn--quiet btn--sm" href="<?= e(url('superadmin-akun-akses', ['id' => (int) $akun['id_user']])) ?>">Hak Akses</a>
                                                <form method="post" action="<?= e(api_superadmin_akun('status')) ?>" data-ajax data-confirm="<?= $aktif ? 'Nonaktifkan akun ini? Pemesanan yang belum lunas akan dibatalkan.' : 'Aktifkan kembali akun ini?' ?>">
                                                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="id_user" value="<?= (int) $akun['id_user'] ?>">
                                                    <input type="hidden" name="status" value="<?= $aktif ? 'nonaktif' : 'aktif' ?>">
                                                    <button class="btn <?= $aktif ? 'btn--ghost' : 'btn--primary' ?> btn--sm" type="submit"><?= $aktif ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <?= pagination_render($pagination, 'superadmin-akun', [
                    'cari' => $cari === '' ? null : $cari,
                    'role' => $idRole > 0 ? $idRole : null,
                    'status' => $status === '' ? null : $status,
                ]) ?>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
