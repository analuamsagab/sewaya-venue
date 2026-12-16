<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$pdo = db();
$tab = is_string($_GET['tab'] ?? null) ? (string) $_GET['tab'] : 'tagihan';
if (!in_array($tab, ['tagihan', 'denda', 'qris'], true)) {
    $tab = 'tagihan';
}
$filter = is_string($_GET['status'] ?? null) ? (string) $_GET['status'] : 'semua';
if (!in_array($filter, ['semua', 'belum', 'menunggu', 'lunas'], true)) {
    $filter = 'semua';
}

$qris = pembayaran_qris_pengaturan($pdo);
$qrisUrl = pembayaran_qris_gambar_url($qris['gambar']);

$ringkasanTagihan = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(p.status = 'Lunas'), 0) AS lunas,
            COALESCE(SUM(p.status <> 'Lunas'), 0) AS belum,
            COALESCE(SUM(p.status <> 'Lunas' AND b.status = 'Dibatalkan'), 0) AS dibatalkan
     FROM booking_payment p JOIN booking b ON b.id_booking = p.id_booking"
)->fetch() ?: [];

$judulHalaman = match ($tab) {
    'denda' => 'Denda & Ganti Rugi',
    'qris' => 'Pengaturan QRIS',
    default => 'Pengelolaan Pembayaran',
};
$leadHalaman = match ($tab) {
    'denda' => 'Catat pembayaran sanksi yang sudah ditetapkan dari laporan admin.',
    'qris' => 'Kelola nama merchant dan gambar QRIS yang ditampilkan kepada pengguna.',
    default => 'Pantau status tagihan pemesanan, riwayat pembayaran, dan pembayaran denda secara terpisah.',
};

$kondisi = [];
$parameter = [];
if ($filter === 'belum') {
    $kondisi[] = "p.status = 'Belum Dibayar'";
} elseif ($filter === 'menunggu') {
    $kondisi[] = "p.status = 'Menunggu Pembayaran'";
} elseif ($filter === 'lunas') {
    $kondisi[] = "p.status = 'Lunas'";
}
$sql =
    'SELECT p.id_payment, p.nominal, p.status, p.batas_bayar, p.lunas_at,
            b.id_booking, b.kode, b.status AS status_booking, b.mulai, b.selesai,
            u.nama_lengkap AS nama_pemesan, r.nama AS nama_ruangan
     FROM booking_payment p
     JOIN booking b ON b.id_booking = p.id_booking
     JOIN users u ON u.id_user = b.id_user
     JOIN room r ON r.id_room = b.id_room';
if ($kondisi !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $kondisi);
}
$sql .= ' ORDER BY p.created_at DESC, p.id_payment DESC LIMIT 100';
$stmt = $pdo->prepare($sql);
$stmt->execute($parameter);
$daftarTagihan = $stmt->fetchAll();

$daftarDenda = $pdo->query(
    'SELECT d.id_denda, d.nominal, d.alasan, d.status, d.created_at, d.lunas_at,
            l.kode AS kode_laporan, l.kategori, b.kode AS kode_booking,
            u.nama_lengkap AS nama_pengguna
     FROM denda d
     JOIN laporan l ON l.id_laporan = d.id_laporan
     JOIN users u ON u.id_user = d.id_user
     LEFT JOIN booking b ON b.id_booking = l.id_booking
     ORDER BY FIELD(d.status, \'Belum Dibayar\', \'Lunas\'), d.created_at DESC
     LIMIT 100'
)->fetchAll();

halaman_mulai(
    $judulHalaman,
    'page-dashboard page-admin-evaluasi',
    [
        '/assets/css/pages/dashboard.css',
        '/assets/css/pages/pemesanan.css',
        '/assets/css/pages/pelaporan.css',
        '/assets/css/pages/admin-pemesanan.css',
        '/assets/css/pages/admin-evaluasi.css',
    ]
);
?>
<div class="app">
    <?= sidebar('admin-pembayaran') ?>
    <div class="app__main">
        <?= topbar($judulHalaman) ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('dashboard')) ?>">Dashboard</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <?php if ($tab === 'tagihan'): ?>
                    <span aria-current="page">Pembayaran</span>
                <?php else: ?>
                    <a href="<?= e(url('admin-pembayaran')) ?>">Pembayaran</a>
                    <?= ikon('chevron-right', 'icon icon--sm') ?>
                    <span aria-current="page"><?= e($judulHalaman) ?></span>
                <?php endif; ?>
            </nav>

            <div class="admin-page-head">
                <div>
                    <p class="content__date"><?= e(mb_strtoupper($judulHalaman)) ?></p>
                    <h1 class="admin-page-head__title"><?= e($judulHalaman) ?></h1>
                    <p class="content__lead"><?= e($leadHalaman) ?></p>
                </div>
            </div>

            <nav class="eval-tabs" aria-label="Bagian pembayaran">
                <a class="eval-tab<?= $tab === 'tagihan' ? ' is-active' : '' ?>" href="<?= e(url('admin-pembayaran', ['tab' => 'tagihan'])) ?>" <?= $tab === 'tagihan' ? 'aria-current="page"' : '' ?>>Tagihan Pemesanan</a>
                <a class="eval-tab<?= $tab === 'denda' ? ' is-active' : '' ?>" href="<?= e(url('admin-pembayaran', ['tab' => 'denda'])) ?>" <?= $tab === 'denda' ? 'aria-current="page"' : '' ?>>Denda &amp; Ganti Rugi</a>
                <a class="eval-tab<?= $tab === 'qris' ? ' is-active' : '' ?>" href="<?= e(url('admin-pembayaran', ['tab' => 'qris'])) ?>" <?= $tab === 'qris' ? 'aria-current="page"' : '' ?>>Pengaturan QRIS</a>
            </nav>

            <?= flash_render() ?>

            <?php if ($tab === 'tagihan'): ?>
                <section class="eval-cards" aria-label="Ringkasan tagihan">
                    <article class="eval-card"><span>Total tagihan</span><strong><?= (int) ($ringkasanTagihan['total'] ?? 0) ?></strong><small>Seluruh tagihan pemesanan</small></article>
                    <article class="eval-card eval-card--success"><span>Lunas</span><strong><?= (int) ($ringkasanTagihan['lunas'] ?? 0) ?></strong><small>Pembayaran berhasil tercatat</small></article>
                    <article class="eval-card eval-card--attention"><span>Belum lunas</span><strong><?= (int) ($ringkasanTagihan['belum'] ?? 0) ?></strong><small>Termasuk <?= (int) ($ringkasanTagihan['dibatalkan'] ?? 0) ?> pemesanan dibatalkan</small></article>
                </section>

                <div class="eval-section-head">
                    <div><h2>Daftar Pembayaran</h2><p>Pembayaran pemesanan dicatat otomatis melalui QRIS simulasi.</p></div>
                    <span class="report-list-count">Menampilkan <?= count($daftarTagihan) ?> tagihan</span>
                </div>

                <nav class="admin-tabs" aria-label="Filter status pembayaran" style="border:0;padding:0 0 15px;">
                    <?php foreach (['semua' => 'Semua', 'belum' => 'Belum Dibayar', 'menunggu' => 'Menunggu Pembayaran', 'lunas' => 'Lunas'] as $nilai => $label): ?>
                        <a class="admin-tab<?= $filter === $nilai ? ' is-active' : '' ?>" href="<?= e(url('admin-pembayaran', ['tab' => 'tagihan', 'status' => $nilai])) ?>" <?= $filter === $nilai ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
                    <?php endforeach; ?>
                </nav>

                <section class="eval-panel eval-table-panel">
                    <?php if ($daftarTagihan === []): ?>
                        <div class="eval-empty">Belum ada tagihan pemesanan yang tercatat.</div>
                    <?php else: ?>
                        <div class="report-table-scroll">
                            <table class="report-table">
                                <thead><tr><th scope="col">Tagihan / Pemesanan</th><th scope="col">Pemesan</th><th scope="col">Total Tagihan</th><th scope="col">Pembayaran</th><th scope="col">Batas Bayar / Waktu Lunas</th><th scope="col">Aksi</th></tr></thead>
                                <tbody>
                                    <?php foreach ($daftarTagihan as $tagihan): ?>
                                        <?php $dibatalkan = (string) $tagihan['status_booking'] === 'Dibatalkan'; ?>
                                        <tr>
                                            <td><strong class="eval-code"><?= e(admin_evaluasi_nomor_tagihan((string) $tagihan['kode'])) ?></strong><small><?= e((string) $tagihan['kode']) ?></small></td>
                                            <td><strong><?= e((string) $tagihan['nama_pemesan']) ?></strong><small><?= e((string) $tagihan['nama_ruangan']) ?></small></td>
                                            <td><span class="eval-amount"><?= e(rupiah((string) $tagihan['nominal'])) ?></span></td>
                                            <td><span class="report-status <?= e(admin_evaluasi_status_kelas((string) $tagihan['status'])) ?>"><?= e((string) $tagihan['status']) ?></span></td>
                                            <td>
                                                <strong><?= e(admin_evaluasi_waktu((string) ($tagihan['lunas_at'] ?? $tagihan['batas_bayar']))) ?></strong>
                                                <small><?= $tagihan['lunas_at'] ? 'Waktu lunas' : 'Batas pembayaran' ?></small>
                                                <?php if ($dibatalkan): ?><small class="eval-cell-danger">Pemesanan dibatalkan</small><?php endif; ?>
                                            </td>
                                            <td><div class="eval-actions"><a class="btn btn--quiet btn--sm" href="<?= e(url('admin-pembayaran-detail', ['id' => (int) $tagihan['id_payment']])) ?>">Lihat detail</a></div></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

            <?php elseif ($tab === 'denda'): ?>
                <aside class="eval-notice">
                    <?= ikon('info', 'icon icon--sm') ?>
                    <div><strong>Tagihan sanksi terpisah dari tagihan pemesanan.</strong><br>Pembayaran denda atau ganti rugi dicatat oleh Admin. Statusnya tidak memengaruhi status pemesanan.</div>
                </aside>

                <div class="eval-section-head">
                    <div><h2>Daftar Denda &amp; Ganti Rugi</h2><p>Sanksi yang telah ditetapkan berdasarkan laporan.</p></div>
                </div>

                <section class="eval-panel eval-table-panel">
                    <?php if ($daftarDenda === []): ?>
                        <div class="eval-empty">Belum ada denda atau ganti rugi yang ditetapkan.</div>
                    <?php else: ?>
                        <div class="report-table-scroll">
                            <table class="report-table">
                                <thead><tr><th scope="col">Tagihan / Laporan</th><th scope="col">Pemesan</th><th scope="col">Jenis Sanksi</th><th scope="col">Nominal</th><th scope="col">Status Pembayaran</th><th scope="col">Aksi</th></tr></thead>
                                <tbody>
                                    <?php foreach ($daftarDenda as $denda): ?>
                                        <tr>
                                            <td><strong class="eval-code"><?= e(admin_evaluasi_nomor_denda((int) $denda['id_denda'], (string) $denda['kategori'])) ?></strong><small><?= e((string) $denda['kode_laporan']) ?></small></td>
                                            <td><strong><?= e((string) $denda['nama_pengguna']) ?></strong><small><?= $denda['kode_booking'] ? e((string) $denda['kode_booking']) : 'Tanpa pemesanan' ?></small></td>
                                            <td><?= e(admin_evaluasi_jenis_sanksi((string) $denda['kategori'])) ?><small class="eval-cell-note"><?= e((string) $denda['kategori']) ?></small></td>
                                            <td><span class="eval-amount"><?= e(rupiah((string) $denda['nominal'])) ?></span></td>
                                            <td><span class="report-status <?= e(admin_evaluasi_status_kelas((string) $denda['status'])) ?>"><?= e((string) $denda['status']) ?></span><?php if ($denda['lunas_at']): ?><small class="eval-cell-note"><?= e(admin_evaluasi_waktu((string) $denda['lunas_at'])) ?></small><?php endif; ?></td>
                                            <td>
                                                <div class="eval-actions">
                                                    <?php if ($denda['status'] === 'Belum Dibayar'): ?>
                                                        <a class="btn btn--primary btn--sm" href="<?= e(url('admin-denda-catat', ['id' => (int) $denda['id_denda']])) ?>">Catat pembayaran</a>
                                                    <?php else: ?>
                                                        <span class="muted">Tercatat</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

            <?php else: ?>
                <div class="eval-qris-grid">
                    <section class="eval-panel">
                        <div class="eval-panel__title">
                            <div><h2>Informasi QRIS Aktif</h2><p>Informasi ini digunakan untuk simulasi; sistem tidak terhubung ke payment gateway.</p></div>
                        </div>
                        <dl class="eval-qris-facts">
                            <div><dt>Nama merchant</dt><dd><?= e($qris['nama_merchant']) ?></dd></div>
                            <div><dt>Gambar QRIS</dt><dd><?= $qrisUrl !== null ? e(basename($qris['gambar'])) : 'Belum diunggah' ?></dd></div>
                            <div><dt>Terakhir diperbarui</dt><dd><?= e(admin_evaluasi_waktu($qris['diperbarui'])) ?></dd></div>
                        </dl>

                        <form class="profile-form eval-qris-form" method="post" action="/api/admin-pembayaran.php?action=qris-simpan" enctype="multipart/form-data" data-ajax novalidate>
                            <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                            <?= kolom_input([
                                'name' => 'nama_merchant',
                                'label' => 'Nama merchant',
                                'nilai' => $qris['nama_merchant'],
                                'maks' => 100,
                                'wajib' => true,
                                'hint' => 'Nama ini tampil pada halaman pembayaran pengguna.',
                            ]) ?>
                            <div class="field">
                                <label class="field__label" for="gambar_qris">Gambar QRIS</label>
                                <input class="input" id="gambar_qris" name="gambar_qris" type="file" accept="image/jpeg,image/png,image/webp">
                                <p class="field__hint">JPG, PNG, atau WebP maksimal 2 MB.<?= $qrisUrl !== null ? ' Biarkan kosong untuk mempertahankan gambar saat ini.' : ' Gambar wajib diunggah sebelum QRIS dapat ditampilkan.' ?></p>
                            </div>
                            <div class="profile-form__footer">
                                <div class="profile-form__alert" data-form-alert role="alert" hidden></div>
                                <div class="profile-form__actions">
                                    <button class="btn btn--primary" type="submit">Simpan Informasi QRIS</button>
                                </div>
                            </div>
                        </form>
                    </section>

                    <aside class="eval-panel">
                        <div class="eval-panel__title"><div><h2>Pratinjau untuk Pengguna</h2><p>Nama merchant dan gambar tampil di halaman pembayaran.</p></div></div>
                        <div class="eval-qris-preview">
                            <strong><?= e($qris['nama_merchant']) ?></strong>
                            <?php if ($qrisUrl !== null): ?>
                                <img src="<?= e($qrisUrl) ?>" alt="Pratinjau gambar QRIS merchant">
                            <?php else: ?>
                                <span class="eval-qris-preview__placeholder"><?= ikon('qr-code', 'icon icon--lg') ?></span>
                            <?php endif; ?>
                            <small>ILUSTRASI QRIS SIMULASI<br>Tidak dapat digunakan untuk transaksi nyata.</small>
                        </div>
                    </aside>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
