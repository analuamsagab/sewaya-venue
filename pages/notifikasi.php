<?php
declare(strict_types=1);

auth_require();
header('Cache-Control: no-store, private');

$pengguna = auth_user();
$role = (string) ($pengguna['role'] ?? '');
if (!in_array($role, ['User', 'Admin', 'Superadmin'], true)) {
    redirect('dashboard');
}

$pdo = db();
$idUser = (int) $pengguna['id_user'];
$panel = in_array($role, ['Admin', 'Superadmin'], true);

$tipeParam = $_GET['tipe'] ?? 'semua';
$tipeParam = is_string($tipeParam) ? $tipeParam : 'semua';

if ($panel) {
    $ringkasan = notifikasi_panel_ringkasan($pdo);
    $tabValid = [
        'semua' => ['label' => 'Semua', 'jumlah' => $ringkasan['total']],
        'pemesanan' => ['label' => 'Pemesanan', 'jumlah' => $ringkasan['pemesanan']],
        'laporan' => ['label' => 'Laporan', 'jumlah' => $ringkasan['laporan']],
    ];
    if (!array_key_exists($tipeParam, $tabValid)) {
        $tipeParam = 'semua';
    }
    $tipeFilter = $tipeParam === 'semua' ? '' : $tipeParam;
    $total = $tabValid[$tipeParam]['jumlah'];
    $belumDibaca = $ringkasan['total'];
    $pagination = pagination_state($total);
    $daftarMentah = notifikasi_daftar_panel($pdo, $tipeFilter, $pagination['batas'], $pagination['offset']);
} else {
    $jumlahTipe = notifikasi_jumlah_per_tipe($pdo, $idUser);
    $tabValid = [
        'semua' => ['label' => 'Semua', 'jumlah' => $jumlahTipe['semua']],
        'pemesanan' => ['label' => 'Pemesanan', 'jumlah' => $jumlahTipe['pemesanan']],
        'pembayaran' => ['label' => 'Pembayaran', 'jumlah' => $jumlahTipe['pembayaran']],
        'laporan' => ['label' => 'Laporan', 'jumlah' => $jumlahTipe['laporan']],
    ];
    if (!array_key_exists($tipeParam, $tabValid)) {
        $tipeParam = 'semua';
    }
    $tipeFilter = $tipeParam === 'semua' ? '' : $tipeParam;
    $total = $tabValid[$tipeParam]['jumlah'];
    $belumDibaca = notifikasi_jumlah_belum_dibaca($pdo, $idUser);
    $pagination = pagination_state($total);
    $daftarMentah = notifikasi_daftar_pengguna($pdo, $idUser, $tipeFilter, $pagination['batas'], $pagination['offset']);
}

$daftar = [];
foreach ($daftarMentah as $baris) {
    $daftar[] = $panel ? notifikasi_presentasi_panel($baris) : notifikasi_presentasi($baris);
}

$paginationParams = $tipeFilter === '' ? [] : ['tipe' => $tipeFilter];

halaman_mulai(
    'Notifikasi',
    'page-dashboard page-notifications',
    ['/assets/css/pages/dashboard.css', '/assets/css/pages/notifikasi.css']
);
?>
<div class="app">
    <?= sidebar('notifikasi') ?>
    <div class="app__main">
        <?= topbar('Notifikasi') ?>
        <main class="content notification-page">
            <div class="content__head notif-head">
                <div>
                    <p class="content__date"><?= $panel ? 'PUSAT TUGAS OPERASIONAL' : 'PEMBARUAN AKUN' ?></p>
                    <h1 class="content__greeting">Notifikasi</h1>
                    <p class="content__lead">
                        <?= $panel
                            ? 'Pantau permintaan pemesanan dan laporan yang masih menunggu tindakan Anda.'
                            : 'Pantau perubahan status pemesanan, pembayaran, jadwal, dan laporan Anda di satu tempat.' ?>
                    </p>
                    <p class="notif-head__status">
                        <?php if ($panel): ?>
                            <?= $belumDibaca > 0
                                ? (int) $belumDibaca . ' tugas menunggu tindakan'
                                : 'Tidak ada tugas yang menunggu tindakan' ?>
                        <?php else: ?>
                            <?= $belumDibaca > 0
                                ? (int) $belumDibaca . ' notifikasi belum dibaca'
                                : 'Semua notifikasi sudah dibaca' ?>
                        <?php endif; ?>
                    </p>
                </div>

                <?php if (!$panel && $belumDibaca > 0): ?>
                    <form method="post" action="/api/notifikasi.php?action=tandai-semua" data-ajax class="notif-head__action">
                        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                        <button class="btn btn--quiet" type="submit">
                            <?= ikon('check', 'icon icon--sm') ?> Tandai semua dibaca
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <section class="notif-panel" aria-labelledby="notif-list-title">
                <div class="notif-panel__head">
                    <div>
                        <h2 id="notif-list-title"><?= $panel ? 'Daftar tugas operasional' : 'Riwayat notifikasi' ?></h2>
                        <p><?= (int) $total ?> notifikasi ditemukan</p>
                    </div>
                </div>

                <nav class="notif-tabs" aria-label="Filter jenis notifikasi">
                    <?php foreach ($tabValid as $kode => $tab): ?>
                        <a class="notif-tab<?= $tipeParam === $kode ? ' is-active' : '' ?>"
                           href="<?= e(url('notifikasi', $kode === 'semua' ? [] : ['tipe' => $kode])) ?>"
                           <?= $tipeParam === $kode ? 'aria-current="page"' : '' ?>>
                            <?= e($tab['label']) ?>
                            <span class="notif-tab__count"><?= (int) $tab['jumlah'] ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <?php if ($daftar === []): ?>
                    <div class="notif-empty">
                        <span class="notif-empty__icon"><?= ikon('bell', 'icon icon--lg') ?></span>
                        <h2><?= $panel ? 'Tidak ada tugas yang menunggu' : 'Belum ada notifikasi' ?></h2>
                        <p>
                            <?php if ($tipeFilter !== ''): ?>
                                Belum ada notifikasi untuk kategori ini.
                            <?php elseif ($panel): ?>
                                Semua permintaan pemesanan dan laporan sudah ditindaklanjuti.
                            <?php else: ?>
                                Perubahan status pemesanan, pembayaran, jadwal, dan laporan Anda akan muncul di sini.
                            <?php endif; ?>
                        </p>
                        <?php if (!$panel): ?>
                            <a class="btn btn--quiet" href="<?= e(url('pemesanan')) ?>">Lihat pemesanan saya</a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <ul class="notif-list">
                        <?php foreach ($daftar as $item): ?>
                            <?php $belum = !$panel && !$item['dibaca']; ?>
                            <li>
                                <a class="notif-item<?= $belum ? ' is-unread' : '' ?>"
                                   href="<?= e($item['tautan']) ?>"
                                   <?php if ($belum): ?>
                                       data-notif-link
                                       data-notif-tipe="<?= e($item['tipe']) ?>"
                                       data-notif-id="<?= (int) $item['id_log'] ?>"
                                   <?php endif; ?>>
                                    <span class="notif-item__icon notif-item__icon--<?= e($item['nada']) ?>">
                                        <?= ikon($item['ikon'], 'icon') ?>
                                    </span>
                                    <span class="notif-item__body">
                                        <span class="notif-item__top">
                                            <span class="notif-item__title"><?= e($item['judul']) ?></span>
                                            <?php if ($panel): ?>
                                                <span class="notif-item__tag notif-item__tag--action">Perlu tindakan</span>
                                            <?php elseif ($belum): ?>
                                                <span class="notif-item__tag">Baru</span>
                                            <?php endif; ?>
                                        </span>
                                        <span class="notif-item__message"><?= e($item['pesan']) ?></span>
                                        <?php if ($item['catatan'] !== ''): ?>
                                            <span class="notif-item__note"><?= e($item['catatan']) ?></span>
                                        <?php endif; ?>
                                        <span class="notif-item__meta">
                                            <?= ikon('clock', 'icon icon--sm') ?>
                                            <span title="<?= e($item['waktu_tepat']) ?>">
                                                <?= e($item['waktu_relatif']) ?> &middot; <?= e($item['waktu_tepat']) ?>
                                            </span>
                                        </span>
                                    </span>
                                    <?= ikon('chevron-right', 'icon icon--sm notif-item__arrow') ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <?= pagination_render($pagination, 'notifikasi', $paginationParams) ?>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
