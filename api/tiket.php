<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/includes/bootstrap.php';
header('Cache-Control: no-store, private');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_error('Metode tidak diizinkan.', [], 405);
}
csrf_require();

if (auth_user() === null || !auth_session_perbarui()) {
    json_error('Silakan masuk untuk melanjutkan.', [], 401);
}

try {
    $pdo = db();
    if (!auth_session_sinkronkan($pdo)) {
        json_error('Sesi akun tidak aktif. Silakan masuk kembali.', [], 401);
    }
} catch (Throwable $e) {
    error_log('[VELORA TICKET] Gagal memverifikasi sesi: ' . $e->getMessage());
    json_error('Akun belum dapat diverifikasi. Coba lagi sebentar.', [], 503);
}

$aksi = is_string($_GET['action'] ?? null) ? (string) $_GET['action'] : '';
$input = json_input();
$user = auth_user();

if ($aksi === 'kirim-ulang') {
    if (($user['role'] ?? '') !== 'User') {
        json_error('Pengiriman tiket hanya tersedia untuk User pemesan.', [], 403);
    }
    $idBooking = pemesanan_integer($input['id_booking'] ?? null);
    if ($idBooking === false) {
        json_error('Pemesanan tidak valid.', [], 422);
    }

    $stmt = $pdo->prepare('SELECT id_booking FROM booking WHERE id_booking = ? AND id_user = ? LIMIT 1');
    $stmt->execute([(int) $idBooking, (int) $user['id_user']]);
    if ($stmt->fetchColumn() === false) {
        json_error('Pemesanan tidak ditemukan.', [], 404);
    }

    $hasilEmail = booking_tiket_email_kirim($pdo, (int) $idBooking);
    if ($hasilEmail['status'] === 'gagal') {
        json_error('Email tiket belum dapat dikirim. Periksa konfigurasi email atau coba lagi nanti.', [], 503);
    }

    json_ok(
        ['redirect' => url('detail-pemesanan', ['id' => (int) $idBooking])],
        $hasilEmail['status'] === 'terkirim' ? 'Email tiket masuk telah dikirim.' : 'Pengiriman email tiket sedang berlangsung.'
    );
}

if (!is_admin_role()) {
    json_error('Pemindaian dan penyelesaian tiket hanya tersedia untuk Admin.', [], 403);
}

if ($aksi === 'scan') {
    $isiQr = is_string($input['token'] ?? null) ? trim($input['token']) : '';
    if (preg_match('/^(?:VELORA:TICKET:)?([A-Za-z0-9_-]{43})$/', $isiQr, $cocok) !== 1) {
        json_error('Format QR tiket tidak valid.', ['token' => 'Pindai QR tiket VELORA atau masukkan token tiket.']);
    }
    $hashToken = pemesanan_hash_token($cocok[1]);

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'SELECT t.id_ticket, t.checked_in_at, t.checked_out_at,
                    b.id_booking, b.kode, b.status AS status_pemesanan, b.mulai, b.selesai,
                    p.status AS status_pembayaran, u.nama_lengkap AS nama_pemesan,
                    r.nama AS nama_ruangan
             FROM booking_ticket t
             JOIN booking b ON b.id_booking = t.id_booking
             JOIN booking_payment p ON p.id_booking = b.id_booking
             JOIN users u ON u.id_user = b.id_user
             JOIN room r ON r.id_room = b.id_room
             WHERE t.token_hash = ? LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([$hashToken]);
        $ticket = $stmt->fetch();
        if (!$ticket) {
            $pdo->rollBack();
            json_error('Tiket tidak ditemukan atau token tidak valid.', [], 404);
        }
        if ($ticket['status_pemesanan'] !== 'Disetujui' || $ticket['status_pembayaran'] !== 'Lunas') {
            $pdo->rollBack();
            json_error('Pemesanan belum memenuhi syarat masuk. Pastikan status Disetujui dan pembayaran Lunas.', [], 409);
        }
        if ($ticket['checked_in_at'] !== null || $ticket['checked_out_at'] !== null) {
            $pdo->rollBack();
            json_error('Tiket ini sudah pernah digunakan dan tidak dapat dipindai ulang.', [], 409);
        }

        $stmt = $pdo->prepare(
            'UPDATE booking_ticket
             SET checked_in_at = NOW(), checked_in_by = ?, updated_at = NOW()
             WHERE id_ticket = ? AND checked_in_at IS NULL AND checked_out_at IS NULL'
        );
        $stmt->execute([(int) $user['id_user'], (int) $ticket['id_ticket']]);
        if ($stmt->rowCount() !== 1) {
            $pdo->rollBack();
            json_error('Tiket ini sudah diproses oleh Admin lain.', [], 409);
        }
        $stmt = $pdo->prepare('SELECT checked_in_at FROM booking_ticket WHERE id_ticket = ?');
        $stmt->execute([(int) $ticket['id_ticket']]);
        $checkedInAt = $stmt->fetchColumn();
        if (!is_string($checkedInAt)) {
            throw new RuntimeException('Waktu check-in tidak dapat dibaca.');
        }
        $pdo->commit();

        json_ok([
            'booking' => [
                'id_booking' => (int) $ticket['id_booking'],
                'kode' => (string) $ticket['kode'],
                'nama_pemesan' => (string) $ticket['nama_pemesan'],
                'nama_ruangan' => (string) $ticket['nama_ruangan'],
                'mulai' => (string) $ticket['mulai'],
                'selesai' => (string) $ticket['selesai'],
                'checked_in_at' => $checkedInAt,
            ],
        ], 'Tiket valid. Check-in berhasil dicatat.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[VELORA TICKET] Gagal mencatat check-in: ' . $e->getMessage());
        json_error('Tiket belum dapat divalidasi. Coba lagi.', [], 500);
    }
}

if ($aksi === 'selesai') {
    $idBooking = pemesanan_integer($input['id_booking'] ?? null);
    if ($idBooking === false) {
        json_error('Pemesanan tidak valid.', [], 422);
    }
    $rawKeluar = is_string($input['jam_keluar_aktual'] ?? null)
        ? trim($input['jam_keluar_aktual'])
        : '';
    $zona = new DateTimeZone((string) config('app.timezone', 'Asia/Jakarta'));
    $jamKeluar = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $rawKeluar, $zona);
    $errorWaktu = DateTimeImmutable::getLastErrors();
    if ($jamKeluar === false
        || ($errorWaktu !== false && ($errorWaktu['warning_count'] > 0 || $errorWaktu['error_count'] > 0))
        || $jamKeluar->format('Y-m-d\TH:i') !== $rawKeluar) {
        json_error('Jam keluar aktual tidak valid.', ['jam_keluar_aktual' => 'Pilih tanggal dan waktu keluar yang valid.']);
    }
    if ($jamKeluar->getTimestamp() > time()) {
        json_error('Jam keluar aktual tidak boleh di masa depan.', ['jam_keluar_aktual' => 'Gunakan waktu saat ini atau waktu yang sudah lewat.']);
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'SELECT b.status AS status_pemesanan, b.mulai, b.selesai, b.kode,
                    p.status AS status_pembayaran, t.id_ticket,
                    t.checked_in_at, t.checked_out_at
             FROM booking b
             JOIN booking_payment p ON p.id_booking = b.id_booking
             JOIN booking_ticket t ON t.id_booking = b.id_booking
             WHERE b.id_booking = ? LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([(int) $idBooking]);
        $booking = $stmt->fetch();
        if (!$booking) {
            $pdo->rollBack();
            json_error('Pemesanan atau tiket tidak ditemukan.', [], 404);
        }
        if ($booking['status_pemesanan'] !== 'Disetujui' || $booking['status_pembayaran'] !== 'Lunas') {
            $pdo->rollBack();
            json_error('Hanya pemesanan Disetujui dan Lunas yang dapat diselesaikan.', [], 409);
        }
        if ($booking['checked_in_at'] === null) {
            $pdo->rollBack();
            json_error('Scan tiket dan catat check-in sebelum menyelesaikan pemesanan.', [], 409);
        }
        if ($booking['checked_out_at'] !== null) {
            $pdo->rollBack();
            json_error('Pemesanan ini sudah ditandai Selesai.', [], 409);
        }

        $checkInUnix = strtotime((string) $booking['checked_in_at']);
        $checkInMenit = $checkInUnix === false ? false : intdiv($checkInUnix, 60) * 60;
        if ($checkInMenit === false || $jamKeluar->getTimestamp() < $checkInMenit) {
            $pdo->rollBack();
            json_error('Jam keluar tidak boleh lebih awal dari waktu check-in.', ['jam_keluar_aktual' => 'Periksa kembali waktu check-in.']);
        }

        $akhirJadwalUnix = strtotime((string) $booking['selesai']);
        if ($akhirJadwalUnix === false) {
            throw new RuntimeException('Jadwal pemesanan tidak valid.');
        }
        $terlambat = $jamKeluar->getTimestamp() > $akhirJadwalUnix + (15 * 60);
        $keluarSql = $jamKeluar->format('Y-m-d H:i:s');

        $stmt = $pdo->prepare(
            "UPDATE booking
             SET status = 'Selesai', jam_keluar_aktual = ?, terlambat = ?, updated_at = NOW()
             WHERE id_booking = ? AND status = 'Disetujui'"
        );
        $stmt->execute([$keluarSql, $terlambat ? 1 : 0, (int) $idBooking]);
        if ($stmt->rowCount() !== 1) {
            $pdo->rollBack();
            json_error('Status pemesanan berubah. Muat ulang halaman.', [], 409);
        }

        $stmt = $pdo->prepare(
            'UPDATE booking_ticket
             SET checked_out_at = ?, checked_out_by = ?, updated_at = NOW()
             WHERE id_ticket = ? AND checked_out_at IS NULL'
        );
        $stmt->execute([$keluarSql, (int) $user['id_user'], (int) $booking['id_ticket']]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Data check-out tiket berubah saat diproses.');
        }

        $catatan = 'Jam keluar aktual dicatat ' . $jamKeluar->format('d-m-Y H.i') . ' WIB.'
            . ($terlambat ? ' Melebihi toleransi 15 menit.' : '');
        $stmt = $pdo->prepare(
            "INSERT INTO booking_status_log
                (id_booking, status_lama, status_baru, id_pelaku, pelaku, catatan, dibaca, created_at)
             VALUES (?, 'Disetujui', 'Selesai', ?, 'Admin', ?, 0, NOW())"
        );
        $stmt->execute([(int) $idBooking, (int) $user['id_user'], $catatan]);
        $pdo->commit();

        json_ok([
            'terlambat' => $terlambat,
            'jam_keluar_aktual' => $jamKeluar->format('d-m-Y H.i') . ' WIB',
            'redirect' => url('admin-pemesanan-detail', ['id' => (int) $idBooking]),
        ], $terlambat
            ? 'Pemesanan ditandai Selesai dan tercatat terlambat lebih dari 15 menit.'
            : 'Pemesanan ditandai Selesai.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[VELORA TICKET] Gagal menyelesaikan pemesanan: ' . $e->getMessage());
        json_error('Pemesanan belum dapat ditandai Selesai. Coba lagi.', [], 500);
    }
}

json_error('Aksi tiket tidak dikenal.', [], 404);
