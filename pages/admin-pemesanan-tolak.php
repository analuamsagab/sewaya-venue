<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$idBooking = pemesanan_integer($_GET['id'] ?? null);
if ($idBooking === false) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
$pdo = db();
$booking = admin_pemesanan_ambil($pdo, (int) $idBooking);
if (!$booking) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
$notifikasi = 0;
halaman_mulai(
    'Tolak pemesanan ' . (string) $booking['kode'],
    'page-dashboard page-admin-booking-reject',
    ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css', '/assets/css/pages/admin-pemesanan.css']
);
?>
<div class="app">
    <?= sidebar('admin-pemesanan', $notifikasi) ?>
    <div class="app__main">
        <?= topbar('Pemesanan & Jadwal') ?>
        <main class="content admin-reject-content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('admin-pemesanan-detail', ['id' => (int) $idBooking])) ?>">Kembali ke Detail Pemesanan</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Konfirmasi penolakan</span>
            </nav>

            <div class="admin-page-head">
                <div>
                    <p class="content__date">TINDAKAN ADMIN</p>
                    <h1 class="admin-page-head__title">Tolak Pemesanan #<?= e((string) $booking['kode']) ?></h1>
                    <p class="content__lead">Alasan akan dicatat pada riwayat pemesanan dan terlihat oleh User.</p>
                </div>
                <?= pil_status((string) $booking['status']) ?>
            </div>

            <section class="booking-panel admin-reject-summary">
                <div>
                    <strong>Ruang <?= e((string) $booking['nama_ruangan']) ?> · <?= e((string) $booking['nama_pemesan']) ?></strong>
                    <p><?= e(rentang_jadwal((string) $booking['mulai'], (string) $booking['selesai'])) ?> · <?= (int) $booking['jumlah_peserta'] ?> peserta</p>
                </div>
                <span><?= !empty($booking['perlu_penawaran']) ? 'Total sementara' : e(rupiah((string) $booking['total_biaya'])) ?></span>
            </section>

            <?php if ($booking['status'] !== 'Menunggu'): ?>
                <aside class="admin-checks admin-checks--blocked" role="alert">
                    <div class="admin-checks__heading">
                        <?= ikon('circle-alert', 'icon') ?>
                        <div><h2>Status tidak dapat ditolak</h2><p>Hanya pemesanan Menunggu yang dapat ditolak.</p></div>
                    </div>
                    <a class="btn btn--quiet" href="<?= e(url('admin-pemesanan-detail', ['id' => (int) $idBooking])) ?>">Kembali ke detail</a>
                </aside>
            <?php else: ?>
                <form class="booking-panel admin-reject-form" method="post" action="/api/admin-pemesanan.php?action=tolak" data-ajax data-admin-reject-form>
                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="id_booking" value="<?= (int) $idBooking ?>">
                    <header>
                        <h2>Alasan penolakan untuk pemesan</h2>
                        <p>Pilih alasan utama; catatan tambahan membantu User memahami keputusan.</p>
                    </header>
                    <fieldset class="admin-reject-reasons">
                        <legend>Pilih alasan</legend>
                        <?php foreach (admin_pemesanan_alasan_penolakan() as $index => $alasan): ?>
                            <?php $idAlasan = 'reason-' . $index; ?>
                            <label for="<?= e($idAlasan) ?>">
                                <input id="<?= e($idAlasan) ?>" type="radio" name="alasan_cepat" value="<?= e($alasan) ?>" required data-admin-reject-reason>
                                <span><?= e($alasan) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <label class="booking-field" for="reject-note">
                        <span>Catatan untuk pemesan <small>(wajib, 5–200 karakter)</small></span>
                        <textarea id="reject-note" name="catatan" rows="4" minlength="5" maxlength="200" required
                                  placeholder="Jelaskan alasan dan, bila sesuai, alternatif yang dapat dipilih."></textarea>
                    </label>
                    <p class="admin-reject-warning">Penolakan tidak dapat dibatalkan. Alasan ini akan tersimpan pada riwayat pemesanan.</p>
                    <div class="alert" data-form-alert hidden></div>
                    <div class="admin-reject-actions">
                        <a class="btn btn--quiet" href="<?= e(url('admin-pemesanan-detail', ['id' => (int) $idBooking])) ?>">Batal</a>
                        <button class="btn btn--danger" type="submit">Konfirmasi Tolak Pemesanan</button>
                    </div>
                </form>
            <?php endif; ?>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
