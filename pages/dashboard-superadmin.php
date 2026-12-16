<?php
declare(strict_types=1);

if (!has_role('Superadmin')) {
    http_response_code(403);
    exit('Dashboard ini hanya tersedia untuk Superadmin.');
}

header('Cache-Control: no-store, private');
$pdo = db();

$akun = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(u.status = 'aktif'), 0) AS aktif,
            COALESCE(SUM(u.status <> 'aktif'), 0) AS nonaktif,
            COALESCE(SUM(r.nama_role = 'User'), 0) AS user,
            COALESCE(SUM(r.nama_role = 'Admin'), 0) AS admin,
            COALESCE(SUM(r.nama_role = 'Superadmin'), 0) AS superadmin
     FROM users u
     JOIN role r ON r.id_role = u.id_role"
)->fetch() ?: [];

$aktivitas7Hari = (int) $pdo->query(
    "SELECT COUNT(*) FROM (
        SELECT created_at FROM booking_status_log WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        UNION ALL
        SELECT created_at FROM booking_payment_status_log WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        UNION ALL
         SELECT created_at FROM laporan_status_log WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
         UNION ALL
         SELECT created_at FROM denda_status_log WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
         UNION ALL
         SELECT checked_in_at FROM booking_ticket WHERE checked_in_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
         UNION ALL
         SELECT email_sent_at FROM booking_ticket WHERE email_status = 'terkirim'
             AND email_sent_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
      ) aktivitas"
)->fetchColumn();

$stmt = $pdo->query(
    "SELECT aktivitas.waktu, aktivitas.aktor, aktivitas.jenis, aktivitas.ringkasan
     FROM (
        SELECT l.created_at AS waktu,
               COALESCE(u.nama_lengkap, l.pelaku, 'Sistem') AS aktor,
               'Pemesanan' AS jenis,
               CONCAT('Pemesanan #', b.kode, ': ', COALESCE(l.status_lama, 'Baru'), ' → ', l.status_baru) AS ringkasan,
               l.id_log AS urutan
        FROM booking_status_log l
        JOIN booking b ON b.id_booking = l.id_booking
        LEFT JOIN users u ON u.id_user = l.id_pelaku
        UNION ALL
        SELECT t.checked_in_at AS waktu,
               COALESCE(u.nama_lengkap, 'Admin') AS aktor,
               'Tiket masuk' AS jenis,
               CONCAT('Check-in tiket pemesanan #', b.kode, ' · ', r.nama) AS ringkasan,
               t.id_ticket AS urutan
        FROM booking_ticket t
        JOIN booking b ON b.id_booking = t.id_booking
        JOIN room r ON r.id_room = b.id_room
        LEFT JOIN users u ON u.id_user = t.checked_in_by
        WHERE t.checked_in_at IS NOT NULL
        UNION ALL
        SELECT t.email_sent_at AS waktu,
               'Sistem' AS aktor,
               'Email tiket' AS jenis,
               CONCAT('Email tiket masuk pemesanan #', b.kode, ' berhasil dikirim') AS ringkasan,
               t.id_ticket AS urutan
        FROM booking_ticket t
        JOIN booking b ON b.id_booking = t.id_booking
        WHERE t.email_status = 'terkirim' AND t.email_sent_at IS NOT NULL
        UNION ALL
        SELECT l.created_at AS waktu,
               COALESCE(u.nama_lengkap, l.pelaku, 'Sistem') AS aktor,
               'Pembayaran' AS jenis,
               CONCAT('Tagihan pemesanan #', b.kode, ': ', COALESCE(l.status_lama, 'Baru'), ' → ', l.status_baru) AS ringkasan,
               l.id_log AS urutan
        FROM booking_payment_status_log l
        JOIN booking_payment p ON p.id_payment = l.id_payment
        JOIN booking b ON b.id_booking = p.id_booking
        LEFT JOIN users u ON u.id_user = l.id_pelaku
        UNION ALL
        SELECT l.created_at AS waktu,
               COALESCE(u.nama_lengkap, l.peran_pelaku, 'Sistem') AS aktor,
               'Laporan' AS jenis,
               CONCAT('Laporan #', r.kode, ': ', COALESCE(l.status_lama, 'Baru'), ' → ', l.status_baru) AS ringkasan,
               l.id_log AS urutan
        FROM laporan_status_log l
        JOIN laporan r ON r.id_laporan = l.id_laporan
        LEFT JOIN users u ON u.id_user = l.id_pelaku
        UNION ALL
        SELECT l.created_at AS waktu,
               COALESCE(u.nama_lengkap, l.peran_pelaku, 'Sistem') AS aktor,
               'Denda' AS jenis,
               CONCAT('Denda #', l.id_denda, ': ', COALESCE(l.status_lama, 'Baru'), ' → ', l.status_baru) AS ringkasan,
               l.id_log AS urutan
        FROM denda_status_log l
        LEFT JOIN users u ON u.id_user = l.id_pelaku
        UNION ALL
        SELECT a.created_at AS waktu,
               a.nama_aktor AS aktor,
               'Administrasi' AS jenis,
               a.aksi AS ringkasan,
               a.id_log AS urutan
        FROM activity_log a
        WHERE a.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
     ) aktivitas
     ORDER BY aktivitas.waktu DESC, aktivitas.urutan DESC
     LIMIT 10"
);
$aktivitasTerbaru = $stmt->fetchAll();
$maintenance = superadmin_maintenance_aktif();
$jumlahBackup = (int) $pdo->query('SELECT COUNT(*) FROM `backup`')->fetchColumn();
$backupTerakhir = $pdo->query(
    'SELECT nama_file, created_at FROM `backup` ORDER BY created_at DESC, id_backup DESC LIMIT 1'
)->fetch() ?: null;
$notifikasi = 0;

halaman_mulai(
    'Dashboard Superadmin',
    'page-dashboard page-role-dashboard page-superadmin-dashboard',
    [
        '/assets/css/pages/dashboard.css',
        '/assets/css/pages/pelaporan.css',
        '/assets/css/pages/admin-pemesanan.css',
        '/assets/css/pages/dashboard-role.css',
        '/assets/css/pages/admin-evaluasi.css',
        '/assets/css/pages/superadmin.css',
    ]
);
?>
<div class="app">
    <?= sidebar('dashboard-superadmin', $notifikasi) ?>
    <div class="app__main">
        <?= topbar('Dashboard Superadmin', $notifikasi) ?>
        <main class="content">
            <div class="role-dashboard-head">
                <div>
                    <p class="content__date"><?= e(tanggal_indonesia(date('Y-m-d'))) ?></p>
                    <h1 class="admin-page-head__title">Ringkasan Sistem &amp; Akun</h1>
                    <p class="content__lead">Pantau distribusi akun, aktivitas operasional terbaru, serta kondisi sistem VELORA.</p>
                </div>
                <a class="btn btn--primary" href="<?= e(url('superadmin-akun')) ?>">
                    <?= ikon('users', 'icon icon--sm') ?> Kelola Akun
                </a>
            </div>

            <section class="role-dashboard-summary" aria-label="Ringkasan akun">
                <div class="role-dashboard-stats role-dashboard-stats--superadmin sa-dashboard-stats">
                    <article class="role-stat">
                        <span>Akun Pengguna (User)</span>
                        <strong><?= (int) ($akun['user'] ?? 0) ?></strong>
                        <small>Penyewa terdaftar</small>
                    </article>
                    <article class="role-stat">
                        <span>Akun Admin</span>
                        <strong><?= (int) ($akun['admin'] ?? 0) ?></strong>
                        <small>Pengelola operasional</small>
                    </article>
                    <article class="role-stat role-stat--roles">
                        <span>Akun Aktif</span>
                        <strong><?= (int) ($akun['aktif'] ?? 0) ?></strong>
                        <small>Dapat masuk ke aplikasi</small>
                    </article>
                    <article class="role-stat role-stat--attention">
                        <span>Akun Nonaktif</span>
                        <strong><?= (int) ($akun['nonaktif'] ?? 0) ?></strong>
                        <small>Tidak dapat masuk</small>
                    </article>
                </div>
            </section>

            <div class="sa-dashboard-grid">
                <section class="admin-booking-panel role-dashboard-panel sa-system-panel" aria-labelledby="system-condition-title">
                    <div class="admin-booking-panel__heading">
                        <div>
                            <h2 id="system-condition-title">Kondisi &amp; Pemeliharaan Sistem</h2>
                            <p>Status layanan dan pencadangan data saat ini.</p>
                        </div>
                        <span class="report-status <?= $maintenance ? 'is-waiting' : 'is-complete' ?>"><?= $maintenance ? 'Pemeliharaan' : 'Normal' ?></span>
                    </div>
                    <ul class="sa-status-list">
                        <li>
                            <span>Mode pemeliharaan</span>
                            <strong><?= $maintenance ? 'Aktif — pemesanan baru ditutup' : 'Nonaktif' ?></strong>
                        </li>
                        <li>
                            <span>Backup terakhir</span>
                            <strong><?= $backupTerakhir !== null ? e(admin_evaluasi_waktu((string) $backupTerakhir['created_at'])) : 'Belum pernah' ?></strong>
                            <small><?= $backupTerakhir !== null ? e((string) $backupTerakhir['nama_file']) : 'Belum ada berkas cadangan' ?></small>
                        </li>
                        <li>
                            <span>Total backup tersimpan</span>
                            <strong><?= $jumlahBackup ?> berkas</strong>
                        </li>
                        <li>
                            <span>Aktivitas 7 hari terakhir</span>
                            <strong><?= $aktivitas7Hari ?> catatan</strong>
                        </li>
                    </ul>
                    <div class="sa-system-panel__actions">
                        <a class="btn btn--quiet btn--sm" href="<?= e(url('superadmin-konfigurasi')) ?>">Atur konfigurasi</a>
                        <a class="btn btn--quiet btn--sm" href="<?= e(url('superadmin-backup')) ?>">Kelola backup</a>
                    </div>
                </section>

                <section class="admin-booking-panel role-dashboard-panel role-superadmin-activity" aria-labelledby="system-activity-title">
                    <div class="admin-booking-panel__heading">
                        <div>
                            <h2 id="system-activity-title">Ringkasan Aktivitas Sistem</h2>
                            <p>Aksi terbaru dari Superadmin, Admin, dan penjadwal otomatis.</p>
                        </div>
                        <a class="btn btn--quiet btn--sm" href="<?= e(url('admin-activity')) ?>">Lihat Semua Log</a>
                    </div>
                    <?php if ($aktivitasTerbaru === []): ?>
                        <div class="role-dashboard-empty"><h3>Belum ada aktivitas tercatat</h3><p>Aktivitas akan tampil setelah perubahan pada modul yang memiliki log.</p></div>
                    <?php else: ?>
                        <ol class="role-activity-list">
                            <?php foreach ($aktivitasTerbaru as $aktivitas): ?>
                                <li>
                                    <span class="role-activity-list__icon"><?= ikon('clock', 'icon icon--sm') ?></span>
                                    <div class="role-activity-list__content">
                                        <strong><?= e((string) $aktivitas['ringkasan']) ?></strong>
                                        <small><?= e((string) $aktivitas['jenis']) ?> · <?= e((string) $aktivitas['aktor']) ?></small>
                                    </div>
                                    <time datetime="<?= e(date(DATE_ATOM, strtotime((string) $aktivitas['waktu']))) ?>">
                                        <?= e(tanggal_singkat((string) $aktivitas['waktu'])) ?> · <?= e(date('H.i', strtotime((string) $aktivitas['waktu']))) ?> WIB
                                    </time>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
