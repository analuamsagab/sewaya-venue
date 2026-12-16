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
    json_error('Silakan masuk untuk memberi rating.', [], 401);
}

try {
    $pdo = db();
    if (!auth_session_sinkronkan($pdo)) {
        json_error('Sesi akun tidak aktif. Silakan masuk kembali.', [], 401);
    }
} catch (Throwable $e) {
    error_log('[VELORA RATING] Gagal memverifikasi sesi: ' . $e->getMessage());
    json_error('Akun belum dapat diverifikasi. Coba lagi sebentar.', [], 503);
}

$user = auth_user();
if (($user['role'] ?? '') !== 'User') {
    json_error('Rating hanya dapat diberikan oleh User pemesan.', [], 403);
}

$input = json_input();
$idBooking = pemesanan_integer($input['id_booking'] ?? null);
$nilai = is_string($input['nilai'] ?? null) || is_int($input['nilai'] ?? null)
    ? filter_var((string) $input['nilai'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]])
    : false;
$ulasan = is_string($input['ulasan'] ?? null) ? trim($input['ulasan']) : '';
$aspekMasuk = $input['aspek'] ?? [];

$errors = [];
if ($idBooking === false) {
    $errors['id_booking'] = 'Pemesanan tidak valid.';
}
if ($nilai === false) {
    $errors['nilai'] = 'Pilih rating bintang dari 1 sampai 5.';
}
if (mb_strlen($ulasan) > 500) {
    $errors['ulasan'] = 'Ulasan maksimal 500 karakter.';
}
if (!is_array($aspekMasuk)) {
    $errors['aspek'] = 'Pilihan aspek rating tidak valid.';
    $aspekMasuk = [];
} elseif (count($aspekMasuk) > count(rating_aspek_tersedia())) {
    $errors['aspek'] = 'Jumlah aspek yang dipilih tidak valid.';
} else {
    foreach ($aspekMasuk as $aspek) {
        if (!is_string($aspek) || !in_array($aspek, rating_aspek_tersedia(), true)) {
            $errors['aspek'] = 'Terdapat aspek rating yang tidak dikenal.';
            break;
        }
    }
}
if ($errors !== []) {
    json_error('Periksa kembali rating dan ulasan Anda.', $errors);
}

$aspek = rating_aspek_validasi($aspekMasuk);

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        'SELECT id_room, status FROM booking
         WHERE id_booking = ? AND id_user = ? LIMIT 1 FOR UPDATE'
    );
    $stmt->execute([(int) $idBooking, (int) $user['id_user']]);
    $booking = $stmt->fetch();
    if (!$booking) {
        $pdo->rollBack();
        json_error('Pemesanan tidak ditemukan.', [], 404);
    }
    if ($booking['status'] !== 'Selesai') {
        $pdo->rollBack();
        json_error('Rating hanya dapat diberikan setelah pemesanan berstatus Selesai.', [], 409);
    }

    $stmt = $pdo->prepare('SELECT id_rating FROM rating WHERE id_booking = ? LIMIT 1 FOR UPDATE');
    $stmt->execute([(int) $idBooking]);
    if ($stmt->fetchColumn() !== false) {
        $pdo->rollBack();
        json_error('Pemesanan ini sudah pernah dinilai. Rating tidak dapat diubah.', [], 409);
    }

    $jsonAspek = $aspek === [] ? null : json_encode($aspek, JSON_UNESCAPED_UNICODE);
    if ($aspek !== [] && $jsonAspek === false) {
        throw new RuntimeException('Aspek rating tidak dapat diserialisasi.');
    }
    $stmt = $pdo->prepare(
        'INSERT INTO rating (id_booking, id_user, id_room, nilai, aspek, ulasan)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        (int) $idBooking,
        (int) $user['id_user'],
        (int) $booking['id_room'],
        (int) $nilai,
        $jsonAspek,
        $ulasan,
    ]);
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ((string) $e->getCode() === '23000') {
        json_error('Pemesanan ini sudah pernah dinilai. Rating tidak dapat diubah.', [], 409);
    }
    error_log('[VELORA RATING] Gagal menyimpan rating: ' . $e->getMessage());
    json_error('Rating belum dapat disimpan. Coba lagi.', [], 500);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[VELORA RATING] Gagal menyimpan rating: ' . $e->getMessage());
    json_error('Rating belum dapat disimpan. Coba lagi.', [], 500);
}

json_ok(
    ['redirect' => url('rating', ['terkirim' => (int) $idBooking])],
    'Rating dan ulasan Anda berhasil dikirim.'
);
