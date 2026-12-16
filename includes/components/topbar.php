<?php
declare(strict_types=1);

function topbar(string $judul, ?int $notifikasi = null): string
{
    $user = auth_user();
    $nama = nama_singkat((string) ($user['nama_lengkap'] ?? ''));
    $role = (string) ($user['role'] ?? '');
    $panel = in_array($role, ['Admin', 'Superadmin'], true);
    $tautanProfil = $role === 'Superadmin' ? 'superadmin-profil' : ($role === 'Admin' ? 'admin-profil' : 'profil');

    if ($panel) {
        $notifikasi = notifikasi_panel_ringkasan(db())['total'];
    } elseif ($role === 'User') {
        $notifikasi = notifikasi_jumlah_belum_dibaca(db(), (int) ($user['id_user'] ?? 0));
    } else {
        $notifikasi = 0;
    }

    $labelNotifikasi = $panel
        ? 'Notifikasi' . ($notifikasi > 0 ? ' (' . $notifikasi . ' tugas menunggu tindakan)' : '')
        : 'Notifikasi' . ($notifikasi > 0 ? ' (' . $notifikasi . ' belum dibaca)' : '');

    ob_start();
    ?>
    <header class="topbar">
        <h1 class="topbar__title"><?= e($judul) ?></h1>

        <form class="topbar__search" method="get" action="/" role="search">
            <input type="hidden" name="page" value="katalog">
            <?= ikon('search') ?>
            <input type="search" name="q" placeholder="Cari ruangan..." aria-label="Cari ruangan">
        </form>

        <a class="topbar__icon-btn<?= $notifikasi > 0 ? ' has-unread' : '' ?>"
           href="<?= e(url('notifikasi')) ?>"
           aria-label="<?= e($labelNotifikasi) ?>"
           title="Notifikasi">
            <?= ikon('bell') ?>
            <?php if ($notifikasi > 0): ?>
                <span class="topbar__badge" aria-hidden="true"><?= $notifikasi > 99 ? '99+' : (int) $notifikasi ?></span>
            <?php endif; ?>
        </a>

        <a class="topbar__user" href="<?= e(url($tautanProfil)) ?>" aria-label="Buka pengaturan profil">
            <?= avatar_profil($user, 'topbar__avatar') ?>
            <span><?= e($nama) ?></span>
        </a>
    </header>
    <?php

    return (string) ob_get_clean();
}
