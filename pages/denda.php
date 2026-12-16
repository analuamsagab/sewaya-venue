<?php
declare(strict_types=1);

auth_require();
header('Cache-Control: no-store, private');
$pengguna = auth_user();
$role = (string) ($pengguna['role'] ?? '');
if (!in_array($role, ['User', 'Admin', 'Superadmin'], true)) {
    redirect('dashboard');
}
$admin = in_array($role, ['Admin', 'Superadmin'], true);
$pdo = db();
$dariDenda =
    ' FROM denda d
     JOIN laporan l ON l.id_laporan = d.id_laporan
     JOIN users u ON u.id_user = d.id_user
     LEFT JOIN booking b ON b.id_booking = l.id_booking
     LEFT JOIN room r ON r.id_room = b.id_room';
$whereDenda = '';
$parameter = [];
if (!$admin) {
    $whereDenda = ' WHERE d.id_user = ?';
    $parameter[] = (int) $pengguna['id_user'];
}
$stmt = $pdo->prepare('SELECT COUNT(*) ' . $dariDenda . $whereDenda);
$stmt->execute($parameter);
$jumlahDenda = (int) $stmt->fetchColumn();
$pagination = pagination_state($jumlahDenda);
$sql =
    'SELECT d.id_denda, d.id_laporan, d.id_user, d.nominal, d.alasan, d.status,
            d.created_at, d.lunas_at, l.kode AS kode_laporan, l.kategori,
            b.id_booking, b.kode AS kode_booking, r.nama AS nama_ruangan,
            u.nama_lengkap AS nama_pengguna'
    . $dariDenda . $whereDenda
    . ' ORDER BY FIELD(d.status, \'Belum Dibayar\', \'Lunas\'), d.created_at DESC';
if ($pagination['batas'] !== null) {
    $sql .= ' LIMIT ' . (int) $pagination['batas'] . ' OFFSET ' . (int) $pagination['offset'];
}
$stmt = $pdo->prepare($sql);
$stmt->execute($parameter);
$daftarDenda = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS belum, COALESCE(SUM(d.nominal), 0) AS total
     FROM denda d WHERE d.status = 'Belum Dibayar'" . ($admin ? '' : ' AND d.id_user = ?')
);
$stmt->execute($admin ? [] : [(int) $pengguna['id_user']]);
$ringkasanDenda = $stmt->fetch() ?: [];
$jumlahBelumBayar = (int) ($ringkasanDenda['belum'] ?? 0);
$totalBelumBayar = (float) ($ringkasanDenda['total'] ?? 0);

halaman_mulai('Denda & ganti rugi', 'page-dashboard page-reporting', ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css', '/assets/css/pages/pelaporan.css']);
?>
<div class="app">
    <?= sidebar('denda') ?>
    <div class="app__main">
        <?= topbar('Denda & ganti rugi') ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb"><a href="<?= e(url('pelaporan')) ?>">Kembali ke pusat laporan</a><?= ikon('chevron-right', 'icon icon--sm') ?><span aria-current="page">Denda &amp; ganti rugi</span></nav>
            <div class="reporting-heading"><div><p class="content__date"><?= $admin ? 'PEMANTAUAN DENDA' : 'TAGIHAN TERPISAH' ?></p><h1 class="content__greeting"><?= $admin ? 'Daftar denda pengguna' : 'Denda & ganti rugi' ?></h1><p class="content__lead"><?= $admin ? 'Denda terpisah dari pembayaran pemesanan; statusnya tidak mengubah status pemesanan.' : 'Denda ditetapkan Admin berdasarkan pelanggaran yang terbukti dan ditagihkan terpisah dari pembayaran pemesanan.' ?></p></div></div>
            <?= flash_render() ?>
            <?php if (!$admin && $jumlahBelumBayar > 0): ?>
                <aside class="reporting-notice reporting-notice--warning"><?= ikon('info', 'icon icon--sm') ?><div><strong><?= $jumlahBelumBayar ?> denda belum dibayar · Total <?= e(rupiah($totalBelumBayar)) ?></strong><p>Bayar denda melalui QRIS dari tombol di tabel. Pembayaran akan tercatat otomatis setelah QRIS dipindai dan dikonfirmasi.</p></div></aside>
            <?php endif; ?>
            <section class="booking-list-panel report-list-panel">
                <div class="booking-list-panel__head"><div><h2>Riwayat tagihan denda</h2><p><?= $admin ? 'Daftar seluruh denda yang ditetapkan berdasarkan laporan.' : 'Daftar tagihan denda yang ditetapkan kepada Anda.' ?></p></div><span class="report-list-count"><?= $jumlahDenda ?> tagihan</span></div>
                <?php if ($daftarDenda === []): ?>
                    <div class="booking-empty"><span class="report-empty-icon"><?= ikon('receipt-text', 'icon') ?></span><h2>Belum ada denda</h2><p><?= $admin ? 'Denda yang ditetapkan pada laporan akan muncul di sini.' : 'Apabila Admin menetapkan denda kepada Anda, rincian dan status pembayarannya akan muncul di sini.' ?></p><?php if (!$admin): ?><a class="btn btn--quiet" href="<?= e(url('laporan-daftar')) ?>">Lihat laporan saya</a><?php endif; ?></div>
                <?php else: ?>
                    <div class="report-table-scroll"><table class="report-table report-fines-table">
                        <thead><tr><th scope="col">Nominal</th><?php if ($admin): ?><th scope="col">Pengguna</th><?php endif; ?><th scope="col">Dasar laporan</th><th scope="col">Pemesanan</th><th scope="col">Alasan</th><th scope="col">Status</th><th scope="col">Aksi</th></tr></thead>
                        <tbody>
                            <?php foreach ($daftarDenda as $denda): ?>
                                <tr>
                                    <td><strong class="report-fine-amount"><?= e(rupiah((string) $denda['nominal'])) ?></strong><small>Ditetapkan <?= e(tanggal_singkat((string) $denda['created_at'])) ?></small></td>
                                    <?php if ($admin): ?><td><?= e((string) $denda['nama_pengguna']) ?></td><?php endif; ?>
                                    <td><a class="booking-table__link" href="<?= e(url('laporan-detail', ['id' => (int) $denda['id_laporan']])) ?>">#<?= e((string) $denda['kode_laporan']) ?></a><small><?= e((string) $denda['kategori']) ?></small></td>
                                    <td><?php if ($denda['kode_booking']): ?><?php if ($admin): ?>#<?= e((string) $denda['kode_booking']) ?> · <?= e((string) $denda['nama_ruangan']) ?><?php else: ?><a href="<?= e(url('detail-pemesanan', ['id' => (int) $denda['id_booking']])) ?>">#<?= e((string) $denda['kode_booking']) ?> · <?= e((string) $denda['nama_ruangan']) ?></a><?php endif; ?><?php else: ?><span class="muted">Tanpa kaitan</span><?php endif; ?></td>
                                    <td class="report-fine-reason"><?= e((string) $denda['alasan']) ?></td>
                                    <td><span class="report-status <?= $denda['status'] === 'Lunas' ? 'is-complete' : 'is-waiting' ?>"><?= e((string) $denda['status']) ?></span><?php if ($denda['lunas_at']): ?><small><?= e(tanggal_singkat((string) $denda['lunas_at'])) ?></small><?php endif; ?></td>
                                    <td><?php if ($admin && $denda['status'] === 'Belum Dibayar'): ?><a class="btn btn--primary btn--sm" href="<?= e(url('admin-denda-catat', ['id' => (int) $denda['id_denda']])) ?>">Catat pembayaran</a><?php elseif ($denda['status'] === 'Lunas'): ?><span class="report-fine-paid"><?= ikon('circle-check', 'icon icon--sm') ?> Lunas</span><?php elseif (!$admin): ?><form method="post" action="<?= e('/api/pelaporan.php?action=mulai-bayar-denda') ?>" data-ajax><input type="hidden" name="_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id_denda" value="<?= (int) $denda['id_denda'] ?>"><button class="btn btn--primary btn--sm" type="submit"><?= ikon('qr-code', 'icon icon--sm') ?> Bayar denda</button></form><?php else: ?><span class="muted">Belum dibayar</span><?php endif; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table></div>
                    <?= pagination_render($pagination, 'denda') ?>
                    <p class="report-list-limit">Denda yang sudah Lunas tidak dapat dikembalikan. Pembayaran denda tidak mengubah status pembayaran pemesanan.</p>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
