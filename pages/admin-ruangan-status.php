<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$idRoom = pemesanan_integer($_GET['id'] ?? null);
if ($idRoom === false) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
$pdo = db();
$stmt = $pdo->prepare('SELECT id_room, nama, status, foto, kapasitas FROM room WHERE id_room = ? LIMIT 1');
$stmt->execute([(int) $idRoom]);
$ruangan = $stmt->fetch();
if (!$ruangan) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
$jadwalTerdampak = admin_ruangan_jadwal_terdampak($pdo, (int) $idRoom, 50);
$stmt = $pdo->prepare("SELECT COUNT(*) FROM booking WHERE id_room = ? AND status = 'Disetujui' AND selesai > NOW()");
$stmt->execute([(int) $idRoom]);
$jumlahJadwalTerdampak = (int) $stmt->fetchColumn();
$statusSekarang = strtolower((string) $ruangan['status']);
$opsiStatus = [
    'tersedia' => ['Tersedia', 'Aktif untuk pemesanan'],
    'tidak tersedia' => ['Tidak Tersedia', 'Ditutup sementara'],
    'maintenance' => ['Maintenance', 'Sedang dalam perawatan'],
];

halaman_mulai('Ubah Status Ketersediaan', 'page-admin-rooms page-admin-room-status', ['/assets/css/pages/admin-ruangan.css']);
?>
<div class="app">
    <?= sidebar('admin-ruangan-status') ?>
    <div class="app__main">
        <?= topbar('Pengelolaan Data Ruangan') ?>
        <main class="content admin-room-content admin-room-content--narrow">
            <nav class="admin-room-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('admin-ruangan')) ?>">Pengelolaan</a><?= ikon('chevron-right', 'icon icon--sm') ?>
                <a href="<?= e(url('admin-ruangan')) ?>">Ruangan</a><?= ikon('chevron-right', 'icon icon--sm') ?>
                <span><?= e((string) $ruangan['nama']) ?></span><?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Status Ketersediaan</span>
            </nav>
            <a class="admin-room-back" href="<?= e(url('admin-ruangan-form', ['id' => (int) $idRoom])) ?>"><?= ikon('chevron-left', 'icon icon--sm') ?> Kembali ke Informasi Ruangan</a>
            <header class="admin-room-heading">
                <div><h1>Ubah Status Ketersediaan: <?= e((string) $ruangan['nama']) ?></h1><p>Pilih status terbaru dan periksa jadwal pemesanan yang sudah disetujui.</p></div>
            </header>

            <form class="admin-room-status-form" method="post" action="/api/admin-ruangan.php?action=status" enctype="multipart/form-data" data-ajax>
                <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id_room" value="<?= (int) $idRoom ?>">
                <input type="hidden" name="konfirmasi_jadwal" value="1">
                <section class="admin-room-card" aria-labelledby="admin-room-status-options-title">
                    <div class="admin-room-card__heading"><h2 id="admin-room-status-options-title">Pilih Status Ketersediaan</h2><p>Status aktif/nonaktif dikelola terpisah dari ketersediaan.</p></div>
                    <fieldset class="admin-room-status-options admin-room-status-options--horizontal">
                        <legend class="visually-hidden">Status ketersediaan untuk <?= e((string) $ruangan['nama']) ?></legend>
                        <?php foreach ($opsiStatus as $nilai => [$label, $hint]): ?>
                            <label class="admin-room-status-choice<?= $nilai === $statusSekarang ? ' is-current' : '' ?>">
                                <input type="radio" name="status" value="<?= e($nilai) ?>"<?= $nilai === $statusSekarang ? ' checked' : '' ?> required>
                                <span><strong><?= e($label) ?></strong><small><?= e($hint) ?></small></span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                </section>

                <?php if ($jadwalTerdampak !== []): ?>
                    <section class="admin-room-card admin-room-impact" aria-labelledby="admin-room-impact-title">
                        <div class="admin-room-impact__heading">
                            <span class="admin-room-impact__icon"><?= ikon('info', 'icon') ?></span>
                            <div><h2 id="admin-room-impact-title">Perhatian: Ada <?= $jumlahJadwalTerdampak ?> pemesanan Disetujui yang akan/sedang berlangsung</h2><p>Mengubah status menjadi Tidak Tersedia atau Maintenance tidak membatalkan pemesanan. Koordinasikan jadwal dengan penyewa sebelum melanjutkan.</p></div>
                        </div>
                        <div class="admin-room-table-scroll">
                            <table class="admin-room-impact-table">
                                <thead><tr><th scope="col">Kode</th><th scope="col">Acara &amp; Penyewa</th><th scope="col">Jadwal</th><th scope="col">Status</th></tr></thead>
                                <tbody>
                                <?php foreach ($jadwalTerdampak as $booking): ?>
                                    <tr>
                                        <td><a href="<?= e(url('admin-pemesanan-detail', ['id' => (int) $booking['id_booking']])) ?>">#<?= e((string) $booking['kode']) ?></a></td>
                                        <td><strong><?= e((string) $booking['keperluan']) ?></strong><small><?= e((string) $booking['nama_pemesan']) ?></small></td>
                                        <td><?= e(rentang_jadwal((string) $booking['mulai'], (string) $booking['selesai'])) ?></td>
                                        <td><span class="admin-room-status admin-room-status--available">Disetujui</span></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($jumlahJadwalTerdampak > count($jadwalTerdampak)): ?>
                            <p class="admin-room-hint">Menampilkan <?= count($jadwalTerdampak) ?> pemesanan terdekat dari <?= $jumlahJadwalTerdampak ?> yang terdampak. Buka kalender untuk melihat jadwal lainnya.</p>
                        <?php endif; ?>
                        <div class="admin-room-impact__actions">
                            <a class="btn btn--quiet" href="<?= e(url('admin-jadwal', ['id_room' => (int) $idRoom])) ?>"><?= ikon('calendar-days', 'icon icon--sm') ?> Buka Kalender Ruangan</a>
                            <label class="admin-room-field admin-room-field--note"><span>Catatan perubahan <small>Opsional</small></span><input type="text" name="catatan" maxlength="255" placeholder="Contoh: Perbaikan instalasi listrik"></label>
                        </div>
                    </section>
                <?php else: ?>
                    <section class="admin-room-card admin-room-no-impact"><p>Tidak ada pemesanan Disetujui yang akan atau sedang berlangsung untuk ruangan ini.</p></section>
                <?php endif; ?>

                <div class="admin-room-form-actions admin-room-form-actions--bottom">
                    <div data-form-alert class="alert" role="alert" hidden></div>
                    <a class="btn btn--quiet" href="<?= e(url('admin-ruangan')) ?>">Batalkan Perubahan</a>
                    <button class="btn btn--primary" type="submit" name="konfirmasi_jadwal" value="1">Tetap Ubah Status</button>
                </div>
            </form>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
