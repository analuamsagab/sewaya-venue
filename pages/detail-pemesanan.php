<?php
declare(strict_types=1);

auth_require();
header('Cache-Control: no-store, private');
if (!has_role('User')) {
    redirect('dashboard');
}

$idBooking = pemesanan_integer($_GET['id'] ?? null);
if ($idBooking === false) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

$pdo = db();
$idUser = (int) auth_user()['id_user'];
$stmt = $pdo->prepare('SELECT id_booking FROM booking WHERE id_booking = ? AND id_user = ?');
$stmt->execute([$idBooking, $idUser]);
if (!$stmt->fetchColumn()) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

pemesanan_proses_kedaluwarsa($pdo, (int) $idBooking);
$stmt = $pdo->prepare('SELECT status FROM booking WHERE id_booking = ? AND id_user = ?');
$stmt->execute([$idBooking, $idUser]);
if ($stmt->fetchColumn() === 'Disetujui') {
    pemesanan_pastikan_tagihan($pdo, (int) $idBooking);
    pemesanan_proses_kedaluwarsa($pdo, (int) $idBooking);
}

$stmt = $pdo->prepare(
    'SELECT b.*, r.nama AS nama_ruangan, r.kategori, r.lantai,
            p.id_payment, p.nominal, p.status AS status_pembayaran,
            p.nama_merchant, p.batas_bayar, p.lunas_at,
            t.checked_in_at, t.checked_out_at AS ticket_checked_out_at
     FROM booking b JOIN room r ON r.id_room = b.id_room
     LEFT JOIN booking_payment p ON p.id_booking = b.id_booking
     LEFT JOIN booking_ticket t ON t.id_booking = b.id_booking
     WHERE b.id_booking = ? AND b.id_user = ? LIMIT 1'
);
$stmt->execute([$idBooking, $idUser]);
$booking = $stmt->fetch();
if (!$booking) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}

$ticket = null;
if ($booking['status_pembayaran'] === 'Lunas' && $booking['status'] === 'Disetujui') {
    try {
        // Tiket untuk pembayaran yang sudah ada dibuat saat pemilik membuka detail;
        // email hanya dipicu oleh transisi pembayaran baru menjadi Lunas.
        $ticket = booking_tiket_pastikan($pdo, (int) $booking['id_booking']);
    } catch (Throwable $e) {
        error_log('[VELORA TICKET] Gagal menyiapkan tampilan tiket: ' . $e->getMessage());
    }
} elseif ($booking['status_pembayaran'] === 'Lunas' && $booking['status'] === 'Selesai') {
    try {
        $stmt = $pdo->prepare(
            'SELECT id_ticket, token_hash, token_ciphertext, checked_in_at,
                    checked_out_at, email_status, email_attempts, email_sent_at, email_error
             FROM booking_ticket WHERE id_booking = ? LIMIT 1'
        );
        $stmt->execute([(int) $booking['id_booking']]);
        $storedTicket = $stmt->fetch();
        if ($storedTicket) {
            $tokenTersimpan = booking_tiket_dekripsi((string) $storedTicket['token_ciphertext']);
            if (hash_equals((string) $storedTicket['token_hash'], pemesanan_hash_token($tokenTersimpan))) {
                $ticket = [
                    'token' => $tokenTersimpan,
                    'id_ticket' => (int) $storedTicket['id_ticket'],
                    'checked_in_at' => $storedTicket['checked_in_at'] === null ? null : (string) $storedTicket['checked_in_at'],
                    'checked_out_at' => $storedTicket['checked_out_at'] === null ? null : (string) $storedTicket['checked_out_at'],
                    'email_status' => (string) $storedTicket['email_status'],
                    'email_attempts' => (int) $storedTicket['email_attempts'],
                    'email_sent_at' => $storedTicket['email_sent_at'] === null ? null : (string) $storedTicket['email_sent_at'],
                    'email_error' => $storedTicket['email_error'] === null ? null : (string) $storedTicket['email_error'],
                ];
            }
        }
    } catch (Throwable $e) {
        error_log('[VELORA TICKET] Gagal membaca status tiket: ' . $e->getMessage());
    }
}

$stmt = $pdo->prepare('SELECT nilai, aspek, ulasan, created_at FROM rating WHERE id_booking = ? AND id_user = ? LIMIT 1');
$stmt->execute([(int) $booking['id_booking'], $idUser]);
$rating = $stmt->fetch() ?: null;
$qrTiket = null;
if ($ticket !== null && $booking['status'] === 'Disetujui' && $booking['status_pembayaran'] === 'Lunas'
    && $ticket['checked_in_at'] === null) {
    try {
        $qrTiket = velora_qr_svg(booking_tiket_payload((string) $ticket['token']), 'QR tiket masuk VELORA');
    } catch (Throwable $e) {
        error_log('[VELORA TICKET] Gagal menggambar QR tiket: ' . $e->getMessage());
    }
}
$stmt = $pdo->prepare(
    'SELECT jenis, nama_snapshot, jumlah, satuan_snapshot,
            harga_satuan_snapshot, subtotal_snapshot, perlu_penawaran, metadata
     FROM booking_item WHERE id_booking = ? ORDER BY id_booking_item'
);
$stmt->execute([$idBooking]);
$rincianItem = $stmt->fetchAll();
$durasiJam = (int) ($booking['jumlah_jam'] ?? 0);
if ($durasiJam < 1) {
    $durasiJam = max(1, (int) ((strtotime((string) $booking['selesai']) - strtotime((string) $booking['mulai'])) / 3600));
}

$stmt = $pdo->prepare(
    'SELECT status_lama, status_baru, pelaku, id_pelaku, catatan, created_at
     FROM booking_status_log WHERE id_booking = ? ORDER BY created_at ASC, id_log ASC'
);
$stmt->execute([$idBooking]);
$logPemesanan = $stmt->fetchAll();

$logPembayaran = [];
if ($booking['id_payment'] !== null) {
    $stmt = $pdo->prepare(
        'SELECT status_lama, status_baru, pelaku, id_pelaku, catatan, created_at
         FROM booking_payment_status_log WHERE id_payment = ? ORDER BY created_at ASC, id_log ASC'
    );
    $stmt->execute([(int) $booking['id_payment']]);
    $logPembayaran = $stmt->fetchAll();
}

$bisaMulaiBayar = $booking['status'] === 'Disetujui'
    && $booking['status_pembayaran'] !== 'Lunas'
    && $booking['status_pembayaran'] !== null
    && strtotime((string) $booking['batas_bayar']) > time();
$bisaBatalkan = $booking['status'] === 'Menunggu'
    || ($booking['status'] === 'Disetujui'
        && $booking['status_pembayaran'] !== 'Lunas'
        && strtotime((string) $booking['mulai']) >= strtotime('tomorrow 00:00:00'));
$notifikasi = 0;

halaman_mulai('Detail pemesanan ' . (string) $booking['kode'], 'page-dashboard page-booking-detail', ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css', '/assets/css/pages/ticket.css', '/assets/css/pages/rating.css']);
?>
<div class="app">
    <?= sidebar('pesanan', $notifikasi) ?>
    <div class="app__main">
        <?= topbar('Detail pemesanan') ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('pemesanan')) ?>">Pemesanan saya</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">#<?= e((string) $booking['kode']) ?></span>
            </nav>

            <div class="booking-detail-head">
                <div>
                    <p class="content__date">DETAIL PEMESANAN</p>
                    <h1 class="content__greeting">Ruang <?= e((string) $booking['nama_ruangan']) ?></h1>
                    <p class="content__lead">Nomor pemesanan <strong>#<?= e((string) $booking['kode']) ?></strong></p>
                </div>
                <div class="booking-detail-head__status">
                    <?= pil_status(booking_status_tampilan([
                        'status' => $booking['status'],
                        'checked_in_at' => $ticket['checked_in_at'] ?? $booking['checked_in_at'],
                        'checked_out_at' => $ticket['checked_out_at'] ?? $booking['ticket_checked_out_at'],
                    ])) ?>
                    <?= pil_status_pembayaran(isset($booking['status_pembayaran']) ? (string) $booking['status_pembayaran'] : null) ?>
                </div>
            </div>

            <div class="booking-detail-grid">
                <section class="booking-panel">
                    <h2>Ringkasan pemesanan</h2>
                    <dl class="booking-facts">
                        <div><dt>Ruangan</dt><dd><?= e((string) $booking['nama_ruangan']) ?> · <?= e((string) $booking['kategori']) ?> · Lantai <?= e((string) $booking['lantai']) ?></dd></div>
                        <div><dt>Tanggal</dt><dd><?= e(rentang_tanggal((string) $booking['mulai'], (string) $booking['selesai'])) ?></dd></div>
                        <div><dt>Waktu</dt><dd><?= e(jam_rentang((string) $booking['mulai'], (string) $booking['selesai'])) ?></dd></div>
                        <div><dt>Durasi</dt><dd>
                            <?php if ($booking['jenis_durasi'] === 'per_sesi' && $booking['jenis_sesi'] === 'half_day'): ?>Half-Day <?= e(ucfirst((string) $booking['periode_sesi'])) ?>
                            <?php elseif ($booking['jenis_durasi'] === 'per_sesi'): ?>Full-Day
                            <?php elseif ($booking['jenis_durasi'] === 'multi_hari'): ?>Multi-Hari · <?= (int) ($booking['jumlah_hari'] ?? 0) ?> hari
                            <?php else: ?><?= $durasiJam ?> jam · Per jam<?php endif; ?>
                        </dd></div>
                        <div><dt>Peserta</dt><dd><?= (int) $booking['jumlah_peserta'] ?> orang</dd></div>
                        <div><dt>Keperluan</dt><dd><?= nl2br(e((string) ($booking['keperluan'] ?? '—'))) ?></dd></div>
                        <?php if ($booking['status'] === 'Selesai' && $booking['jam_keluar_aktual'] !== null): ?>
                            <div><dt>Keluar aktual</dt><dd><?= e(tanggal_indonesia((string) $booking['jam_keluar_aktual'])) ?> · <?= e(date('H.i', strtotime((string) $booking['jam_keluar_aktual']))) ?> WIB</dd></div>
                        <?php endif; ?>
                    </dl>
                </section>

                <section class="booking-panel booking-invoice" aria-labelledby="invoice-title">
                    <div class="booking-panel__head">
                        <div>
                            <p class="booking-panel__eyebrow">RINCIAN BIAYA</p>
                            <h2 id="invoice-title">Invoice</h2>
                        </div>
                        <button class="btn btn--quiet booking-print-button" type="button" data-print-invoice>
                            <?= ikon('printer', 'icon icon--sm') ?> Cetak
                        </button>
                    </div>
                    <div class="invoice-brand">
                        <strong><?= e(nama_aplikasi()) ?></strong>
                        <span>Invoice #<?= e((string) $booking['kode']) ?></span>
                    </div>
                    <dl class="invoice-lines">
                        <?php
                        $rentalSnapshot = $booking['nilai_sewa_snapshot'] === null
                            ? (int) $booking['total_biaya']
                            : (int) round((float) $booking['nilai_sewa_snapshot']);
                        ?>
                        <div><dt>Sewa ruangan<?= $booking['jenis_durasi'] === 'per_jam' ? ' · ' . $durasiJam . ' jam' : '' ?></dt><dd><?= e(rupiah($rentalSnapshot)) ?></dd></div>
                        <?php if ((float) ($booking['nilai_diskon_snapshot'] ?? 0) > 0): ?>
                            <div><dt>Diskon sewa (<?= (int) $booking['diskon_persen_snapshot'] ?>%)</dt><dd>−<?= e(rupiah((string) $booking['nilai_diskon_snapshot'])) ?></dd></div>
                        <?php endif; ?>
                        <?php foreach ($rincianItem as $item): ?>
                            <?php
                            $metadata = json_decode((string) ($item['metadata'] ?? ''), true);
                            $metadata = is_array($metadata) ? $metadata : [];
                            $jenisItem = (string) $item['jenis'];
                            $hargaReferensi = $booking['status'] !== 'Disetujui'
                                && in_array($jenisItem, ['addon', 'custom_addon'], true)
                                && $item['harga_satuan_snapshot'] !== null;
                            ?>
                            <div>
                                <dt><?= e((string) $item['nama_snapshot']) ?><?= (int) $item['jumlah'] > 1 ? ' × ' . (int) $item['jumlah'] . ($item['satuan_snapshot'] ? ' ' . e((string) $item['satuan_snapshot']) : '') : '' ?>
                                    <?php if (!empty($metadata['permintaan'])): ?><small><?= e((string) $metadata['permintaan']) ?></small><?php endif; ?>
                                    <?php if (!empty($metadata['vendor_nama'])): ?><small><?= e((string) $metadata['vendor_nama']) ?> · <?= e((string) ($metadata['layanan'] ?? '')) ?></small><?php endif; ?>
                                    <?php if ($hargaReferensi): ?><small>Referensi katalog: <?= e(rupiah((string) $item['harga_satuan_snapshot'])) ?> / <?= e((string) ($item['satuan_snapshot'] ?? 'unit')) ?> · belum final</small><?php endif; ?>
                                </dt>
                                <dd>
                                    <?php if ($jenisItem === 'vendor_luar'): ?>Jasa dibayar langsung ke vendor
                                    <?php elseif (in_array($jenisItem, ['addon', 'custom_addon'], true) && $booking['status'] === 'Menunggu'): ?>Harga final ditetapkan Admin
                                    <?php elseif (in_array($jenisItem, ['addon', 'custom_addon'], true) && $booking['status'] !== 'Disetujui'): ?>Belum ditetapkan
                                    <?php elseif ($item['subtotal_snapshot'] === null): ?>Menunggu penetapan Admin
                                    <?php else: ?><?= e(rupiah((string) $item['subtotal_snapshot'])) ?><?php endif; ?>
                                </dd>
                            </div>
                        <?php endforeach; ?>
                        <?php if ((float) ($booking['biaya_layanan_snapshot'] ?? 0) > 0): ?>
                            <div><dt>Biaya layanan</dt><dd><?= e(rupiah((string) $booking['biaya_layanan_snapshot'])) ?></dd></div>
                        <?php endif; ?>
                        <?php if (!empty($booking['perlu_penawaran']) && $booking['status'] === 'Menunggu'): ?>
                            <div class="invoice-lines__total"><dt>Subtotal sementara</dt><dd><?= e(rupiah((string) $booking['total_biaya'])) ?></dd></div>
                        <?php elseif (!empty($booking['perlu_penawaran'])): ?>
                            <div class="invoice-lines__total"><dt>Subtotal saat pengajuan</dt><dd><?= e(rupiah((string) $booking['total_biaya'])) ?></dd></div>
                        <?php else: ?>
                            <div class="invoice-lines__total"><dt>Total tagihan</dt><dd><?= e(rupiah((string) $booking['total_biaya'])) ?></dd></div>
                        <?php endif; ?>
                    </dl>
                    <p class="invoice-status">Status pemesanan: <?= e((string) $booking['status']) ?></p>
                    <p class="invoice-status">Status pembayaran: <?= e((string) ($booking['status_pembayaran'] ?? 'Belum ditagihkan')) ?></p>
                    <?php if ($booking['lunas_at'] !== null): ?>
                        <p class="invoice-status">Dibayar pada <?= e(tanggal_indonesia((string) $booking['lunas_at'])) ?></p>
                    <?php endif; ?>
                    <p class="booking-card__notice">Pembayaran yang sudah Lunas tidak dapat dikembalikan. Pemesanan Lunas tidak dapat dibatalkan.</p>
                    <div class="booking-actions">
                        <?php if ($bisaMulaiBayar): ?>
                            <form method="post" action="/api/pemesanan.php?action=mulai-bayar" data-ajax>
                                <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="id_booking" value="<?= (int) $booking['id_booking'] ?>">
                                <div class="alert" data-form-alert hidden></div>
                                <button class="btn btn--primary" type="submit">Bayar Sekarang <?= ikon('arrow-right', 'icon icon--sm') ?></button>
                            </form>
                        <?php elseif ($booking['status'] === 'Menunggu'): ?>
                            <p class="booking-card__notice">Pemesanan menunggu persetujuan Admin. Tagihan QRIS akan tersedia setelah disetujui.</p>
                        <?php elseif (!in_array($booking['status'], ['Ditolak', 'Dibatalkan'], true) && !empty($booking['perlu_penawaran'])): ?>
                            <p class="booking-card__notice">Harga final add-on dan opsi yang belum bertarif ditetapkan Admin. Vendor luar divalidasi Admin, tetapi jasanya dibayar langsung; hanya corkage yang masuk tagihan VELORA. Total final tampil sebelum pembayaran.</p>
                        <?php elseif ($booking['status'] === 'Disetujui' && $booking['id_payment'] === null): ?>
                            <p class="booking-card__notice">Tagihan belum tersedia. Silakan hubungi pengelola untuk memeriksa rincian biaya pemesanan ini.</p>
                        <?php elseif ($booking['status_pembayaran'] === 'Lunas'): ?>
                            <span class="booking-paid-label"><?= ikon('circle-check', 'icon icon--sm') ?> Pembayaran Lunas</span>
                        <?php elseif ($booking['status'] === 'Dibatalkan'): ?>
                            <p class="booking-card__notice">Pemesanan dibatalkan<?= !empty($booking['alasan_pembatalan']) ? ': ' . e((string) $booking['alasan_pembatalan']) : '.' ?></p>
                        <?php endif; ?>
                        <?php if ($bisaBatalkan): ?>
                            <button class="btn btn--quiet" type="button" data-open-cancel-dialog>Batalkan pemesanan</button>
                        <?php endif; ?>
                        <a class="btn btn--quiet booking-report-link" href="<?= e(url('pelaporan', ['id_booking' => (int) $booking['id_booking']])) ?>">
                            <?= ikon('clipboard-list', 'icon icon--sm') ?> Laporkan masalah terkait pemesanan
                        </a>
                    </div>
                </section>
            </div>

            <?php if ($booking['status_pembayaran'] === 'Lunas' && in_array($booking['status'], ['Disetujui', 'Selesai'], true)): ?>
                <section class="booking-panel ticket-pass-panel" aria-labelledby="ticket-pass-title">
                    <div class="ticket-pass-panel__heading">
                        <div>
                            <p class="booking-panel__eyebrow">TIKET MASUK VELORA</p>
                            <h2 id="ticket-pass-title"><?= $booking['status'] === 'Selesai' ? 'Riwayat tiket masuk' : 'Tunjukkan QR ini kepada Admin' ?></h2>
                        </div>
                        <?= pil_status($booking['status']) ?>
                    </div>

                    <?php if ($booking['status'] === 'Selesai'): ?>
                        <div class="ticket-pass-complete">
                            <?= ikon('circle-check', 'icon') ?>
                            <div>
                                <strong>Tiket sudah digunakan</strong>
                                <p>Check-in: <?= $ticket !== null && $ticket['checked_in_at'] !== null ? e(date('d-m-Y H.i', strtotime($ticket['checked_in_at']))) . ' WIB' : 'tercatat' ?></p>
                                <p>Keluar aktual: <?= $booking['jam_keluar_aktual'] !== null ? e(date('d-m-Y H.i', strtotime((string) $booking['jam_keluar_aktual']))) . ' WIB' : '—' ?></p>
                                <?php if (!empty($booking['terlambat'])): ?><p class="ticket-pass-late">Pemakaian melewati toleransi keterlambatan 15 menit.</p><?php endif; ?>
                                <?php if ($ticket !== null && $ticket['email_status'] === 'terkirim'): ?>
                                    <p>Email tiket terkirim<?= $ticket['email_sent_at'] !== null ? ' · ' . e(tanggal_indonesia($ticket['email_sent_at'])) : '' ?>.</p>
                                <?php elseif ($ticket !== null && $ticket['email_status'] === 'mengirim'): ?>
                                    <p>Email tiket sedang diproses. Muat ulang halaman beberapa saat lagi untuk memeriksa statusnya.</p>
                                <?php elseif ($ticket !== null): ?>
                                    <p>Email tiket belum terkirim. Tiket QR tetap tercatat pada riwayat pemesanan.</p>
                                    <form class="ticket-email-retry" method="post" action="/api/tiket.php?action=kirim-ulang" data-ajax>
                                        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="id_booking" value="<?= (int) $booking['id_booking'] ?>">
                                        <div class="alert" data-form-alert hidden></div>
                                        <button class="btn btn--quiet" type="submit"><?= ikon('send', 'icon icon--sm') ?> Kirim ulang email tiket</button>
                                    </form>
                                <?php else: ?>
                                    <p>Email dan QR tiket tidak dapat dibaca saat ini. Coba kirim ulang email tiket.</p>
                                    <form class="ticket-email-retry" method="post" action="/api/tiket.php?action=kirim-ulang" data-ajax>
                                        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="id_booking" value="<?= (int) $booking['id_booking'] ?>">
                                        <div class="alert" data-form-alert hidden></div>
                                        <button class="btn btn--quiet" type="submit"><?= ikon('send', 'icon icon--sm') ?> Kirim ulang email tiket</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php elseif ($ticket !== null && $ticket['checked_in_at'] !== null): ?>
                        <div class="ticket-pass-complete">
                            <?= ikon('circle-check', 'icon') ?>
                            <div><strong>Check-in sudah tercatat</strong><p><?= e(date('d-m-Y H.i', strtotime($ticket['checked_in_at']))) ?> WIB · QR ini tidak dapat digunakan ulang.</p></div>
                        </div>
                    <?php elseif ($qrTiket !== null): ?>
                        <div class="ticket-pass-content">
                            <div class="ticket-pass-qr" aria-label="QR tiket masuk">
                                <?= $qrTiket ?>
                            </div>
                            <div class="ticket-pass-copy">
                                <p>Pemesanan <strong>#<?= e((string) $booking['kode']) ?></strong></p>
                                <p>Ruang <?= e((string) $booking['nama_ruangan']) ?> · <?= e(rentang_jadwal((string) $booking['mulai'], (string) $booking['selesai'])) ?></p>
                                <p>QR hanya dapat divalidasi melalui scanner Admin di VELORA. Tiket dapat dipindai kapan saja selama pemesanan Disetujui dan pembayaran Lunas.</p>
                                <?php if ($ticket['email_status'] === 'terkirim'): ?>
                                    <p class="ticket-email-notice ticket-email-notice--success">Tiket juga dikirim ke <?= e((string) auth_user()['email']) ?><?= $ticket['email_sent_at'] !== null ? ' pada ' . e(tanggal_indonesia($ticket['email_sent_at'])) : '' ?>.</p>
                                <?php elseif ($ticket['email_status'] === 'mengirim'): ?>
                                    <p class="ticket-email-notice">Pengiriman email tiket sedang diproses.</p>
                                <?php else: ?>
                                    <p class="ticket-email-notice">Email tiket belum terkirim. QR tetap tersedia di halaman ini.</p>
                                <?php endif; ?>
                                <?php if (!in_array($ticket['email_status'], ['terkirim', 'mengirim'], true)): ?>
                                    <form class="ticket-email-retry" method="post" action="/api/tiket.php?action=kirim-ulang" data-ajax>
                                        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="id_booking" value="<?= (int) $booking['id_booking'] ?>">
                                        <div class="alert" data-form-alert hidden></div>
                                        <button class="btn btn--quiet" type="submit"><?= ikon('send', 'icon icon--sm') ?> Kirim ulang email tiket</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <p class="ticket-email-notice">QR tiket belum dapat ditampilkan. Muat ulang halaman atau kirim ulang email tiket setelah konfigurasi penyimpanan privat tersedia.</p>
                        <form class="ticket-email-retry" method="post" action="/api/tiket.php?action=kirim-ulang" data-ajax>
                            <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id_booking" value="<?= (int) $booking['id_booking'] ?>">
                            <div class="alert" data-form-alert hidden></div>
                            <button class="btn btn--quiet" type="submit">Kirim ulang email tiket</button>
                        </form>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($booking['status'] === 'Selesai'): ?>
                <section class="booking-panel booking-review-panel" id="booking-review" aria-labelledby="booking-review-title">
                    <div class="booking-panel__head">
                        <div><p class="booking-panel__eyebrow">PENGALAMAN ANDA</p><h2 id="booking-review-title">Rating &amp; ulasan</h2></div>
                    </div>
                    <?php if ($rating === null): ?>
                        <p class="booking-card__notice">Bagikan pengalaman Anda setelah pemakaian ruangan selesai.</p>
                        <a class="btn btn--primary" href="<?= e(url('beri-rating', ['id' => (int) $booking['id_booking']])) ?>">
                            <?= ikon('star', 'icon icon--sm') ?> Beri rating &amp; ulasan
                        </a>
                    <?php else: ?>
                        <div class="booking-review-summary">
                            <div><?= rating_bintang((int) $rating['nilai']) ?> <strong><?= (int) $rating['nilai'] ?> / 5 · <?= e(rating_label((int) $rating['nilai'])) ?></strong></div>
                            <?php $aspekRating = rating_aspek_validasi(json_decode((string) ($rating['aspek'] ?? ''), true)); ?>
                            <?php if ($aspekRating !== []): ?><p><?= e(implode(' · ', $aspekRating)) ?></p><?php endif; ?>
                            <?php if ((string) $rating['ulasan'] !== ''): ?><blockquote><?= nl2br(e((string) $rating['ulasan'])) ?></blockquote><?php endif; ?>
                            <small>Dikirim <?= e(tanggal_indonesia((string) $rating['created_at'])) ?>. Penilaian sudah terkunci.</small>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($booking['status'] === 'Ditolak' && !empty($booking['alasan_penolakan'])): ?>
                <aside class="booking-alert booking-alert--error"><strong>Alasan penolakan</strong><p><?= nl2br(e((string) $booking['alasan_penolakan'])) ?></p></aside>
            <?php endif; ?>
            <?php if ($booking['status'] === 'Dibatalkan' && !empty($booking['alasan_pembatalan'])): ?>
                <aside class="booking-alert"><strong>Alasan pembatalan</strong><p><?= nl2br(e((string) $booking['alasan_pembatalan'])) ?></p></aside>
            <?php endif; ?>

            <section class="booking-panel booking-timeline">
                <h2>Perjalanan pemesanan</h2>
                <ol>
                    <?php foreach ($logPemesanan as $log): ?>
                        <li>
                            <span class="booking-timeline__dot"></span>
                            <div>
                                <strong><?= e((string) $log['status_baru']) ?></strong>
                                <p><?= e((string) ($log['catatan'] ?? 'Status pemesanan diperbarui.')) ?></p>
                                <small><?= e($log['pelaku'] === null ? 'Pelaku tidak tercatat' : (string) $log['pelaku']) ?> · <?= e(tanggal_indonesia((string) $log['created_at'])) ?>, <?= e(date('H.i', strtotime((string) $log['created_at']))) ?> WIB</small>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <?php if ($logPembayaran !== []): ?>
                    <h3>Riwayat pembayaran</h3>
                    <ol>
                        <?php foreach ($logPembayaran as $log): ?>
                            <li>
                                <span class="booking-timeline__dot"></span>
                                <div>
                                    <strong><?= e((string) $log['status_baru']) ?></strong>
                                    <p><?= e((string) ($log['catatan'] ?? 'Status pembayaran diperbarui.')) ?></p>
                                    <small><?= e((string) $log['pelaku']) ?> · <?= e(tanggal_indonesia((string) $log['created_at'])) ?>, <?= e(date('H.i', strtotime((string) $log['created_at']))) ?> WIB</small>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </section>

            <dialog class="booking-cancel-dialog" data-cancel-dialog aria-labelledby="cancel-title">
                <form method="post" action="/api/pemesanan.php?action=batal" data-ajax>
                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="id_booking" value="<?= (int) $booking['id_booking'] ?>">
                    <h2 id="cancel-title">Batalkan pemesanan?</h2>
                    <p>Permintaan pembatalan untuk <strong>#<?= e((string) $booking['kode']) ?></strong> tidak dapat diurungkan.</p>
                    <?php if ($booking['status'] === 'Disetujui'): ?>
                        <p>Pemesanan yang sudah lunas tidak dapat dibatalkan. Pembatalan ini hanya tersedia sebelum H-1.</p>
                    <?php endif; ?>
                    <div class="alert" data-form-alert hidden></div>
                    <div class="booking-dialog-actions">
                        <button class="btn btn--quiet" type="button" data-close-cancel-dialog>Kembali</button>
                        <button class="btn btn--primary" type="submit">Ya, batalkan</button>
                    </div>
                </form>
            </dialog>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
