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
$items = admin_pemesanan_item($pdo, (int) $idBooking);
$blokir = $booking['status'] === 'Menunggu'
    ? admin_pemesanan_periksa($pdo, $booking, $items)
    : [];
$itemsButuhHarga = admin_pemesanan_item_perlu_harga($items);
$idPerluHarga = array_fill_keys(array_map(static fn (array $item): int => (int) $item['id_booking_item'], $itemsButuhHarga), true);
$jumlahItemLama = 0;
$jumlahItemTetap = 0;
foreach ($items as $item) {
    if ((string) $item['jenis'] !== 'vendor_luar' && $item['subtotal_snapshot'] !== null) {
        $jumlahItemLama += (int) round((float) $item['subtotal_snapshot']);
    }
    if (!isset($idPerluHarga[(int) $item['id_booking_item']])
        && (string) $item['jenis'] !== 'vendor_luar'
        && $item['subtotal_snapshot'] !== null) {
        $jumlahItemTetap += (int) round((float) $item['subtotal_snapshot']);
    }
}
$sewaSnapshot = $booking['nilai_sewa_snapshot'] === null
    ? max(0, (int) round((float) $booking['total_biaya']) - $jumlahItemLama)
    : (int) round((float) $booking['nilai_sewa_snapshot']);
$diskonSnapshot = (int) round((float) ($booking['nilai_diskon_snapshot'] ?? 0));
$layananSnapshot = (int) round((float) ($booking['biaya_layanan_snapshot'] ?? 0));
$subtotalSementara = max(0, $sewaSnapshot - $diskonSnapshot) + $layananSnapshot + $jumlahItemTetap;
$vendorLuar = false;
foreach ($items as $item) {
    if ((string) $item['jenis'] === 'vendor_luar') {
        $vendorLuar = true;
    }
}

$stmt = $pdo->prepare(
    'SELECT status_lama, status_baru, pelaku, catatan, created_at
     FROM booking_status_log WHERE id_booking = ? ORDER BY created_at ASC, id_log ASC'
);
$stmt->execute([(int) $idBooking]);
$logStatus = $stmt->fetchAll();
$stmt = $pdo->prepare(
    'SELECT id_ticket, checked_in_at, checked_in_by, checked_out_at,
            checked_out_by, email_status, email_attempts, email_sent_at
     FROM booking_ticket WHERE id_booking = ? LIMIT 1'
);
$stmt->execute([(int) $idBooking]);
$tiket = $stmt->fetch() ?: null;
$statusTampilan = booking_status_tampilan(array_merge($booking, $tiket ?? []));
$logPembayaran = [];
if ($booking['id_payment'] ?? false) {
    $stmt = $pdo->prepare(
        'SELECT l.status_lama, l.status_baru, l.pelaku, l.catatan, l.created_at
         FROM booking_payment_status_log l
         JOIN booking_payment p ON p.id_payment = l.id_payment
         WHERE p.id_booking = ? ORDER BY l.created_at ASC, l.id_log ASC'
    );
    $stmt->execute([(int) $idBooking]);
    $logPembayaran = $stmt->fetchAll();
}

$status = (string) $booking['status'];
$menunggu = $status === 'Menunggu';
$notifikasi = 0;
halaman_mulai(
    'Detail pemesanan ' . (string) $booking['kode'],
    'page-dashboard page-admin-booking-detail',
    ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css', '/assets/css/pages/admin-pemesanan.css', '/assets/css/pages/ticket.css']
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
                <span aria-current="page">#<?= e((string) $booking['kode']) ?></span>
            </nav>

            <div class="admin-detail-head">
                <div>
                    <p class="content__date">DETAIL &amp; PEMERIKSAAN PEMESANAN</p>
                    <h1 class="admin-page-head__title">#<?= e((string) $booking['kode']) ?></h1>
                    <p class="content__lead">Diajukan <?= e(tanggal_indonesia((string) $booking['created_at'])) ?> · Pemesan <?= e((string) $booking['nama_pemesan']) ?></p>
                </div>
                <div class="admin-detail-head__status">
                    <?= pil_status($statusTampilan) ?>
                    <?= pil_status_pembayaran(isset($booking['status_pembayaran']) ? (string) $booking['status_pembayaran'] : null) ?>
                </div>
            </div>

            <?php if ($menunggu): ?>
                <section class="admin-checks<?= $blokir !== [] ? ' admin-checks--blocked' : '' ?>" aria-labelledby="admin-checks-title">
                    <div class="admin-checks__heading">
                        <?= ikon($blokir === [] ? 'circle-check' : 'circle-alert', 'icon') ?>
                        <div>
                            <h2 id="admin-checks-title"><?= $blokir === [] ? 'Pemeriksaan awal lolos' : 'Persetujuan diblokir' ?></h2>
                            <p><?= $blokir === [] ? 'Kondisi saat ini memenuhi pemeriksaan ruangan, jadwal, kapasitas, dan stok.' : 'Perbaiki kondisi operasional terlebih dahulu atau tolak permintaan dengan alasan.' ?></p>
                        </div>
                    </div>
                    <?php if ($blokir !== []): ?>
                        <ul>
                            <?php foreach ($blokir as $pesan): ?><li><?= e($pesan) ?></li><?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <div class="admin-detail-grid">
                <div class="admin-detail-main">
                    <section class="booking-panel admin-detail-panel">
                        <div class="admin-panel-heading">
                            <h2>Data pemesan &amp; kebutuhan ruangan</h2>
                            <span>Pemesan: <?= e((string) $booking['nama_pemesan']) ?></span>
                        </div>
                        <dl class="booking-facts">
                            <div><dt>Ruangan</dt><dd><?= e((string) $booking['nama_ruangan']) ?> · Kapasitas <?= (int) $booking['kapasitas_ruangan'] ?> orang</dd></div>
                            <div><dt>Status ruangan</dt><dd><?= e((string) $booking['status_ruangan']) ?></dd></div>
                            <div><dt>Tanggal penggunaan</dt><dd><?= e(rentang_tanggal((string) $booking['mulai'], (string) $booking['selesai'])) ?></dd></div>
                            <div><dt>Waktu</dt><dd><?= e(jam_rentang((string) $booking['mulai'], (string) $booking['selesai'])) ?></dd></div>
                            <div><dt>Jumlah peserta</dt><dd><?= (int) $booking['jumlah_peserta'] ?> orang</dd></div>
                            <div><dt>Keperluan</dt><dd><?= nl2br(e((string) ($booking['keperluan'] ?? '—'))) ?></dd></div>
                            <div><dt>Email pemesan</dt><dd><?= e((string) $booking['email_pemesan']) ?></dd></div>
                        </dl>
                    </section>

                    <section class="booking-panel admin-detail-panel" aria-labelledby="admin-items-title">
                        <div class="admin-panel-heading">
                            <h2 id="admin-items-title">Add-on, konsumsi &amp; vendor</h2>
                            <span>Harga pilihan yang perlu ditinjau ditetapkan untuk pesanan ini saja.</span>
                        </div>
                        <?php if ($items === []): ?>
                            <p class="admin-no-items">Tidak ada opsi tambahan pada pemesanan ini.</p>
                        <?php else: ?>
                            <div class="admin-item-list">
                                <?php foreach ($items as $item): ?>
                                    <?php
                                    $idItem = (int) $item['id_booking_item'];
                                    $jenis = (string) $item['jenis'];
                                    $metadata = json_decode((string) ($item['metadata'] ?? ''), true);
                                    $metadata = is_array($metadata) ? $metadata : [];
                                    $butuhInput = isset($idPerluHarga[$idItem]);
                                    $hargaReferensi = $item['harga_satuan_snapshot'] === null
                                        ? null
                                        : (int) round((float) $item['harga_satuan_snapshot']);
                                    ?>
                                    <article class="admin-item-card">
                                        <div class="admin-item-card__description">
                                            <strong><?= e((string) $item['nama_snapshot']) ?></strong>
                                            <small>
                                                <?= (int) $item['jumlah'] ?><?= $item['satuan_snapshot'] ? ' ' . e((string) $item['satuan_snapshot']) : '' ?>
                                                <?php if (!empty($metadata['permintaan'])): ?> · <?= e((string) $metadata['permintaan']) ?><?php endif; ?>
                                                <?php if (!empty($metadata['vendor_nama'])): ?> · <?= e((string) $metadata['vendor_nama']) ?><?php endif; ?>
                                            </small>
                                            <?php if (!empty($metadata['layanan'])): ?><small><?= e((string) $metadata['layanan']) ?></small><?php endif; ?>
                                        </div>
                                        <?php if ($menunggu && $butuhInput): ?>
                                            <label class="admin-price-field" for="price-item-<?= $idItem ?>">
                                                <span>Harga final<?= in_array($jenis, ['konsumsi'], true) ? ' / porsi' : ($jenis === 'corkage' ? ' / pemesanan' : ' / ' . e((string) ($item['satuan_snapshot'] ?? 'unit'))) ?></span>
                                                <?php if ($hargaReferensi !== null): ?><small>Referensi saat pesanan dibuat: <?= e(rupiah($hargaReferensi)) ?><?= $jenis === 'konsumsi' ? ' / porsi' : '' ?> · bukan harga final</small><?php endif; ?>
                                                <div class="admin-price-field__input">
                                                    <span>Rp</span>
                                                    <input id="price-item-<?= $idItem ?>" name="harga_item_<?= $idItem ?>"
                                                           type="number" min="0" max="9999999999" step="1" inputmode="numeric"
                                                           required data-admin-price data-quantity="<?= (int) $item['jumlah'] ?>"
                                                           form="admin-approve-form" placeholder="0">
                                                </div>
                                            </label>
                                        <?php elseif ($jenis === 'vendor_luar'): ?>
                                            <span class="admin-item-price admin-item-price--note">Jasa vendor dibayar langsung</span>
                                        <?php elseif (in_array($jenis, ['addon', 'custom_addon'], true) && !$menunggu && $status !== 'Disetujui'): ?>
                                            <div class="admin-item-price">
                                                <small><?= $hargaReferensi === null ? 'Tidak ada harga final' : 'Referensi katalog ' . e(rupiah($hargaReferensi)) . ' · belum final' ?></small>
                                                <strong>Pemesanan tidak disetujui</strong>
                                            </div>
                                        <?php else: ?>
                                            <div class="admin-item-price">
                                                <small><?= $hargaReferensi === null ? 'Belum bertarif' : e(rupiah($hargaReferensi)) . ' / ' . e((string) ($item['satuan_snapshot'] ?? 'unit')) ?></small>
                                                <strong><?= $item['subtotal_snapshot'] === null ? 'Menunggu harga Admin' : e(rupiah((string) $item['subtotal_snapshot'])) ?></strong>
                                            </div>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($vendorLuar): ?>
                            <aside class="admin-vendor-note">
                                Layanan vendor luar tidak ditagihkan melalui VELORA. Hanya corkage fee bila berlaku yang masuk ke total pemesanan.
                            </aside>
                        <?php endif; ?>
                    </section>

                    <?php if ($status === 'Disetujui' && $booking['status_pembayaran'] === 'Lunas'): ?>
                        <section class="booking-panel admin-detail-panel ticket-admin-panel" aria-labelledby="admin-ticket-title">
                            <div class="admin-panel-heading">
                                <h2 id="admin-ticket-title">Check-in &amp; check-out</h2>
                                <span>Tiket masuk hanya dapat dipindai satu kali.</span>
                            </div>
                            <?php if ($tiket === null || $tiket['checked_in_at'] === null): ?>
                                <div class="ticket-admin-empty">
                                    <?= ikon('scan-line', 'icon') ?>
                                    <div><strong>Menunggu check-in</strong><p>Validasi QR pemesan dari scanner Admin untuk mencatat waktu masuk.</p></div>
                                    <a class="btn btn--quiet" href="<?= e(url('admin-scan-tiket')) ?>">Buka scanner</a>
                                </div>
                            <?php elseif ($tiket['checked_out_at'] !== null): ?>
                                <div class="ticket-admin-state">
                                    <?= ikon('circle-check', 'icon') ?>
                                    <div><strong>Pemakaian selesai</strong><p>Check-in <?= e(date('d-m-Y H.i', strtotime((string) $tiket['checked_in_at']))) ?> WIB · keluar aktual <?= e(date('d-m-Y H.i', strtotime((string) $tiket['checked_out_at']))) ?> WIB.</p></div>
                                </div>
                            <?php else: ?>
                                <div class="ticket-admin-state">
                                    <?= ikon('clock', 'icon') ?>
                                    <div><strong>Berlangsung</strong><p>Check-in tercatat <?= e(date('d-m-Y H.i', strtotime((string) $tiket['checked_in_at']))) ?> WIB. Catat jam keluar aktual saat penggunaan ruangan selesai.</p></div>
                                </div>
                                <form class="ticket-admin-checkout" method="post" action="/api/tiket.php?action=selesai" data-ajax>
                                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="id_booking" value="<?= (int) $booking['id_booking'] ?>">
                                    <label class="booking-field" for="admin-checkout-time">
                                        <span>Jam keluar aktual</span>
                                        <input id="admin-checkout-time" name="jam_keluar_aktual" type="datetime-local" value="<?= e(date('Y-m-d\TH:i')) ?>" required>
                                        <small>Toleransi keterlambatan dihitung 15 menit setelah waktu selesai terjadwal.</small>
                                    </label>
                                    <div class="alert" data-form-alert hidden></div>
                                    <button class="btn btn--primary" type="submit">Tandai pemesanan Selesai</button>
                                </form>
                            <?php endif; ?>
                        </section>
                    <?php elseif ($status === 'Selesai'): ?>
                        <section class="booking-panel admin-detail-panel ticket-admin-panel" aria-labelledby="admin-ticket-title">
                            <div class="admin-panel-heading"><h2 id="admin-ticket-title">Riwayat penggunaan</h2></div>
                            <div class="ticket-admin-state">
                                <?= ikon('circle-check', 'icon') ?>
                                <div><strong>Selesai</strong><p>Check-in <?= $tiket !== null && $tiket['checked_in_at'] !== null ? e(date('d-m-Y H.i', strtotime((string) $tiket['checked_in_at']))) . ' WIB' : '—' ?> · keluar aktual <?= $booking['jam_keluar_aktual'] !== null ? e(date('d-m-Y H.i', strtotime((string) $booking['jam_keluar_aktual']))) . ' WIB' : '—' ?>.</p><?php if (!empty($booking['terlambat'])): ?><small class="ticket-pass-late">Tercatat terlambat lebih dari toleransi 15 menit.</small><?php endif; ?></div>
                            </div>
                        </section>
                    <?php endif; ?>

                    <?php if ($logStatus !== [] || $logPembayaran !== []): ?>
                        <section class="booking-panel booking-timeline admin-detail-panel">
                            <h2>Riwayat pemesanan</h2>
                            <ol>
                                <?php foreach ($logStatus as $log): ?>
                                    <li><span class="booking-timeline__dot"></span><div>
                                        <strong><?= e((string) $log['status_baru']) ?></strong>
                                        <p><?= e((string) ($log['catatan'] ?? 'Status pemesanan diperbarui.')) ?></p>
                                        <small><?= e((string) ($log['pelaku'] ?? 'Pelaku tidak tercatat')) ?> · <?= e(tanggal_indonesia((string) $log['created_at'])) ?>, <?= e(date('H.i', strtotime((string) $log['created_at']))) ?> WIB</small>
                                    </div></li>
                                <?php endforeach; ?>
                                <?php foreach ($logPembayaran as $log): ?>
                                    <li><span class="booking-timeline__dot"></span><div>
                                        <strong>Pembayaran: <?= e((string) $log['status_baru']) ?></strong>
                                        <p><?= e((string) ($log['catatan'] ?? 'Status pembayaran diperbarui.')) ?></p>
                                        <small><?= e((string) $log['pelaku']) ?> · <?= e(tanggal_indonesia((string) $log['created_at'])) ?>, <?= e(date('H.i', strtotime((string) $log['created_at']))) ?> WIB</small>
                                    </div></li>
                                <?php endforeach; ?>
                            </ol>
                        </section>
                    <?php endif; ?>
                </div>

                <aside class="booking-panel admin-approval-panel" aria-labelledby="admin-invoice-title">
                    <p class="booking-panel__eyebrow">RINCIAN BIAYA</p>
                    <h2 id="admin-invoice-title">Harga &amp; persetujuan</h2>
                    <p class="admin-approval-panel__hint">Sewa dan diskon mengikuti snapshot saat pemesanan dibuat. Harga opsi tambahan final setelah ditetapkan Admin.</p>
                    <dl class="invoice-lines admin-invoice-lines">
                        <div><dt>Sewa ruangan</dt><dd><?= e(rupiah($sewaSnapshot)) ?></dd></div>
                        <?php if ($diskonSnapshot > 0): ?><div><dt>Diskon sewa</dt><dd>−<?= e(rupiah($diskonSnapshot)) ?></dd></div><?php endif; ?>
                        <?php if ($layananSnapshot > 0): ?><div><dt>Biaya layanan</dt><dd><?= e(rupiah($layananSnapshot)) ?></dd></div><?php endif; ?>
                        <?php foreach ($items as $item): ?>
                            <?php
                            $jenis = (string) $item['jenis'];
                            if ($jenis === 'vendor_luar') continue;
                            $idItem = (int) $item['id_booking_item'];
                            $metadata = json_decode((string) ($item['metadata'] ?? ''), true);
                            $metadata = is_array($metadata) ? $metadata : [];
                            ?>
                            <div>
                                <dt><?= e((string) $item['nama_snapshot']) ?> × <?= (int) $item['jumlah'] ?><?php if (!empty($metadata['permintaan'])): ?><small><?= e((string) $metadata['permintaan']) ?></small><?php endif; ?></dt>
                                <dd>
                                    <?php if ($menunggu && isset($idPerluHarga[$idItem])): ?>
                                        <?= in_array($jenis, ['addon', 'custom_addon'], true) ? 'Harga ditetapkan Admin' : 'Menunggu harga final' ?>
                                    <?php elseif (in_array($jenis, ['addon', 'custom_addon'], true) && $status !== 'Disetujui'): ?>Belum ditetapkan
                                    <?php elseif ($item['subtotal_snapshot'] === null): ?>Menunggu harga final
                                    <?php else: ?><?= e(rupiah((string) $item['subtotal_snapshot'])) ?><?php endif; ?>
                                </dd>
                            </div>
                        <?php endforeach; ?>
                        <?php if ($menunggu): ?>
                            <div class="invoice-lines__total" data-admin-total-row><dt data-admin-total-label>Subtotal sementara</dt><dd data-admin-total-preview data-base="<?= $subtotalSementara ?>" data-fixed-items="<?= $jumlahItemTetap ?>"><?= !empty($booking['perlu_penawaran']) ? e(rupiah($subtotalSementara)) : e(rupiah((string) $booking['total_biaya'])) ?></dd></div>
                        <?php elseif ($status === 'Disetujui'): ?>
                            <div class="invoice-lines__total"><dt>Total tagihan final</dt><dd><?= e(rupiah((string) $booking['total_biaya'])) ?></dd></div>
                        <?php else: ?>
                            <div class="invoice-lines__total"><dt>Subtotal saat pengajuan</dt><dd><?= e(rupiah((string) $booking['total_biaya'])) ?></dd></div>
                        <?php endif; ?>
                    </dl>

                    <?php if ($menunggu): ?>
                        <p class="admin-total-note" data-admin-total-note>Isi harga seluruh opsi yang memerlukan penetapan. Total final akan diperbarui sebelum persetujuan.</p>
                        <form id="admin-approve-form" class="admin-approval-actions" method="post" action="/api/admin-pemesanan.php?action=setujui" data-ajax data-admin-price-form>
                            <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id_booking" value="<?= (int) $booking['id_booking'] ?>">
                            <div class="alert" data-form-alert hidden></div>
                            <button class="btn btn--primary btn--block" type="submit" data-admin-blocked="<?= $blokir !== [] ? 'true' : 'false' ?>"<?= $blokir !== [] ? ' disabled aria-disabled="true"' : '' ?>>
                                <?= ikon('check', 'icon icon--sm') ?> Setujui Pemesanan
                            </button>
                        </form>
                        <a class="btn btn--danger-outline btn--block" href="<?= e(url('admin-pemesanan-tolak', ['id' => (int) $booking['id_booking']])) ?>">Tolak Pemesanan</a>
                    <?php elseif ($status === 'Ditolak' && !empty($booking['alasan_penolakan'])): ?>
                        <aside class="admin-reason-note"><strong>Alasan penolakan</strong><p><?= nl2br(e((string) $booking['alasan_penolakan'])) ?></p></aside>
                    <?php elseif ($status === 'Dibatalkan' && !empty($booking['alasan_pembatalan'])): ?>
                        <aside class="admin-reason-note"><strong>Alasan pembatalan</strong><p><?= nl2br(e((string) $booking['alasan_pembatalan'])) ?></p></aside>
                    <?php elseif ($status === 'Disetujui' && $booking['status_pembayaran'] !== 'Lunas' && $booking['batas_bayar'] !== null): ?>
                        <p class="admin-total-note">Batas pembayaran User: <?= e(tanggal_indonesia((string) $booking['batas_bayar'])) ?> · <?= e(date('H.i', strtotime((string) $booking['batas_bayar']))) ?> WIB.</p>
                    <?php elseif ($status === 'Disetujui' && $booking['status_pembayaran'] === 'Lunas'): ?>
                        <span class="booking-paid-label"><?= ikon('circle-check', 'icon icon--sm') ?> Pembayaran Lunas</span>
                    <?php endif; ?>
                </aside>
            </div>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
