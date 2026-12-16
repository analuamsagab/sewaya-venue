<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$pdo = db();
$tab = is_string($_GET['tab'] ?? null) ? (string) $_GET['tab'] : '';
$tabValid = ['', 'menunggu', 'belum-bayar', 'lunas', 'selesai', 'ditolak', 'dibatalkan'];
if (!in_array($tab, $tabValid, true)) {
    $tab = '';
}
$cari = is_string($_GET['cari'] ?? null) ? mb_substr(trim((string) $_GET['cari']), 0, 100) : '';

$stmt = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(b.status = 'Menunggu'), 0) AS menunggu,
            COALESCE(SUM(b.status = 'Disetujui' AND (p.status IS NULL OR p.status <> 'Lunas')), 0) AS belum_bayar,
            COALESCE(SUM(b.status = 'Disetujui' AND p.status = 'Lunas'), 0) AS lunas,
            COALESCE(SUM(b.status = 'Ditolak'), 0) AS ditolak,
            COALESCE(SUM(b.status = 'Dibatalkan'), 0) AS dibatalkan,
            COALESCE(SUM(b.status = 'Selesai'), 0) AS selesai
     FROM booking b LEFT JOIN booking_payment p ON p.id_booking = b.id_booking"
);
$ringkasan = $stmt->fetch() ?: [];

$where = [];
$parameter = [];
switch ($tab) {
    case 'menunggu':
        $where[] = "b.status = 'Menunggu'";
        break;
    case 'belum-bayar':
        $where[] = "b.status = 'Disetujui' AND (p.status IS NULL OR p.status <> 'Lunas')";
        break;
    case 'lunas':
        $where[] = "b.status = 'Disetujui' AND p.status = 'Lunas'";
        break;
    case 'selesai':
        $where[] = "b.status = 'Selesai'";
        break;
    case 'ditolak':
        $where[] = "b.status = 'Ditolak'";
        break;
    case 'dibatalkan':
        $where[] = "b.status = 'Dibatalkan'";
        break;
}
if ($cari !== '') {
    $where[] = '(b.kode LIKE ? OR u.nama_lengkap LIKE ? OR r.nama LIKE ?)';
    $pola = '%' . $cari . '%';
    array_push($parameter, $pola, $pola, $pola);
}
$dariDasar =
    ' FROM booking b
     JOIN users u ON u.id_user = b.id_user
     JOIN room r ON r.id_room = b.id_room
      LEFT JOIN booking_payment p ON p.id_booking = b.id_booking';
$whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
$stmt = $pdo->prepare('SELECT COUNT(*) ' . $dariDasar . $whereSql);
$stmt->execute($parameter);
$jumlah = (int) $stmt->fetchColumn();
$pagination = pagination_state($jumlah);
$sql =
    'SELECT b.id_booking, b.kode, b.id_room, b.mulai, b.selesai, b.jumlah_peserta,
            b.total_biaya, b.perlu_penawaran, b.status, b.jenis_durasi,
            u.nama_lengkap AS nama_pemesan, r.nama AS nama_ruangan,
            p.status AS status_pembayaran, p.batas_bayar,
            t.checked_in_at, t.checked_out_at
     FROM booking b
     JOIN users u ON u.id_user = b.id_user
     JOIN room r ON r.id_room = b.id_room
      LEFT JOIN booking_payment p ON p.id_booking = b.id_booking
      LEFT JOIN booking_ticket t ON t.id_booking = b.id_booking' . $whereSql
    . ' ORDER BY b.created_at DESC, b.id_booking DESC';
if ($pagination['batas'] !== null) {
    $sql .= ' LIMIT ' . (int) $pagination['batas'] . ' OFFSET ' . (int) $pagination['offset'];
}
$stmt = $pdo->prepare($sql);
$stmt->execute($parameter);
$daftar = $stmt->fetchAll();

$notifikasi = (int) ($ringkasan['menunggu'] ?? 0);
halaman_mulai(
    'Pemesanan & Jadwal',
    'page-dashboard page-admin-bookings',
    ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css', '/assets/css/pages/admin-pemesanan.css']
);
?>
<div class="app">
    <?= sidebar('admin-pemesanan', $notifikasi) ?>
    <div class="app__main">
        <?= topbar('Pemesanan & Jadwal', $notifikasi) ?>
        <main class="content">
            <div class="admin-page-head">
                <div>
                    <p class="content__date"><?= e(tanggal_indonesia(date('Y-m-d'))) ?></p>
                    <h1 class="admin-page-head__title">Daftar Pemesanan &amp; Persetujuan</h1>
                    <p class="content__lead">Tinjau permintaan, tetapkan harga opsi, dan pastikan jadwal ruangan.</p>
                </div>
                <a class="btn btn--quiet" href="<?= e(url('admin-jadwal')) ?>">
                    <?= ikon('calendar-days', 'icon icon--sm') ?> Lihat Jadwal Ruangan
                </a>
            </div>

            <nav class="admin-subnav" aria-label="Pemesanan Admin">
                <a class="is-active" href="<?= e(url('admin-pemesanan')) ?>" aria-current="page">Pemesanan</a>
                <a href="<?= e(url('admin-jadwal')) ?>">Jadwal Ruangan</a>
                <a href="<?= e(url('admin-riwayat-persetujuan')) ?>">Riwayat Persetujuan</a>
            </nav>

            <section class="admin-stats" aria-label="Ringkasan pemesanan">
                <article class="admin-stat admin-stat--attention">
                    <span>Menunggu persetujuan</span><strong><?= (int) ($ringkasan['menunggu'] ?? 0) ?></strong>
                    <small>Perlu ditinjau Admin</small>
                </article>
                <article class="admin-stat">
                    <span>Disetujui · belum dibayar</span><strong><?= (int) ($ringkasan['belum_bayar'] ?? 0) ?></strong>
                    <small>Menunggu pembayaran User</small>
                </article>
                <article class="admin-stat admin-stat--success">
                    <span>Lunas</span><strong><?= (int) ($ringkasan['lunas'] ?? 0) ?></strong>
                    <small>Pemesanan terkonfirmasi</small>
                </article>
                <article class="admin-stat admin-stat--success">
                    <span>Selesai digunakan</span><strong><?= (int) ($ringkasan['selesai'] ?? 0) ?></strong>
                    <small>Pemakaian sudah ditutup</small>
                </article>
                <article class="admin-stat admin-stat--muted">
                    <span>Dibatalkan</span><strong><?= (int) ($ringkasan['dibatalkan'] ?? 0) ?></strong>
                    <small>Jadwal telah dilepas</small>
                </article>
            </section>

            <?php
            $tabs = [
                '' => ['Semua', (int) ($ringkasan['total'] ?? 0)],
                'menunggu' => ['Menunggu Persetujuan', (int) ($ringkasan['menunggu'] ?? 0)],
                'belum-bayar' => ['Disetujui · Belum Dibayar', (int) ($ringkasan['belum_bayar'] ?? 0)],
                'lunas' => ['Lunas', (int) ($ringkasan['lunas'] ?? 0)],
                'selesai' => ['Selesai', (int) ($ringkasan['selesai'] ?? 0)],
                'ditolak' => ['Ditolak', (int) ($ringkasan['ditolak'] ?? 0)],
                'dibatalkan' => ['Dibatalkan', (int) ($ringkasan['dibatalkan'] ?? 0)],
            ];
            ?>
            <section class="admin-booking-panel" aria-labelledby="admin-bookings-title">
                <div class="admin-booking-panel__heading">
                    <div>
                        <h2 id="admin-bookings-title">Permintaan pemesanan</h2>
                        <p><?= $jumlah ?> hasil</p>
                    </div>
                </div>
                <div class="admin-tabs" role="list" aria-label="Filter status pemesanan">
                    <?php foreach ($tabs as $nilai => [$label, $jumlah]): ?>
                        <a role="listitem" class="admin-tab<?= $tab === $nilai ? ' is-active' : '' ?>"
                           href="<?= e(url('admin-pemesanan', array_filter(['tab' => $nilai, 'cari' => $cari], static fn ($value): bool => $value !== ''))) ?>"
                           <?= $tab === $nilai ? 'aria-current="page"' : '' ?>>
                            <?= e($label) ?> <span><?= $jumlah ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>

                <form class="admin-booking-search" method="get" action="/">
                    <input type="hidden" name="page" value="admin-pemesanan">
                    <?php if ($tab !== ''): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
                    <label for="admin-booking-search">Cari kode, ruangan, atau pemesan</label>
                    <div class="admin-booking-search__controls">
                    <input id="admin-booking-search" name="cari" type="search" maxlength="100" value="<?= e($cari) ?>"
                               placeholder="Contoh: VL-… atau nama pemesan">
                        <button class="btn btn--primary" type="submit">Cari</button>
                        <?php if ($cari !== ''): ?><a class="btn btn--quiet" href="<?= e(url('admin-pemesanan', $tab === '' ? [] : ['tab' => $tab])) ?>">Hapus</a><?php endif; ?>
                    </div>
                </form>

                <?php if ($daftar === []): ?>
                    <div class="booking-empty admin-empty">
                        <?= ikon('calendar-days', 'icon') ?>
                        <h3><?= $cari !== '' || $tab !== '' ? 'Tidak ada pemesanan untuk filter ini' : 'Belum ada pemesanan' ?></h3>
                        <p>Permintaan pemesanan User akan muncul di sini untuk ditinjau.</p>
                    </div>
                <?php else: ?>
                    <div class="booking-table-scroll">
                        <table class="booking-table admin-booking-table">
                            <thead>
                                <tr>
                                    <th scope="col">Kode &amp; pemesan</th>
                                    <th scope="col">Ruangan &amp; jadwal</th>
                                    <th scope="col">Total saat ini</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Aksi Admin</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($daftar as $booking): ?>
                                <?php
                                $blokir = [];
                                if ($booking['status'] === 'Menunggu') {
                                    $muatan = admin_pemesanan_ambil($pdo, (int) $booking['id_booking']);
                                    $items = admin_pemesanan_item($pdo, (int) $booking['id_booking']);
                                    if ($muatan) {
                                        $blokir = admin_pemesanan_periksa($pdo, $muatan, $items);
                                    }
                                }
                                ?>
                                <tr>
                                    <td>
                                        <strong class="admin-booking-code"><?= e((string) $booking['kode']) ?></strong>
                                        <strong><?= e((string) $booking['nama_pemesan']) ?></strong>
                                        <small><?= (int) $booking['jumlah_peserta'] ?> peserta<?= $booking['status'] === 'Menunggu' && !empty($booking['perlu_penawaran']) ? ' · harga opsi perlu ditetapkan' : '' ?></small>
                                    </td>
                                    <td>
                                        <strong>Ruang <?= e((string) $booking['nama_ruangan']) ?></strong>
                                        <small><?= e(ucfirst(str_replace('_', '-', (string) $booking['jenis_durasi']))) ?> · <?= e(rentang_jadwal((string) $booking['mulai'], (string) $booking['selesai'])) ?></small>
                                    </td>
                                    <td>
                                        <strong><?= !empty($booking['perlu_penawaran']) ? ($booking['status'] === 'Menunggu' ? 'Subtotal sementara' : 'Subtotal saat pengajuan') : e(rupiah((string) $booking['total_biaya'])) ?></strong>
                                        <small><?= !empty($booking['perlu_penawaran']) ? ($booking['status'] === 'Menunggu' ? 'Harga final ditetapkan sebelum setuju' : e(rupiah((string) $booking['total_biaya']))) : e(rupiah((string) $booking['total_biaya'])) ?></small>
                                    </td>
                                    <td>
                                        <?= pil_status(booking_status_tampilan($booking)) ?>
                                        <?php if ($booking['status'] === 'Menunggu' && $blokir !== []): ?>
                                            <span class="admin-state admin-state--blocked">Persetujuan diblokir</span>
                                            <small class="admin-blocker-preview"><?= e($blokir[0]) ?></small>
                                        <?php elseif ($booking['status'] === 'Menunggu' && !empty($booking['perlu_penawaran'])): ?>
                                            <span class="admin-state admin-state--quote">Perlu harga final</span>
                                        <?php elseif ($booking['status'] === 'Disetujui'): ?>
                                            <?= pil_status_pembayaran(isset($booking['status_pembayaran']) ? (string) $booking['status_pembayaran'] : null) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($booking['status'] === 'Menunggu'): ?>
                                            <a class="btn btn--primary admin-row-action" href="<?= e(url('admin-pemesanan-detail', ['id' => (int) $booking['id_booking']])) ?>">
                                                Tinjau detail
                                            </a>
                                        <?php else: ?>
                                            <a class="btn btn--quiet admin-row-action" href="<?= e(url('admin-pemesanan-detail', ['id' => (int) $booking['id_booking']])) ?>">
                                                Lihat detail
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?= pagination_render($pagination, 'admin-pemesanan', [
                        'tab' => $tab === '' ? null : $tab,
                        'cari' => $cari === '' ? null : $cari,
                    ]) ?>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
