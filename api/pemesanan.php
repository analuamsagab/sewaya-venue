<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/includes/bootstrap.php';
header('Cache-Control: no-store, private');

$aksi = (string) ($_GET['action'] ?? '');
$metode = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$user = auth_user();

if ($aksi !== 'simulasi-bayar' && $user !== null && !auth_session_perbarui()) {
    $user = null;
}

if ($metode !== 'GET') {
    csrf_require();
}

$pdo = null;
if ($user !== null && $aksi !== 'simulasi-bayar') {
    try {
        $pdo = db();
        if (!auth_session_sinkronkan($pdo)) {
            $user = null;
        } else {
            $user = auth_user();
        }
    } catch (Throwable $e) {
        error_log('[VELORA AUTH] Gagal memverifikasi akun API: ' . $e->getMessage());
        json_error('Akun belum dapat diverifikasi. Coba lagi sebentar.', [], 503);
    }
}

if ($user === null && !($metode === 'POST' && $aksi === 'simulasi-bayar')) {
    if ($metode === 'POST' && in_array($aksi, ['buat', 'konfirmasi'], true)) {
        $draf = pemesanan_varian_bersihkan_draf(json_input());
        if ($draf['id_room'] !== '') {
            $_SESSION['draf_pemesanan'] = $draf;
            $_SESSION['tujuan_setelah_masuk'] = ['page' => 'ruangan', 'id' => (int) $draf['id_room']];
        }
        flash_set('info', 'Silakan masuk dulu untuk memesan ruangan. Detail pilihan Anda akan dipertahankan.');
        json_ok(['redirect' => url('login')], 'Silakan masuk untuk melanjutkan pemesanan.');
    }

    json_error('Silakan masuk untuk mengakses pemesanan.', [], 401);
}

if ($user !== null && ($user['role'] ?? '') !== 'User' && $aksi !== 'simulasi-bayar') {
    json_error('Aksi ini hanya tersedia untuk akun pengguna.', [], 403);
}

$pdo ??= db();

if (superadmin_maintenance_aktif() && in_array($aksi, ['konfirmasi', 'buat'], true)) {
    json_error(
        'VELORA sedang dalam mode pemeliharaan. Pemesanan baru belum dapat dibuat.',
        [],
        503
    );
}

switch ($aksi) {
    case 'konfirmasi':
        if ($metode !== 'POST') {
            json_error('Metode tidak diizinkan.', [], 405);
        }
        try {
            $input = json_input();
            pemesanan_varian_pratinjau($pdo, $input, false);
            $_SESSION['draf_pemesanan'] = pemesanan_varian_bersihkan_draf($input);
            $_SESSION['pemesanan_konfirmasi'] = time();
        } catch (ValidasiPemesananException $e) {
            json_error($e->getMessage(), $e->errors);
        } catch (Throwable $e) {
            error_log('[VELORA BOOKING] Gagal memvalidasi pratinjau: ' . $e->getMessage());
            json_error('Detail pemesanan belum dapat diperiksa. Coba lagi.', [], 500);
        }

        json_ok(['redirect' => url('konfirmasi-pemesanan')], 'Periksa kembali ringkasan pemesanan Anda.');

    case 'buat':
        if ($metode !== 'POST') {
            json_error('Metode tidak diizinkan.', [], 405);
        }

        $input = json_input();
        $drafTerkonfirmasi = $_SESSION['draf_pemesanan'] ?? null;
        $drafTerkonfirmasi = is_array($drafTerkonfirmasi)
            ? pemesanan_varian_bersihkan_draf($drafTerkonfirmasi)
            : null;
        $drafDikirim = pemesanan_varian_bersihkan_draf($input);
        // Keperluan baru diisi pada langkah konfirmasi; jadwal dan peserta tetap harus sama.
        if (is_array($drafTerkonfirmasi)) {
            $drafTerkonfirmasi['keperluan'] = $drafDikirim['keperluan'];
        }
        if (empty($_SESSION['pemesanan_konfirmasi'])
            || !is_array($drafTerkonfirmasi)
            || $drafDikirim !== $drafTerkonfirmasi) {
            json_error('Detail pemesanan berubah atau belum dikonfirmasi. Periksa kembali ringkasan sebelum mengirim.', [], 409);
        }

        $percobaan = array_values(array_filter(
            (array) ($_SESSION['pemesanan_dibuat'] ?? []),
            static fn ($waktu): bool => (int) $waktu > time() - 600
        ));
        if (count($percobaan) >= 5) {
            json_error('Terlalu banyak permintaan pemesanan. Coba lagi beberapa menit.', [], 429);
        }

        try {
            $dibuat = pemesanan_varian_buat($pdo, (int) $user['id_user'], $input);
        } catch (ValidasiPemesananException $e) {
            json_error($e->getMessage(), $e->errors);
        } catch (Throwable $e) {
            error_log('[VELORA BOOKING] Gagal membuat pemesanan: ' . $e->getMessage());
            json_error('Pemesanan belum dapat dibuat. Coba lagi.', [], 500);
        }

        $_SESSION['pemesanan_dibuat'] = [...$percobaan, time()];
        json_ok(
            ['redirect' => url('detail-pemesanan', ['id' => $dibuat['id_booking']])],
            $dibuat['perlu_penawaran']
                ? 'Permintaan terkirim. Opsi tambahan menunggu penawaran Admin sebelum pembayaran tersedia.'
                : 'Permintaan pemesanan berhasil dikirim dan menunggu persetujuan Admin.'
        );

    case 'batal':
        if ($metode !== 'POST') {
            json_error('Metode tidak diizinkan.', [], 405);
        }

        $input = json_input();
        $idBooking = pemesanan_integer($input['id_booking'] ?? null);
        if ($idBooking === false) {
            json_error('Pemesanan tidak valid.', [], 422);
        }

        try {
            $stmt = $pdo->prepare('SELECT id_booking FROM booking WHERE id_booking = ? AND id_user = ?');
            $stmt->execute([$idBooking, (int) $user['id_user']]);
            if (!$stmt->fetchColumn()) {
                json_error('Pemesanan tidak ditemukan.', [], 404);
            }
            pemesanan_proses_kedaluwarsa($pdo, (int) $idBooking);

            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'SELECT id_booking, status, mulai
                 FROM booking WHERE id_booking = ? AND id_user = ? FOR UPDATE'
            );
            $stmt->execute([$idBooking, (int) $user['id_user']]);
            $booking = $stmt->fetch();
            if (!$booking) {
                $pdo->rollBack();
                json_error('Pemesanan tidak ditemukan.', [], 404);
            }
            $stmt = $pdo->prepare(
                'SELECT status AS status_pembayaran
                 FROM booking_payment WHERE id_booking = ? FOR UPDATE'
            );
            $stmt->execute([$idBooking]);
            $booking['status_pembayaran'] = $stmt->fetchColumn();
            if ($booking['status_pembayaran'] === false) {
                $booking['status_pembayaran'] = null;
            }
            if ($booking['status'] === 'Disetujui' && $booking['status_pembayaran'] !== 'Lunas') {
                if (strtotime((string) $booking['mulai']) < strtotime('tomorrow 00:00:00')) {
                    $pdo->rollBack();
                    json_error('Pemesanan disetujui hanya dapat dibatalkan paling lambat H-1.', [], 422);
                }
            } elseif ($booking['status'] !== 'Menunggu') {
                $pdo->rollBack();
                json_error('Pemesanan ini tidak dapat dibatalkan.', [], 422);
            }

            if ($booking['status_pembayaran'] === 'Lunas') {
                $pdo->rollBack();
                json_error('Pemesanan yang sudah lunas tidak dapat dibatalkan.', [], 422);
            }

            $lama = (string) $booking['status'];
            $alasan = 'Dibatalkan oleh pengguna.';
            $stmt = $pdo->prepare(
                "UPDATE booking SET status = 'Dibatalkan', alasan_pembatalan = ?, updated_at = NOW()
                 WHERE id_booking = ? AND id_user = ? AND status = ?"
            );
            $stmt->execute([$alasan, $idBooking, (int) $user['id_user'], $lama]);
            if ($stmt->rowCount() !== 1) {
                $pdo->rollBack();
                json_error('Status pemesanan berubah. Muat ulang halaman dan coba lagi.', [], 409);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO booking_status_log
                    (id_booking, status_lama, status_baru, id_pelaku, pelaku, catatan, dibaca, created_at)
                 VALUES (?, ?, \'Dibatalkan\', ?, \'Pengguna\', ?, 1, NOW())'
            );
            $stmt->execute([$idBooking, $lama, (int) $user['id_user'], $alasan]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[VELORA BOOKING] Gagal membatalkan pemesanan: ' . $e->getMessage());
            json_error('Pemesanan belum dapat dibatalkan. Coba lagi.', [], 500);
        }

        json_ok(['redirect' => url('detail-pemesanan', ['id' => (int) $idBooking])], 'Pemesanan berhasil dibatalkan.');

    case 'mulai-bayar':
        if ($metode !== 'POST') {
            json_error('Metode tidak diizinkan.', [], 405);
        }

        $percobaanBayar = array_values(array_filter(
            (array) ($_SESSION['qris_dibuat'] ?? []),
            static fn ($waktu): bool => (int) $waktu > time() - 600
        ));
        if (count($percobaanBayar) >= 10) {
            json_error('Terlalu banyak permintaan kode QRIS. Coba lagi beberapa menit.', [], 429);
        }

        $tokenBaru = pemesanan_token_qr();
        $input = json_input();
        $idBooking = pemesanan_integer($input['id_booking'] ?? null);
        if ($idBooking === false) {
            json_error('Pemesanan tidak valid.', [], 422);
        }

        try {
            $stmt = $pdo->prepare('SELECT id_booking FROM booking WHERE id_booking = ? AND id_user = ?');
            $stmt->execute([$idBooking, (int) $user['id_user']]);
            if (!$stmt->fetchColumn()) {
                json_error('Pemesanan tidak ditemukan.', [], 404);
            }

            $pembayaran = pemesanan_pastikan_tagihan($pdo, (int) $idBooking);
            if (!$pembayaran) {
                json_error('Tagihan belum tersedia untuk pemesanan ini.', [], 422);
            }
            if (pemesanan_proses_kedaluwarsa($pdo, (int) $idBooking)) {
                json_error('Batas pembayaran sudah terlewati. Pemesanan dibatalkan.', [], 410);
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'SELECT status AS status_booking
                 FROM booking WHERE id_booking = ? AND id_user = ? FOR UPDATE'
            );
            $stmt->execute([$idBooking, (int) $user['id_user']]);
            $bookingBayar = $stmt->fetch();
            if (!$bookingBayar || $bookingBayar['status_booking'] !== 'Disetujui') {
                $pdo->rollBack();
                json_error('Pemesanan tidak lagi dapat dibayar.', [], 409);
            }
            $stmt = $pdo->prepare('SELECT * FROM booking_payment WHERE id_booking = ? FOR UPDATE');
            $stmt->execute([$idBooking]);
            $pembayaran = $stmt->fetch();
            if (!$pembayaran) {
                $pdo->rollBack();
                json_error('Tagihan pemesanan belum tersedia.', [], 409);
            }
            if ($pembayaran['status'] === 'Lunas') {
                $pdo->commit();
                json_ok(['redirect' => url('detail-pemesanan', ['id' => (int) $idBooking])], 'Pemesanan ini sudah lunas.');
            }
            if (strtotime((string) $pembayaran['batas_bayar']) <= time()) {
                $pdo->rollBack();
                pemesanan_proses_kedaluwarsa($pdo, (int) $idBooking);
                json_error('Batas pembayaran sudah terlewati. Pemesanan dibatalkan.', [], 410);
            }

            $statusLama = (string) $pembayaran['status'];
            $tokenExpires = (string) $pembayaran['batas_bayar'];
            $stmt = $pdo->prepare(
                "UPDATE booking_payment
                 SET status = 'Menunggu Pembayaran', token_hash = ?, token_expires_at = ?, token_used_at = NULL, updated_at = NOW()
                 WHERE id_payment = ? AND status <> 'Lunas'"
            );
            $stmt->execute([
                pemesanan_hash_token($tokenBaru),
                $tokenExpires,
                (int) $pembayaran['id_payment'],
            ]);
            if ($stmt->rowCount() !== 1) {
                $pdo->rollBack();
                json_error('Status pembayaran berubah. Muat ulang halaman.', [], 409);
            }

            if ($statusLama !== 'Menunggu Pembayaran') {
                $stmt = $pdo->prepare(
                    "INSERT INTO booking_payment_status_log
                        (id_payment, status_lama, status_baru, id_pelaku, pelaku, catatan, dibaca, created_at)
                     VALUES (?, ?, 'Menunggu Pembayaran', ?, 'Pengguna', 'Kode QRIS simulasi dibuat.', 1, NOW())"
                );
                $stmt->execute([(int) $pembayaran['id_payment'], $statusLama, (int) $user['id_user']]);
            }
            $pdo->commit();

            $_SESSION['qris_tokens'][(int) $pembayaran['id_payment']] = $tokenBaru;
            $_SESSION['qris_dibuat'] = [...$percobaanBayar, time()];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[VELORA QRIS] Gagal memulai pembayaran: ' . $e->getMessage());
            json_error('Pembayaran belum dapat dimulai. Coba lagi.', [], 500);
        }

        json_ok(
            ['redirect' => url('pembayaran', ['id' => (int) $idBooking])],
            'Kode QRIS simulasi berhasil dibuat.'
        );

    case 'status':
        if ($metode !== 'GET') {
            json_error('Metode tidak diizinkan.', [], 405);
        }
        $idBooking = pemesanan_integer($_GET['id'] ?? null);
        if ($idBooking === false) {
            json_error('Pemesanan tidak valid.', [], 422);
        }
        header('Cache-Control: no-store, private');
        try {
            $stmt = $pdo->prepare('SELECT id_booking FROM booking WHERE id_booking = ? AND id_user = ?');
            $stmt->execute([$idBooking, (int) $user['id_user']]);
            if (!$stmt->fetchColumn()) {
                json_error('Pemesanan tidak ditemukan.', [], 404);
            }
            pemesanan_proses_kedaluwarsa($pdo, (int) $idBooking);
            $stmt = $pdo->prepare(
                'SELECT b.status AS status_pemesanan, b.alasan_pembatalan,
                        p.status AS status_pembayaran,
                        p.batas_bayar, p.nominal
                 FROM booking b LEFT JOIN booking_payment p ON p.id_booking = b.id_booking
                 WHERE b.id_booking = ? AND b.id_user = ? LIMIT 1'
            );
            $stmt->execute([$idBooking, (int) $user['id_user']]);
            $status = $stmt->fetch();
            json_ok($status ?: null);
        } catch (Throwable $e) {
            error_log('[VELORA QRIS] Gagal membaca status pembayaran: ' . $e->getMessage());
            json_error('Status pembayaran belum dapat diperiksa.', [], 500);
        }

    case 'simulasi-bayar':
        if ($metode !== 'POST') {
            json_error('Metode tidak diizinkan.', [], 405);
        }
        $input = json_input();
        $token = is_string($input['token'] ?? null) ? $input['token'] : '';
        if (preg_match('/^[A-Za-z0-9_-]{43}$/', $token) !== 1) {
            json_error('Kode QR simulasi tidak valid.', [], 404);
        }

        header('Cache-Control: no-store, private');
        $hashToken = pemesanan_hash_token($token);
        try {
            $stmt = $pdo->prepare('SELECT id_booking FROM booking_payment WHERE token_hash = ? LIMIT 1');
            $stmt->execute([$hashToken]);
            $idBookingToken = $stmt->fetchColumn();
            if ($idBookingToken === false) {
                json_error('Kode QR simulasi tidak berlaku.', [], 404);
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'SELECT status, kode FROM booking WHERE id_booking = ? FOR UPDATE'
            );
            $stmt->execute([(int) $idBookingToken]);
            $bookingToken = $stmt->fetch();
            $stmt = $pdo->prepare(
                'SELECT id_payment, id_booking, status AS status_pembayaran,
                        batas_bayar, token_expires_at, token_used_at
                 FROM booking_payment
                 WHERE id_booking = ? AND token_hash = ? LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([(int) $idBookingToken, $hashToken]);
            $pembayaran = $stmt->fetch();
            if (!$pembayaran || !$bookingToken) {
                $pdo->rollBack();
                json_error('Kode QR simulasi tidak berlaku.', [], 404);
            }
            $pembayaran['status_pemesanan'] = (string) $bookingToken['status'];
            $pembayaran['kode'] = (string) $bookingToken['kode'];
            if ($pembayaran['status_pembayaran'] === 'Lunas' && $pembayaran['token_used_at'] !== null) {
                $pdo->rollBack();
                json_error('Kode QR simulasi ini sudah pernah digunakan.', [], 409);
            }
            $kedaluwarsa = strtotime((string) $pembayaran['batas_bayar']) <= time()
                || strtotime((string) $pembayaran['token_expires_at']) <= time();
            if ($kedaluwarsa && $pembayaran['status_pemesanan'] === 'Disetujui') {
                $alasan = 'Batas waktu pembayaran terlewati.';
                $stmt = $pdo->prepare(
                    "UPDATE booking SET status = 'Dibatalkan', alasan_pembatalan = ?, updated_at = NOW()
                     WHERE id_booking = ? AND status = 'Disetujui'"
                );
                $stmt->execute([$alasan, (int) $pembayaran['id_booking']]);
                if ($stmt->rowCount() === 1) {
                    $stmt = $pdo->prepare(
                        "INSERT INTO booking_status_log
                            (id_booking, status_lama, status_baru, pelaku, catatan, dibaca, created_at)
                         VALUES (?, 'Disetujui', 'Dibatalkan', 'Sistem', ?, 0, NOW())"
                    );
                    $stmt->execute([(int) $pembayaran['id_booking'], $alasan]);
                }
                $pdo->commit();
                json_error('Batas pembayaran terlewati. Pemesanan dibatalkan.', [], 410);
            }
            if ($pembayaran['status_pemesanan'] !== 'Disetujui'
                || $pembayaran['status_pembayaran'] !== 'Menunggu Pembayaran'
                || $pembayaran['token_used_at'] !== null) {
                $pdo->rollBack();
                json_error('Pembayaran ini tidak lagi dapat disimulasikan.', [], 409);
            }

            $stmt = $pdo->prepare(
                "UPDATE booking_payment
                 SET status = 'Lunas', lunas_at = NOW(), token_used_at = NOW(), updated_at = NOW()
                 WHERE id_payment = ? AND status = 'Menunggu Pembayaran' AND token_used_at IS NULL"
            );
            $stmt->execute([(int) $pembayaran['id_payment']]);
            if ($stmt->rowCount() !== 1) {
                $pdo->rollBack();
                json_error('Pembayaran sudah diproses.', [], 409);
            }

            $stmt = $pdo->prepare(
                "INSERT INTO booking_payment_status_log
                    (id_payment, status_lama, status_baru, pelaku, catatan, dibaca, created_at)
                 VALUES (?, 'Menunggu Pembayaran', 'Lunas', 'Sistem', 'Pembayaran QRIS disimulasikan berhasil.', 0, NOW())"
            );
            $stmt->execute([(int) $pembayaran['id_payment']]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[VELORA QRIS] Gagal menyelesaikan simulasi: ' . $e->getMessage());
            json_error('Simulasi pembayaran gagal diproses. Coba lagi.', [], 500);
        }

        $hasilEmail = booking_tiket_email_kirim($pdo, (int) $idBookingToken);
        if ($hasilEmail['status'] === 'terkirim') {
            $pesanPembayaran = 'Pembayaran Berhasil. QR tiket masuk telah dikirim ke email akun Anda.';
        } elseif ($hasilEmail['status'] === 'mengirim') {
            $pesanPembayaran = 'Pembayaran Berhasil. Pengiriman email tiket sedang diproses.';
        } else {
            $pesanPembayaran = 'Pembayaran Berhasil. Email tiket belum terkirim; Anda dapat mencoba kembali dari detail pemesanan.';
        }

        json_ok(['redirect' => url('simulasi-qris', ['q' => $token])], $pesanPembayaran);

    default:
        json_error('Aksi pemesanan tidak dikenal.', [], 404);
}
