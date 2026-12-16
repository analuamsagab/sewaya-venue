<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$idRoom = pemesanan_integer($_GET['id'] ?? null);
$aksi = is_string($_GET['aksi'] ?? null) ? (string) $_GET['aksi'] : '';
if ($idRoom === false || !in_array($aksi, ['aktifkan', 'nonaktifkan'], true)) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
$stmt = db()->prepare('SELECT id_room, nama, kapasitas, harga_per_jam, foto, status, aktif FROM room WHERE id_room = ? LIMIT 1');
$stmt->execute([(int) $idRoom]);
$ruangan = $stmt->fetch();
if (!$ruangan || ((bool) $ruangan['aktif'] === ($aksi === 'aktifkan'))) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
$aktifkan = $aksi === 'aktifkan';

halaman_mulai($aktifkan ? 'Aktifkan Ruangan' : 'Nonaktifkan Ruangan', 'page-admin-rooms page-admin-room-activation', ['/assets/css/pages/admin-ruangan.css']);
?>
<div class="app">
    <?= sidebar('admin-ruangan-aktivasi') ?>
    <div class="app__main">
        <?= topbar('Pengelolaan Data Ruangan') ?>
        <main class="content admin-room-content admin-room-content--narrow">
            <nav class="admin-room-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('admin-ruangan')) ?>">Pengelolaan</a><?= ikon('chevron-right', 'icon icon--sm') ?>
                <a href="<?= e(url('admin-ruangan')) ?>">Ruangan</a><?= ikon('chevron-right', 'icon icon--sm') ?>
                <span><?= e((string) $ruangan['nama']) ?></span><?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page"><?= $aktifkan ? 'Aktifkan' : 'Nonaktifkan' ?></span>
            </nav>
            <div class="admin-room-confirm-card<?= $aktifkan ? ' is-activate' : ' is-deactivate' ?>">
                <div class="admin-room-confirm-card__icon"><?= ikon($aktifkan ? 'eye' : 'eye-off', 'icon') ?></div>
                <h1><?= $aktifkan ? 'Aktifkan Ruangan' : 'Nonaktifkan Ruangan' ?></h1>
                <p><?= $aktifkan
                    ? 'Ruangan akan ditampilkan kembali di katalog dan kalender pemesanan. Status ketersediaannya tetap ' . e(label_status_ruangan((string) $ruangan['status'])) . '.'
                    : 'Ruangan tidak dapat dihapus permanen. Menonaktifkannya akan menyembunyikan ruangan dari pemesanan baru sambil menjaga seluruh arsip data.' ?></p>

                <div class="admin-room-confirm-summary">
                    <img src="<?= e(foto_ruangan((string) ($ruangan['foto'] ?? ''))) ?>" alt="">
                    <div><strong><?= e((string) $ruangan['nama']) ?></strong><small><?= (int) $ruangan['kapasitas'] ?> orang · <?= e(rupiah((string) $ruangan['harga_per_jam'])) ?> / jam</small></div>
                    <span class="admin-room-status admin-room-status--<?= $aktifkan ? 'inactive' : (strtolower((string) $ruangan['status']) === 'tersedia' ? 'available' : 'unavailable') ?>"><?= $aktifkan ? 'Nonaktif' : e(label_status_ruangan((string) $ruangan['status'])) ?></span>
                </div>

                <h2><?= $aktifkan ? 'Dampak Pengaktifan:' : 'Dampak Penonaktifan:' ?></h2>
                <?php if ($aktifkan): ?>
                    <ul class="admin-room-impact-points">
                        <li><?= ikon('check', 'icon icon--sm') ?> Ruangan muncul kembali di katalog; pemesanan hanya dapat dilakukan jika statusnya Tersedia.</li>
                        <li><?= ikon('check', 'icon icon--sm') ?> Tarif dan kapasitas yang tersimpan digunakan untuk pemesanan baru.</li>
                        <li><?= ikon('check', 'icon icon--sm') ?> Status ketersediaan dapat diubah terpisah melalui menu Edit Status.</li>
                    </ul>
                <?php else: ?>
                    <ul class="admin-room-impact-points">
                        <li><?= ikon('check', 'icon icon--sm') ?> Riwayat pemesanan dan pembayaran tetap tersimpan.</li>
                        <li><?= ikon('check', 'icon icon--sm') ?> Ruangan tidak tampil pada daftar pemesanan baru.</li>
                        <li><?= ikon('check', 'icon icon--sm') ?> Ruangan dapat diaktifkan kembali kapan saja.</li>
                    </ul>
                <?php endif; ?>

                <form class="admin-room-activation-form" method="post" action="/api/admin-ruangan.php?action=<?= e($aksi) ?>" enctype="multipart/form-data" data-ajax>
                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="id_room" value="<?= (int) $idRoom ?>">
                    <label class="admin-room-field"><span>Catatan <?= $aktifkan ? 'Pengaktifan' : 'Penonaktifan' ?> <small>Opsional</small></span><input type="text" name="catatan" maxlength="255" placeholder="<?= $aktifkan ? 'Contoh: renovasi selesai' : 'Contoh: renovasi interior' ?>"></label>
                    <div data-form-alert class="alert" role="alert" hidden></div>
                    <div class="admin-room-confirm-actions">
                        <a class="btn btn--quiet" href="<?= e(url('admin-ruangan-form', ['id' => (int) $idRoom])) ?>">Batalkan</a>
                        <button class="btn <?= $aktifkan ? 'btn--primary' : 'btn--danger' ?>" type="submit"><?= $aktifkan ? 'Aktifkan Ruangan' : 'Nonaktifkan Ruangan' ?></button>
                    </div>
                </form>
            </div>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
