<?php
declare(strict_types=1);

if (!has_role('Superadmin')) {
    http_response_code(403);
    exit('Halaman ini hanya tersedia untuk Superadmin.');
}
header('Cache-Control: no-store, private');

$pdo = db();
$ringkasanBackup = $pdo->query(
    'SELECT COUNT(*) AS total, COALESCE(SUM(ukuran), 0) AS total_ukuran FROM `backup`'
)->fetch() ?: [];
$totalBackup = (int) ($ringkasanBackup['total'] ?? 0);
$totalUkuran = (int) ($ringkasanBackup['total_ukuran'] ?? 0);
$terakhir = $pdo->query(
    'SELECT nama_file, created_at FROM `backup`
     ORDER BY created_at DESC, id_backup DESC LIMIT 1'
)->fetch() ?: null;
$terakhirPulih = $pdo->query(
    'SELECT b.dipulihkan_at, p.nama_lengkap AS nama_pemulih
     FROM `backup` b
     LEFT JOIN users p ON p.id_user = b.dipulihkan_oleh
     WHERE b.dipulihkan_at IS NOT NULL
     ORDER BY b.dipulihkan_at DESC, b.id_backup DESC LIMIT 1'
)->fetch() ?: null;
$pagination = pagination_state($totalBackup);
$riwayat = superadmin_riwayat_backup($pdo, $pagination['batas'], $pagination['offset']);

halaman_mulai(
    'Backup & Recovery',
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
    <?= sidebar('superadmin-backup') ?>
    <div class="app__main">
        <?= topbar('Backup & Recovery') ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('dashboard')) ?>">Dashboard</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Backup &amp; Recovery</span>
            </nav>

            <div class="admin-page-head">
                <div>
                    <p class="content__date">PERLINDUNGAN DATA</p>
                    <h1 class="admin-page-head__title">Backup &amp; Recovery</h1>
                    <p class="content__lead">Buat cadangan basis data, unduh berkas, dan pulihkan data ketika diperlukan.</p>
                </div>
                <form method="post" action="<?= e(api_superadmin_backup('buat')) ?>" data-ajax data-confirm="Buat backup baru sekarang? Proses ini dapat memakan waktu beberapa saat.">
                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                    <button class="btn btn--primary" type="submit"><?= ikon('database', 'icon icon--sm') ?> Buat Backup</button>
                </form>
            </div>

            <?= flash_render() ?>

            <section class="eval-cards sa-backup-cards" aria-label="Ringkasan backup">
                <article class="eval-card">
                    <span>Total Backup</span>
                    <strong><?= $totalBackup ?></strong>
                    <small>Berkas cadangan tersimpan</small>
                </article>
                <article class="eval-card">
                    <span>Ruang Terpakai</span>
                    <strong><?= e(superadmin_format_ukuran($totalUkuran)) ?></strong>
                    <small>Terhitung dari ukuran berkas terkompresi</small>
                </article>
                <article class="eval-card eval-card--success">
                    <span>Backup Terakhir</span>
                    <strong><?= $terakhir !== null ? e(tanggal_singkat((string) $terakhir['created_at'])) : '—' ?></strong>
                    <small><?= $terakhir !== null ? e((string) $terakhir['nama_file']) : 'Belum ada backup' ?></small>
                </article>
                <article class="eval-card eval-card--attention">
                    <span>Pemulihan Terakhir</span>
                    <strong><?= $terakhirPulih !== null ? e(tanggal_singkat((string) $terakhirPulih['dipulihkan_at'])) : '—' ?></strong>
                    <small><?= $terakhirPulih !== null ? 'Oleh ' . e((string) ($terakhirPulih['nama_pemulih'] ?? 'Superadmin')) : 'Belum pernah dipulihkan' ?></small>
                </article>
            </section>

            <aside class="eval-notice">
                <?= ikon('shield-check', 'icon icon--sm') ?>
                <div>
                    <strong>Berkas disimpan di luar document root</strong>
                    <p>Setiap backup disimpan sebagai <code>.sql.gz</code> dengan checksum SHA-256. Sebelum pemulihan dijalankan, sistem otomatis membuat backup pengaman agar data saat ini tetap dapat dikembalikan.</p>
                </div>
            </aside>

            <section class="eval-panel eval-table-panel">
                <div class="eval-panel__title">
                    <div>
                        <h2>Riwayat Backup</h2>
                        <p>Riwayat seluruh backup tersimpan. Unduh berkas untuk menyimpan salinan di perangkat lain.</p>
                    </div>
                    <span class="report-list-count"><?= $totalBackup ?> berkas</span>
                </div>

                <?php if ($riwayat === []): ?>
                    <div class="eval-empty">Belum ada backup. Klik “Buat Backup” untuk membuat cadangan pertama.</div>
                <?php else: ?>
                    <div class="report-table-scroll">
                        <table class="report-table sa-backup-table">
                            <thead>
                                <tr>
                                    <th scope="col">Berkas</th>
                                    <th scope="col">Jenis</th>
                                    <th scope="col">Ukuran</th>
                                    <th scope="col">Dibuat</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($riwayat as $backup): ?>
                                    <?php
                                    $dipulihkan = !empty($backup['dipulihkan_at']);
                                    $namaFile = (string) $backup['nama_file'];
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($namaFile) ?></strong>
                                            <small>SHA-256: <?= e(substr((string) $backup['checksum_sha256'], 0, 16)) ?>…</small>
                                        </td>
                                        <td><span class="eval-tag<?= $backup['jenis'] === 'Pengaman' ? ' eval-tag--found' : '' ?>"><?= e((string) $backup['jenis']) ?></span></td>
                                        <td><?= e(superadmin_format_ukuran((int) $backup['ukuran'])) ?></td>
                                        <td>
                                            <strong><?= e(admin_evaluasi_waktu((string) $backup['created_at'])) ?></strong>
                                            <small>Oleh <?= e((string) ($backup['nama_pembuat'] ?? 'Superadmin')) ?></small>
                                        </td>
                                        <td>
                                            <?php if ($dipulihkan): ?>
                                                <span class="report-status is-complete">Dipulihkan</span>
                                                <small><?= e(tanggal_singkat((string) $backup['dipulihkan_at'])) ?></small>
                                            <?php else: ?>
                                                <span class="report-status is-waiting">Tersimpan</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="sa-row-actions">
                                                <a class="btn btn--quiet btn--sm" href="<?= e('/api/superadmin-backup-unduh.php?id=' . (int) $backup['id_backup']) ?>">Unduh</a>
                                                <details class="sa-restore">
                                                    <summary class="btn btn--ghost btn--sm">Pulihkan</summary>
                                                    <form class="sa-restore__form" method="post" action="<?= e(api_superadmin_backup('pulihkan')) ?>" data-ajax>
                                                        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="id_backup" value="<?= (int) $backup['id_backup'] ?>">
                                                        <p>Data saat ini akan diganti dengan isi backup ini. Ketik <strong>PULIHKAN</strong> untuk melanjutkan.</p>
                                                        <input type="text" name="konfirmasi" required autocomplete="off" placeholder="PULIHKAN">
                                                        <div class="profile-form__alert" data-form-alert role="alert" hidden></div>
                                                        <button class="btn btn--primary btn--sm" type="submit">Pulihkan Data</button>
                                                    </form>
                                                </details>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <?= pagination_render($pagination, 'superadmin-backup') ?>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
