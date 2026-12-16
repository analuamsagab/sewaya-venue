<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$pdo = db();
$sqlRiwayatDasar =
    "SELECT riwayat.waktu, riwayat.id_booking, riwayat.kode, riwayat.nama_ruangan, riwayat.keputusan,
            riwayat.aktor, riwayat.catatan, riwayat.jenis
     FROM (
        SELECT l.created_at AS waktu, b.id_booking, b.kode, r.nama AS nama_ruangan,
               l.status_baru AS keputusan,
               COALESCE(aktor.nama_lengkap, l.pelaku, 'Sistem') AS aktor,
               l.catatan, 'Pemesanan' AS jenis, l.id_log AS urutan
        FROM booking_status_log l
        JOIN booking b ON b.id_booking = l.id_booking
        JOIN room r ON r.id_room = b.id_room
        LEFT JOIN users aktor ON aktor.id_user = l.id_pelaku
        UNION ALL
        SELECT l.created_at AS waktu, b.id_booking, b.kode, r.nama AS nama_ruangan,
               CONCAT('Pembayaran: ', l.status_baru) AS keputusan,
               COALESCE(aktor.nama_lengkap, l.pelaku, 'Sistem') AS aktor,
               l.catatan, 'Pembayaran' AS jenis, l.id_log AS urutan
        FROM booking_payment_status_log l
        JOIN booking_payment p ON p.id_payment = l.id_payment
        JOIN booking b ON b.id_booking = p.id_booking
        JOIN room r ON r.id_room = b.id_room
        LEFT JOIN users aktor ON aktor.id_user = l.id_pelaku
     ) riwayat";
$jumlah = (int) $pdo->query('SELECT COUNT(*) FROM (' . $sqlRiwayatDasar . ') hitung')->fetchColumn();
$pagination = pagination_state($jumlah);
$sqlRiwayat = $sqlRiwayatDasar . ' ORDER BY riwayat.waktu DESC, riwayat.urutan DESC';
if ($pagination['batas'] !== null) {
    $sqlRiwayat .= ' LIMIT ' . (int) $pagination['batas'] . ' OFFSET ' . (int) $pagination['offset'];
}
$riwayat = $pdo->query($sqlRiwayat)->fetchAll();

$notifikasi = 0;
halaman_mulai(
    'Riwayat Persetujuan Pemesanan',
    'page-dashboard page-admin-history',
    ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css', '/assets/css/pages/admin-pemesanan.css']
);
?>
<div class="app">
    <?= sidebar('admin-pemesanan', $notifikasi) ?>
    <div class="app__main">
        <?= topbar('Pemesanan & Jadwal') ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('admin-pemesanan')) ?>">Kembali ke Pemesanan &amp; Jadwal</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Riwayat Persetujuan</span>
            </nav>
            <div class="admin-page-head">
                <div>
                    <p class="content__date">LOG PEMESANAN</p>
                    <h1 class="admin-page-head__title">Riwayat Persetujuan Pemesanan</h1>
                    <p class="content__lead">Catatan kronologis perubahan status pemesanan dan pembayaran.</p>
                </div>
            </div>
            <nav class="admin-subnav" aria-label="Pemesanan Admin">
                <a href="<?= e(url('admin-pemesanan')) ?>">Pemesanan</a>
                <a href="<?= e(url('admin-jadwal')) ?>">Jadwal Ruangan</a>
                <a class="is-active" href="<?= e(url('admin-riwayat-persetujuan')) ?>" aria-current="page">Riwayat Persetujuan</a>
            </nav>

            <section class="admin-booking-panel admin-history-panel" aria-label="Log kronologis pemesanan">
                <?php if ($riwayat === []): ?>
                    <div class="booking-empty">
                        <?= ikon('clock', 'icon') ?>
                        <h2>Belum ada riwayat</h2>
                        <p>Perubahan status pemesanan dan pembayaran akan tercatat di sini.</p>
                    </div>
                <?php else: ?>
                    <div class="booking-table-scroll">
                        <table class="booking-table admin-history-table">
                            <thead><tr>
                                <th scope="col">Waktu</th>
                                <th scope="col">Kode &amp; ruangan</th>
                                <th scope="col">Keputusan</th>
                                <th scope="col">Aktor</th>
                                <th scope="col">Catatan</th>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($riwayat as $baris): ?>
                                <tr>
                                    <td><time datetime="<?= e(date(DATE_ATOM, strtotime((string) $baris['waktu']))) ?>">
                                        <?= e(tanggal_singkat((string) $baris['waktu'])) ?> · <?= e(date('H.i', strtotime((string) $baris['waktu']))) ?> WIB
                                    </time></td>
                                    <td>
                                        <a class="admin-history-code" href="<?= e(url('admin-pemesanan-detail', ['id' => (int) $baris['id_booking']])) ?>">#<?= e((string) $baris['kode']) ?></a>
                                        <small>Ruang <?= e((string) $baris['nama_ruangan']) ?></small>
                                    </td>
                                    <td><span class="admin-history-decision"><?= e((string) $baris['keputusan']) ?></span><small><?= e((string) $baris['jenis']) ?></small></td>
                                    <td><?= e((string) $baris['aktor']) ?></td>
                                    <td><?= e((string) ($baris['catatan'] ?? '—')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?= pagination_render($pagination, 'admin-riwayat-persetujuan') ?>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
