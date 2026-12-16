<?php
declare(strict_types=1);

/** @return array{token:string, id_ticket:int, checked_in_at:?string, checked_out_at:?string, email_status:string, email_attempts:int, email_sent_at:?string, email_error:?string} */
function booking_tiket_pastikan(PDO $pdo, int $idBooking): array
{
    $kelolaTransaksi = !$pdo->inTransaction();
    if ($kelolaTransaksi) {
        $pdo->beginTransaction();
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT b.status AS status_pemesanan, p.status AS status_pembayaran
             FROM booking b
             JOIN booking_payment p ON p.id_booking = b.id_booking
             WHERE b.id_booking = ? LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([$idBooking]);
        $status = $stmt->fetch();
        if (!$status || $status['status_pembayaran'] !== 'Lunas'
            || !in_array((string) $status['status_pemesanan'], ['Disetujui', 'Selesai'], true)) {
            throw new RuntimeException('Tiket hanya tersedia untuk pemesanan yang sudah Lunas.');
        }

        $stmt = $pdo->prepare(
            'SELECT id_ticket, token_hash, token_ciphertext, checked_in_at,
                    checked_out_at, email_status, email_attempts, email_sent_at, email_error
             FROM booking_ticket WHERE id_booking = ? LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([$idBooking]);
        $ticket = $stmt->fetch();

        if (!$ticket) {
            $token = pemesanan_token_qr();
            $ciphertext = booking_tiket_enkripsi($token);
            $stmt = $pdo->prepare(
                'INSERT INTO booking_ticket (id_booking, token_hash, token_ciphertext)
                 VALUES (?, ?, ?)'
            );
            $stmt->execute([$idBooking, pemesanan_hash_token($token), $ciphertext]);
            $ticket = [
                'id_ticket' => (int) $pdo->lastInsertId(),
                'token_hash' => pemesanan_hash_token($token),
                'token_ciphertext' => $ciphertext,
                'checked_in_at' => null,
                'checked_out_at' => null,
                'email_status' => 'belum_dikirim',
                'email_attempts' => 0,
                'email_sent_at' => null,
                'email_error' => null,
            ];
        } else {
            $token = booking_tiket_dekripsi((string) $ticket['token_ciphertext']);
            if (!hash_equals((string) $ticket['token_hash'], pemesanan_hash_token($token))) {
                throw new RuntimeException('Token tiket tidak cocok dengan hash tersimpan.');
            }
        }

        if ($kelolaTransaksi) {
            $pdo->commit();
        }

        return [
            'token' => $token,
            'id_ticket' => (int) $ticket['id_ticket'],
            'checked_in_at' => $ticket['checked_in_at'] === null ? null : (string) $ticket['checked_in_at'],
            'checked_out_at' => $ticket['checked_out_at'] === null ? null : (string) $ticket['checked_out_at'],
            'email_status' => (string) $ticket['email_status'],
            'email_attempts' => (int) $ticket['email_attempts'],
            'email_sent_at' => $ticket['email_sent_at'] === null ? null : (string) $ticket['email_sent_at'],
            'email_error' => $ticket['email_error'] === null ? null : (string) $ticket['email_error'],
        ];
    } catch (Throwable $e) {
        if ($kelolaTransaksi && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function booking_tiket_payload(string $token): string
{
    return 'VELORA:TICKET:' . $token;
}

function booking_tiket_enkripsi(string $token): string
{
    $kunci = booking_tiket_kunci();
    if (!function_exists('openssl_encrypt')) {
        throw new RuntimeException('Ekstensi OpenSSL diperlukan untuk melindungi token tiket.');
    }

    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($token, 'aes-256-gcm', $kunci, OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false || strlen($tag) !== 16) {
        throw new RuntimeException('Token tiket tidak dapat dienkripsi.');
    }

    return base64_encode($iv . $tag . $cipher);
}

function booking_tiket_dekripsi(string $ciphertext): string
{
    if (!function_exists('openssl_decrypt')) {
        throw new RuntimeException('Ekstensi OpenSSL diperlukan untuk membaca token tiket.');
    }

    $data = base64_decode($ciphertext, true);
    if ($data === false || strlen($data) < 29) {
        throw new RuntimeException('Data token tiket tidak valid.');
    }

    $iv = substr($data, 0, 12);
    $tag = substr($data, 12, 16);
    $cipher = substr($data, 28);
    $token = openssl_decrypt($cipher, 'aes-256-gcm', booking_tiket_kunci(), OPENSSL_RAW_DATA, $iv, $tag);
    if (!is_string($token) || preg_match('/^[A-Za-z0-9_-]{43}$/', $token) !== 1) {
        throw new RuntimeException('Token tiket tidak dapat dibuka dengan kunci aplikasi saat ini.');
    }

    return $token;
}

function booking_tiket_kunci(): string
{
    $kunciKonfigurasi = trim((string) config('app.ticket_key', ''));
    if ($kunciKonfigurasi !== '') {
        return hash('sha256', $kunciKonfigurasi, true);
    }

    // Kunci default berada di luar document root dan volume laporan Docker.
    $direktori = dirname(APP_ROOT) . DIRECTORY_SEPARATOR . 'velora-private';
    if (!is_dir($direktori) && !@mkdir($direktori, 0700, true) && !is_dir($direktori)) {
        throw new RuntimeException('Direktori penyimpanan privat tiket tidak dapat dibuat.');
    }

    $path = $direktori . DIRECTORY_SEPARATOR . 'ticket.key';
    if (is_link($path)) {
        throw new RuntimeException('Lokasi kunci tiket tidak boleh berupa symbolic link.');
    }

    if (!is_file($path)) {
        $nilaiBaru = bin2hex(random_bytes(32));
        $handle = @fopen($path, 'x+b');
        if ($handle !== false) {
            try {
                if (fwrite($handle, $nilaiBaru) !== strlen($nilaiBaru) || !fflush($handle)) {
                    throw new RuntimeException('Kunci tiket tidak dapat disimpan.');
                }
            } finally {
                fclose($handle);
            }
            @chmod($path, 0600);
        }
    }

    $tersimpan = @file_get_contents($path);
    if (!is_string($tersimpan) || preg_match('/^[a-f0-9]{64}$/', trim($tersimpan)) !== 1) {
        throw new RuntimeException('Kunci privat tiket tidak ditemukan atau tidak valid.');
    }

    $hasil = hex2bin(trim($tersimpan));
    if ($hasil === false) {
        throw new RuntimeException('Kunci privat tiket tidak valid.');
    }

    return $hasil;
}

/** @return array{status:string, message:string} */
function booking_tiket_email_kirim(PDO $pdo, int $idBooking): array
{
    try {
        booking_tiket_pastikan($pdo, $idBooking);
    } catch (Throwable $e) {
        error_log('[VELORA TICKET] Tiket tidak dapat disiapkan: ' . $e->getMessage());
        return ['status' => 'gagal', 'message' => 'Tiket belum dapat disiapkan.'];
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'SELECT t.id_ticket, t.token_ciphertext, t.email_status,
                    t.email_attempted_at, b.kode, b.mulai, b.selesai,
                    r.nama AS nama_ruangan, u.nama_lengkap, u.email
             FROM booking_ticket t
             JOIN booking b ON b.id_booking = t.id_booking
             JOIN room r ON r.id_room = b.id_room
             JOIN users u ON u.id_user = b.id_user
             WHERE b.id_booking = ? LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([$idBooking]);
        $baris = $stmt->fetch();
        if (!$baris) {
            $pdo->rollBack();
            return ['status' => 'gagal', 'message' => 'Data tiket tidak ditemukan.'];
        }
        if ($baris['email_status'] === 'terkirim') {
            $pdo->commit();
            return ['status' => 'terkirim', 'message' => 'Email tiket sudah pernah dikirim.'];
        }
        if ($baris['email_status'] === 'mengirim'
            && $baris['email_attempted_at'] !== null
            && strtotime((string) $baris['email_attempted_at']) > time() - 600) {
            $pdo->commit();
            return ['status' => 'mengirim', 'message' => 'Pengiriman email tiket sedang berlangsung.'];
        }

        $stmt = $pdo->prepare(
            "UPDATE booking_ticket
             SET email_status = 'mengirim', email_attempts = email_attempts + 1,
                 email_attempted_at = NOW(), email_error = NULL, updated_at = NOW()
             WHERE id_ticket = ?"
        );
        $stmt->execute([(int) $baris['id_ticket']]);
        $pdo->commit();

        $token = booking_tiket_dekripsi((string) $baris['token_ciphertext']);
        $png = velora_qr_png(booking_tiket_payload($token));
        kirim_email_tiket([
            'id_ticket' => (int) $baris['id_ticket'],
            'id_booking' => $idBooking,
            'kode' => (string) $baris['kode'],
            'nama_ruangan' => (string) $baris['nama_ruangan'],
            'nama_lengkap' => (string) $baris['nama_lengkap'],
            'email' => (string) $baris['email'],
            'mulai' => (string) $baris['mulai'],
            'selesai' => (string) $baris['selesai'],
        ], $png);

        $stmt = $pdo->prepare(
            "UPDATE booking_ticket
             SET email_status = 'terkirim', email_sent_at = NOW(), email_error = NULL, updated_at = NOW()
             WHERE id_ticket = ? AND email_status = 'mengirim'"
        );
        $stmt->execute([(int) $baris['id_ticket']]);

        return ['status' => 'terkirim', 'message' => 'Email tiket masuk telah dikirim.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $pesanTeknis = mb_substr($e->getMessage(), 0, 500);
        try {
            $stmt = $pdo->prepare(
                "UPDATE booking_ticket
                 SET email_status = 'gagal', email_error = ?, updated_at = NOW()
                 WHERE id_booking = ? AND email_status = 'mengirim'"
            );
            $stmt->execute([$pesanTeknis, $idBooking]);
        } catch (Throwable $catatGagal) {
            error_log('[VELORA TICKET] Gagal mencatat status email: ' . $catatGagal->getMessage());
        }

        error_log('[VELORA TICKET] Email tiket gagal dikirim: ' . $e->getMessage());
        return ['status' => 'gagal', 'message' => 'Email tiket belum dapat dikirim.'];
    }
}
