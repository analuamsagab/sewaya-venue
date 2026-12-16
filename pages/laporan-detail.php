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
$idLaporan = pemesanan_integer($_GET['id'] ?? null);
if ($idLaporan === false) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
$pdo = db();
$sql =
    'SELECT l.*, u.nama_lengkap AS nama_pelapor, t.nama_lengkap AS nama_terlapor,
            b.kode AS kode_booking, b.mulai AS booking_mulai, b.selesai AS booking_selesai,
            r.nama AS nama_ruangan
     FROM laporan l
     JOIN users u ON u.id_user = l.id_pelapor
     LEFT JOIN users t ON t.id_user = l.id_pengguna_terlapor
     LEFT JOIN booking b ON b.id_booking = l.id_booking
     LEFT JOIN room r ON r.id_room = b.id_room
     WHERE l.id_laporan = ?';
$parameter = [$idLaporan];
if (!$admin) {
    $sql .= ' AND (l.id_pelapor = ? OR l.id_pengguna_terlapor = ?)';
    $parameter[] = (int) $pengguna['id_user'];
    $parameter[] = (int) $pengguna['id_user'];
}
$stmt = $pdo->prepare($sql . ' LIMIT 1');
$stmt->execute($parameter);
$laporan = $stmt->fetch();
if (!$laporan) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
$stmt = $pdo->prepare(
    'SELECT l.*, u.nama_lengkap AS nama_pelaku
     FROM laporan_status_log l
     LEFT JOIN users u ON u.id_user = l.id_pelaku
     WHERE l.id_laporan = ? ORDER BY l.created_at ASC, l.id_log ASC'
);
$stmt->execute([$idLaporan]);
$riwayat = $stmt->fetchAll();
$stmt = $pdo->prepare(
    'SELECT d.*, u.nama_lengkap AS nama_penanggung, a.nama_lengkap AS nama_admin
     FROM denda d
     JOIN users u ON u.id_user = d.id_user
     JOIN users a ON a.id_user = d.ditetapkan_oleh
     WHERE d.id_laporan = ? LIMIT 1'
);
$stmt->execute([$idLaporan]);
$denda = $stmt->fetch() ?: null;
$statusOpsi = match ((string) $laporan['status']) {
    'Menunggu' => ['Menunggu', 'Diproses'],
    'Diproses' => ['Diproses', 'Selesai'],
    default => ['Selesai'],
};

halaman_mulai('Detail laporan ' . (string) $laporan['kode'], 'page-dashboard page-reporting', ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css', '/assets/css/pages/pelaporan.css']);
?>
<div class="app">
    <?= sidebar('laporan-daftar') ?>
    <div class="app__main">
        <?= topbar('Detail laporan') ?>
        <main class="content">
            <?php if (!$admin): ?><span hidden data-mark-report-read="<?= (int) $laporan['id_laporan'] ?>"></span><?php endif; ?>
            <nav class="booking-breadcrumb" aria-label="Breadcrumb"><a href="<?= e(url('laporan-daftar')) ?>">Kembali ke daftar laporan</a><?= ikon('chevron-right', 'icon icon--sm') ?><span aria-current="page"><?= e((string) $laporan['kode']) ?></span></nav>
            <?= flash_render() ?>
            <div class="reporting-heading report-detail-heading">
                <div><p class="content__date"><?= $admin ? 'PEMERIKSAAN LAPORAN' : 'LAPORAN ANDA' ?></p><h1 class="content__greeting">Laporan <?= e((string) $laporan['kode']) ?></h1><p class="content__lead"><?= e((string) $laporan['kategori']) ?><?php if ($laporan['kode_booking']): ?> · #<?= e((string) $laporan['kode_booking']) ?> (Ruang <?= e((string) $laporan['nama_ruangan']) ?>)<?php else: ?> · Tanpa kaitan pemesanan<?php endif; ?></p></div>
                <span class="report-status report-status--large <?= e(laporan_status_class((string) $laporan['status'])) ?>"><?= e((string) $laporan['status']) ?></span>
            </div>

            <div class="report-detail-grid">
                <section class="report-detail-card">
                    <div class="report-card-title"><span class="report-card__icon report-card__icon--list"><?= ikon('file-text', 'icon') ?></span><div><h2>Informasi laporan</h2><p>Dibuat <?= e(tanggal_singkat((string) $laporan['created_at'])) ?></p></div></div>
                    <dl class="report-facts">
                        <div><dt>Pelapor</dt><dd><?= $laporan['peran_pelapor'] === 'Admin' ? 'Admin (' . e((string) $laporan['nama_pelapor']) . ')' : 'Pengguna (' . e((string) $laporan['nama_pelapor']) . ')' ?></dd></div>
                        <?php if ($admin && $laporan['nama_terlapor']): ?><div><dt>Pengguna terkait</dt><dd><?= e((string) $laporan['nama_terlapor']) ?></dd></div><?php endif; ?>
                        <div><dt>Kategori</dt><dd><?= e((string) $laporan['kategori']) ?></dd></div>
                        <div><dt>Tanggal kejadian</dt><dd><?= e(tanggal_singkat((string) $laporan['tanggal_kejadian'])) ?></dd></div>
                        <div><dt>Dicatat sistem</dt><dd><?= e(tanggal_indonesia((string) $laporan['created_at'])) ?>, <?= e(date('H.i', strtotime((string) $laporan['created_at']))) ?> WIB</dd></div>
                        <?php if ($laporan['kode_booking']): ?><div><dt>Pemesanan terkait</dt><dd><?php if ($admin): ?>#<?= e((string) $laporan['kode_booking']) ?> · Ruang <?= e((string) $laporan['nama_ruangan']) ?><?php else: ?><a href="<?= e(url('detail-pemesanan', ['id' => (int) $laporan['id_booking']])) ?>">#<?= e((string) $laporan['kode_booking']) ?> · Ruang <?= e((string) $laporan['nama_ruangan']) ?></a><?php endif; ?><small><?= e(rentang_jadwal((string) $laporan['booking_mulai'], (string) $laporan['booking_selesai'])) ?></small></dd></div><?php endif; ?>
                        <div class="report-facts__wide"><dt>Deskripsi kejadian</dt><dd><?= nl2br(e((string) $laporan['deskripsi'])) ?></dd></div>
                    </dl>
                    <div class="report-proof">
                        <h3>Bukti dokumentasi</h3>
                        <?php if ($laporan['bukti_path']): ?>
                            <a href="/api/bukti-laporan.php?id=<?= (int) $laporan['id_laporan'] ?>" target="_blank" rel="noopener noreferrer" class="report-proof__link"><?= ikon('image', 'icon icon--sm') ?> Lihat bukti foto <span>(terbatas untuk pihak yang berwenang)</span></a>
                        <?php else: ?>
                            <p>Tidak ada lampiran<?php if ($laporan['kategori'] !== 'Kerusakan'): ?> (opsional untuk kategori ini)<?php endif; ?>.</p>
                        <?php endif; ?>
                    </div>
                    <?php if ($laporan['hasil_tindak_lanjut']): ?><div class="report-outcome"><strong>Hasil tindak lanjut</strong><p><?= nl2br(e((string) $laporan['hasil_tindak_lanjut'])) ?></p></div><?php endif; ?>
                </section>

                <div class="report-detail-side">
                    <section class="report-detail-card report-followup-card">
                        <div class="report-card-title"><span class="report-card__icon report-card__icon--list"><?= ikon('list-checks', 'icon') ?></span><div><h2>Status tindak lanjut</h2><p>Perubahan status dan catatan Admin.</p></div></div>
                        <ol class="report-timeline">
                            <?php foreach ($riwayat as $item): ?>
                                <li><span class="report-timeline__dot"></span><div><strong><?= e((string) $item['status_baru']) ?></strong><p><?= nl2br(e((string) ($item['catatan'] ?? 'Pembaruan status laporan.'))) ?></p><small><?= e($item['nama_pelaku'] ? (string) $item['nama_pelaku'] : (string) $item['peran_pelaku']) ?> · <?= e(tanggal_singkat((string) $item['created_at'])) ?>, <?= e(date('H.i', strtotime((string) $item['created_at']))) ?> WIB</small></div></li>
                            <?php endforeach; ?>
                        </ol>
                    </section>

                    <?php if ($admin && $laporan['status'] !== 'Selesai'): ?>
                        <section class="report-detail-card">
                            <div class="report-card-title"><span class="report-card__icon report-card__icon--damage"><?= ikon('messages-square', 'icon') ?></span><div><h2>Catat tindak lanjut</h2><p>Status laporan hanya dapat bergerak maju.</p></div></div>
                            <form method="post" action="/api/pelaporan.php?action=tindak-lanjut" data-ajax class="report-admin-form">
                                <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="id_laporan" value="<?= (int) $laporan['id_laporan'] ?>">
                                <label class="booking-field"><span>Status</span><select name="status" required><?php foreach ($statusOpsi as $status): ?><option value="<?= e($status) ?>" <?= $status === $laporan['status'] ? 'selected' : '' ?>><?= e($status) ?></option><?php endforeach; ?></select></label>
                                <label class="booking-field"><span>Catatan / hasil tindak lanjut</span><textarea name="catatan" rows="4" maxlength="5000" placeholder="Catatan wajib diisi untuk menyelesaikan laporan."></textarea><small class="booking-field__error" data-pesan hidden></small></label>
                                <div class="alert" data-form-alert hidden></div>
                                <button class="btn btn--primary btn--block" type="submit">Simpan tindak lanjut</button>
                            </form>
                        </section>
                    <?php endif; ?>

                    <?php if ($admin && $laporan['peran_pelapor'] === 'Admin' && $laporan['id_pengguna_terlapor'] !== null): ?>
                        <section class="report-detail-card report-fine-panel">
                            <div class="report-card-title"><span class="report-card__icon report-card__icon--fine"><?= ikon('receipt-text', 'icon') ?></span><div><h2>Penetapan denda terkait</h2><p>Denda terpisah dari tagihan pemesanan.</p></div></div>
                            <?php if ($denda): ?>
                                <div class="report-fine-summary"><span class="report-status <?= $denda['status'] === 'Lunas' ? 'is-complete' : 'is-waiting' ?>"><?= e((string) $denda['status']) ?></span><strong><?= e(rupiah((string) $denda['nominal'])) ?></strong><p><?= nl2br(e((string) $denda['alasan'])) ?></p><small>Ditetapkan <?= e((string) $denda['nama_admin']) ?> · <?= e(tanggal_singkat((string) $denda['created_at'])) ?></small></div>
                                <?php if ($denda['status'] !== 'Lunas'): ?>
                                    <a class="btn btn--primary btn--sm" href="<?= e(url('admin-denda-catat', ['id' => (int) $denda['id_denda']])) ?>">Catat pembayaran</a>
                                <?php endif; ?>
                            <?php elseif ($laporan['status'] === 'Menunggu'): ?>
                                <p class="report-help-note">Proses dan verifikasi laporan terlebih dahulu. Denda tidak tersedia pada antrean awal.</p>
                            <?php else: ?>
                                <form method="post" action="/api/pelaporan.php?action=tetapkan-denda" data-ajax class="report-admin-form">
                                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="id_laporan" value="<?= (int) $laporan['id_laporan'] ?>">
                                    <?php if ($laporan['kategori'] === 'Keterlambatan'): ?>
                                        <p class="report-help-note">Nominal dihitung otomatis dari tarif per jam saat pemesanan disetujui × jam keterlambatan. Toleransi 15 menit dikurangkan lebih dulu, lalu jam dibulatkan ke atas.</p>
                                        <input type="hidden" name="nominal" value="0">
                                    <?php else: ?>
                                        <p class="report-help-note">Tetapkan nominal manual hanya jika pelanggaran telah terbukti.</p>
                                        <label class="booking-field"><span>Nominal denda</span><input type="number" name="nominal" min="1" max="9999999999" step="1" required placeholder="Contoh: 250000"></label>
                                    <?php endif; ?>
                                    <label class="booking-field"><span>Alasan tertulis</span><textarea name="alasan" rows="4" maxlength="2000" required placeholder="Jelaskan dasar dan rincian denda."></textarea></label>
                                    <label class="report-confirm"><input type="checkbox" name="terbukti" value="1" required><span>Saya sudah memeriksa bukti dan memastikan pelanggaran terbukti.</span></label>
                                    <div class="alert" data-form-alert hidden></div>
                                    <button class="btn btn--primary btn--block" type="submit">Tetapkan denda</button>
                                </form>
                            <?php endif; ?>
                        </section>
                    <?php elseif ($denda): ?>
                        <section class="report-detail-card report-fine-panel"><div class="report-card-title"><span class="report-card__icon report-card__icon--fine"><?= ikon('receipt-text', 'icon') ?></span><div><h2>Denda terkait laporan</h2><p><?= e((string) $denda['status']) ?> · <?= e(rupiah((string) $denda['nominal'])) ?></p></div></div><p><?= nl2br(e((string) $denda['alasan'])) ?></p><?php if ($denda['status'] === 'Lunas'): ?><p class="report-help-note">Denda yang sudah Lunas tidak dapat dikembalikan.</p><?php else: ?><p class="report-help-note">Pembayaran denda dicatat Admin setelah pembayaran diterima.</p><?php endif; ?><?php if ($admin && $denda['status'] !== 'Lunas'): ?><a class="btn btn--primary btn--sm" href="<?= e(url('admin-denda-catat', ['id' => (int) $denda['id_denda']])) ?>">Catat pembayaran</a><?php endif; ?></section>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
