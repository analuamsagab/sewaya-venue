<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$pdo = db();
$superadmin = has_role('Superadmin');
$judulHalaman = $superadmin ? 'Activity Log Sistem' : 'Activity Log Admin';
$leadHalaman = $superadmin
    ? 'Pantau aktivitas Superadmin, Admin, pengguna, dan perubahan otomatis oleh Sistem.'
    : 'Pantau aktivitas Admin, pencatatan pembayaran, dan perubahan otomatis oleh Sistem.';
$cari = is_string($_GET['cari'] ?? null) ? mb_substr(trim((string) $_GET['cari']), 0, 100) : '';
$aktor = is_string($_GET['aktor'] ?? null) ? (string) $_GET['aktor'] : '';
if (!in_array($aktor, ['', 'Admin', 'Superadmin', 'Sistem', 'User'], true)) {
    $aktor = '';
}
$jumlahAktivitas = admin_evaluasi_aktivitas_total($pdo, $cari, $aktor);
$pagination = pagination_state($jumlahAktivitas);
$aktivitas = admin_evaluasi_aktivitas($pdo, $cari, $aktor, $pagination['batas'], $pagination['offset']);

halaman_mulai(
    $judulHalaman,
    'page-dashboard page-admin-evaluasi',
    [
        '/assets/css/pages/dashboard.css',
        '/assets/css/pages/pemesanan.css',
        '/assets/css/pages/pelaporan.css',
        '/assets/css/pages/admin-pemesanan.css',
        '/assets/css/pages/admin-evaluasi.css',
    ]
);
?>
<div class="app">
    <?= sidebar('admin-activity') ?>
    <div class="app__main">
        <?= topbar($judulHalaman) ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('dashboard')) ?>">Dashboard</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page"><?= e($judulHalaman) ?></span>
            </nav>

            <div class="admin-page-head">
                <div>
                    <p class="content__date">JEJAK AKTIVITAS</p>
                    <h1 class="admin-page-head__title"><?= e($judulHalaman) ?></h1>
                    <p class="content__lead"><?= e($leadHalaman) ?></p>
                </div>
            </div>

            <?= flash_render() ?>

            <section class="eval-panel eval-activity-panel">
                <form class="eval-activity-toolbar" method="get" action="/">
                    <input type="hidden" name="page" value="admin-activity">
                    <label class="eval-activity-search" for="activity-search">
                        <?= ikon('search', 'icon icon--sm') ?>
                        <input id="activity-search" name="cari" type="search" maxlength="100" value="<?= e($cari) ?>" placeholder="Cari nama, aktivitas, atau kode pemesanan…">
                    </label>
                    <label for="activity-actor" class="muted" style="font-size:var(--text-xs);font-weight:600;">Pelaku</label>
                    <select class="eval-activity-filter" id="activity-actor" name="aktor">
                        <option value="" <?= $aktor === '' ? 'selected' : '' ?>>Semua Pelaku</option>
                        <option value="Admin" <?= $aktor === 'Admin' ? 'selected' : '' ?>>Admin</option>
                        <?php if ($superadmin): ?><option value="Superadmin" <?= $aktor === 'Superadmin' ? 'selected' : '' ?>>Superadmin</option><?php endif; ?>
                        <option value="Sistem" <?= $aktor === 'Sistem' ? 'selected' : '' ?>>Sistem</option>
                        <option value="User" <?= $aktor === 'User' ? 'selected' : '' ?>>User</option>
                    </select>
                    <button class="btn btn--quiet btn--sm" type="submit">Terapkan</button>
                    <span class="eval-activity-count">Total <?= $jumlahAktivitas ?> catatan</span>
                </form>

                <?php if ($aktivitas === []): ?>
                    <div class="eval-empty">Tidak ada aktivitas yang cocok dengan pencarian.</div>
                <?php else: ?>
                    <div class="eval-activity-head" aria-hidden="true">
                        <span>Waktu Aktivitas</span>
                        <span>Nama / Pelaku</span>
                        <span>Jenis Aktivitas</span>
                        <span>Detail Perubahan Data</span>
                    </div>
                    <div class="eval-activity-list">
                        <?php foreach ($aktivitas as $baris): ?>
                            <?php
                            $peran = (string) $baris['peran'];
                            $kelasPeran = $peran === 'Sistem' ? ' eval-role--system' : ($peran === 'User' ? ' eval-role--user' : '');
                            $kode = trim((string) ($baris['kode'] ?? ''));
                            ?>
                            <article class="eval-activity-item">
                                <div class="eval-activity-time">
                                    <?= e(tanggal_singkat((string) $baris['waktu'])) ?>
                                    <small><?= e(date('H:i:s', strtotime((string) $baris['waktu']))) ?> WIB</small>
                                </div>
                                <div class="eval-activity-actor">
                                    <strong><?= e((string) $baris['aktor']) ?></strong>
                                    <span class="eval-role<?= $kelasPeran ?>"><?= e($peran === 'Sistem' ? 'Aksi Otomatis' : $peran) ?></span>
                                </div>
                                <div class="eval-activity-type"><?= e((string) $baris['jenis']) ?></div>
                                <div class="eval-activity-detail">
                                    <?php if ($kode !== ''): ?><strong><?= e($kode) ?></strong><?php endif; ?>
                                    <?php if ($baris['status_baru'] !== null): ?>
                                        <div class="eval-activity-transition">
                                            <?php if ($baris['status_lama'] !== null): ?>
                                                <span><?= e((string) $baris['status_lama']) ?></span>
                                                <span aria-hidden="true">→</span>
                                            <?php endif; ?>
                                            <strong><?= e((string) $baris['status_baru']) ?></strong>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (($baris['catatan'] ?? '') !== ''): ?>
                                        <p class="eval-activity-note"><?= e((string) $baris['catatan']) ?></p>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                    <?= pagination_render($pagination, 'admin-activity', [
                        'cari' => $cari === '' ? null : $cari,
                        'aktor' => $aktor === '' ? null : $aktor,
                    ]) ?>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
