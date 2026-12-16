<?php
declare(strict_types=1);

function sidebar(string $aktif, ?int $notifikasi = null): string
{
    $user = auth_user();
    $nama = (string) ($user['nama_lengkap'] ?? 'Pengguna');
    $role = (string) ($user['role'] ?? 'User');
    $admin = $role === 'Admin';
    $superadmin = $role === 'Superadmin';
    $panel = $admin || $superadmin;

    if ($panel) {
        $notifikasi = notifikasi_panel_ringkasan(db())['pemesanan'];
    } elseif ($role === 'User') {
        $notifikasi = notifikasi_jumlah_belum_dibaca(db(), (int) ($user['id_user'] ?? 0));
    } else {
        $notifikasi = 0;
    }
    $menu = $panel
        ? ($superadmin
            ? [
                ['dashboard-superadmin', 'Dashboard', 'layout-grid', url('dashboard'), false],
                ['admin-pemesanan', 'Pemesanan & Jadwal', 'calendar-days', url('admin-pemesanan'), false],
                ['admin-ruangan', 'Ruangan', 'door-open', url('admin-ruangan'), false],
                ['admin-layanan', 'Pengelolaan Layanan', 'list-checks', url('admin-layanan'), false],
                ['admin-pembayaran', 'Pembayaran', 'receipt', url('admin-pembayaran'), false],
                ['superadmin-akun', 'Pengelolaan Akun', 'users', url('superadmin-akun'), false],
                ['superadmin-konfigurasi', 'Konfigurasi Sistem', 'sliders-horizontal', url('superadmin-konfigurasi'), false],
                ['superadmin-backup', 'Backup & Recovery', 'file-text', url('superadmin-backup'), false],
                ['admin-laporan', 'Laporan', 'clipboard-list', url('laporan-daftar'), false],
                ['admin-ulasan', 'Rating & Ulasan', 'badge-check', url('admin-rating'), false],
                ['admin-activity', 'Activity', 'clock', url('admin-activity'), false],
            ]
            : [
                ['dashboard-admin', 'Dashboard', 'layout-grid', url('dashboard'), false],
                ['admin-pemesanan', 'Pemesanan & Jadwal', 'calendar-days', url('admin-pemesanan'), false],
                ['admin-ruangan', 'Ruangan', 'door-open', url('admin-ruangan'), false],
                ['admin-layanan', 'Pengelolaan Layanan', 'list-checks', url('admin-layanan'), false],
                ['admin-pembayaran', 'Pembayaran', 'receipt', url('admin-pembayaran'), false],
                ['admin-laporan', 'Laporan', 'clipboard-list', url('laporan-daftar'), false],
                ['admin-ulasan', 'Rating & Ulasan', 'badge-check', url('admin-rating'), false],
                ['admin-activity', 'Aktivitas', 'clock', url('admin-activity'), false],
            ])
        : [
            ['dashboard',  'Dashboard',        'layout-grid',   url('dashboard'), false],
            ['katalog',    'Jelajahi ruangan', 'door-open',    url('katalog'),   false],
            ['pesanan',    'Pemesanan saya',   'calendar-days', url('pemesanan'), false],
            ['rating',     'Rating',           'star',         url('rating'),    false],
            ['pelaporan',  'Pelaporan & denda','clipboard-list',url('pelaporan'), false],
            ['notifikasi', 'Notifikasi',       'bell',         url('notifikasi'), false],
        ];

    if (in_array($aktif, ['pelaporan', 'laporan-daftar', 'laporan-detail', 'laporan-buat', 'denda'], true)) {
        $aktif = $panel ? 'admin-laporan' : 'pelaporan';
    }
    if ($panel && in_array($aktif, ['admin-ruangan-form', 'admin-ruangan-status', 'admin-ruangan-aktivasi', 'admin-ruangan-sukses'], true)) {
        $aktif = 'admin-ruangan';
    }
    if ($panel && in_array($aktif, ['admin-layanan-form', 'admin-layanan-status', 'admin-layanan-sukses', 'admin-vendor'], true)) {
        $aktif = 'admin-layanan';
    }
    if ($panel && in_array($aktif, ['admin-pembayaran-detail', 'admin-denda-catat'], true)) {
        $aktif = 'admin-pembayaran';
    }
    if ($panel && in_array($aktif, ['admin-pemesanan-detail', 'admin-pemesanan-tolak', 'admin-riwayat-persetujuan', 'admin-jadwal', 'admin-scan-tiket'], true)) {
        $aktif = 'admin-pemesanan';
    }
    if ($panel && in_array($aktif, ['admin-rating-riwayat', 'admin-rating-detail'], true)) {
        $aktif = 'admin-ulasan';
    }
    if ($superadmin && in_array($aktif, ['superadmin-akun-form', 'superadmin-akun-akses'], true)) {
        $aktif = 'superadmin-akun';
    }

    $kelompokPanel = [
        'dashboard-admin' => 'Menu utama',
        'dashboard-superadmin' => 'Menu utama',
        'admin-pemesanan' => 'Menu utama',
        'admin-ruangan' => 'Pengelolaan',
        'admin-layanan' => 'Pengelolaan',
        'admin-pembayaran' => 'Pengelolaan',
        'superadmin-akun' => 'Sistem',
        'superadmin-konfigurasi' => 'Sistem',
        'superadmin-backup' => 'Sistem',
        'admin-laporan' => 'Evaluasi',
        'admin-ulasan' => 'Evaluasi',
        'admin-activity' => 'Evaluasi',
    ];

    ob_start();
    ?>
    <aside class="sidebar">
        <div class="sidebar__identity">
            <a class="brand sidebar__brand" href="<?= e(url('beranda')) ?>"><?= e(nama_aplikasi()) ?></a>
            <p class="sidebar__tagline"><?= $superadmin ? 'Panel kendali superadmin.' : ($panel ? 'Ruang untuk setiap cerita.' : 'Penyewa Venue Terpercaya') ?></p>
        </div>
        <?php if (!$panel): ?><p class="sidebar__label">Workspace</p><?php endif; ?>

        <nav class="sidebar__menu" aria-label="Menu aplikasi">
            <?php $kelompokAktif = null; ?>
            <?php foreach ($menu as [$kunci, $label, $namaIkon, $href, $nonaktif]): ?>
                <?php if ($panel && ($kelompokPanel[$kunci] ?? null) !== $kelompokAktif): ?>
                    <?php $kelompokAktif = $kelompokPanel[$kunci] ?? null; ?>
                    <p class="sidebar__label sidebar__label--group"><?= e((string) $kelompokAktif) ?></p>
                <?php endif; ?>
                <?php if ($nonaktif): ?>
                    <span class="nav-item is-disabled" aria-disabled="true" data-tooltip="Belum tersedia">
                        <?= ikon($namaIkon, 'icon nav-item__icon') ?>
                        <span><?= e($label) ?></span>
                        <?php if ($kunci === 'notifikasi' && $notifikasi > 0): ?>
                            <span class="nav-item__badge"><?= $notifikasi ?></span>
                        <?php endif; ?>
                    </span>
                <?php else: ?>
                    <a class="nav-item<?= $aktif === $kunci ? ' is-active' : '' ?>"
                       href="<?= e((string) $href) ?>"
                       <?= $aktif === $kunci ? 'aria-current="page"' : '' ?>>
                        <?= ikon($namaIkon, 'icon nav-item__icon') ?>
                        <span><?= e($label) ?></span>
                        <?php if ($kunci === 'admin-pemesanan' && $panel && $notifikasi > 0): ?>
                            <span class="nav-item__badge"><?= $notifikasi > 99 ? '99+' : (int) $notifikasi ?></span>
                        <?php endif; ?>
                        <?php if ($kunci === 'notifikasi' && !$panel && $notifikasi > 0): ?>
                            <span class="nav-item__badge"><?= $notifikasi > 99 ? '99+' : (int) $notifikasi ?></span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar__spacer"></div>

        <div class="sidebar__account">
            <?php
            $tautanProfil = $superadmin ? 'superadmin-profil' : ($admin ? 'admin-profil' : 'profil');
            $labelPeran = $superadmin ? 'Superadmin' : ($admin ? 'Administrator' : 'Akun ' . $role);
            ?>
            <a class="sidebar__user" href="<?= e(url($tautanProfil)) ?>" aria-label="Buka pengaturan profil">
                <?= avatar_profil($user, 'sidebar__avatar') ?>
                <div class="sidebar__user-copy">
                    <p class="sidebar__user-name"><?= e($nama) ?></p>
                    <p class="sidebar__user-role"><?= e($labelPeran) ?></p>
                </div>
                <?= ikon('chevron-right', 'icon icon--sm sidebar__profile-chevron') ?>
            </a>

            <button class="sidebar__logout" type="button" data-open-logout-dialog aria-label="Keluar dari akun">
                <?= ikon('log-out', 'icon icon--sm') ?> <span class="sidebar__logout-label">Keluar</span>
            </button>
        </div>

        <dialog class="account-dialog" data-logout-dialog aria-labelledby="logout-dialog-title">
            <div class="account-dialog__icon"><?= ikon('log-out', 'icon') ?></div>
            <h2 id="logout-dialog-title">Keluar dari akun?</h2>
            <p>Anda akan keluar dari sesi <?= e((string) ($user['email'] ?? 'akun ini')) ?> dan perlu masuk kembali untuk melanjutkan.</p>
            <form method="post" action="<?= e(api_auth('logout')) ?>" data-ajax>
                <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                <div class="profile-form__alert" data-form-alert role="alert" hidden></div>
                <div class="account-dialog__actions">
                    <button class="btn btn--ghost" type="button" data-close-logout-dialog>Batal</button>
                    <button class="btn btn--primary account-dialog__confirm" type="submit">Keluar dari akun</button>
                </div>
            </form>
        </dialog>
    </aside>
    <?php

    return (string) ob_get_clean();
}
