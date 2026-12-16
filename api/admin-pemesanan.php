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
    json_error('Silakan masuk untuk mengakses persetujuan pemesanan.', [], 401);
}

try {
    $pdo = db();
    if (!auth_session_sinkronkan($pdo)) {
        json_error('Sesi akun tidak aktif. Silakan masuk kembali.', [], 401);
    }
} catch (Throwable $e) {
    error_log('[VELORA ADMIN BOOKING] Gagal memverifikasi sesi: ' . $e->getMessage());
    json_error('Akun belum dapat diverifikasi. Coba lagi sebentar.', [], 503);
}

$admin = auth_user();
if (!is_admin_role()) {
    json_error('Aksi ini hanya tersedia untuk Admin.', [], 403);
}

$input = json_input();
$idBooking = pemesanan_integer($input['id_booking'] ?? null);
if ($idBooking === false) {
    json_error('Pemesanan tidak valid.', [], 422);
}

$aksi = is_string($_GET['action'] ?? null) ? (string) $_GET['action'] : '';

if ($aksi === 'tolak') {
    $alasanCepat = is_string($input['alasan_cepat'] ?? null)
        ? trim($input['alasan_cepat'])
        : '';
    $catatan = is_string($input['catatan'] ?? null)
        ? trim($input['catatan'])
        : '';
    if (!in_array($alasanCepat, admin_pemesanan_alasan_penolakan(), true)) {
        json_error('Pilih alasan penolakan yang tersedia.', ['alasan_cepat' => 'Alasan wajib dipilih.']);
    }
    if (mb_strlen($catatan) > 200) {
        json_error('Catatan tambahan maksimal 200 karakter.', ['catatan' => 'Catatan terlalu panjang.']);
    }
    if (mb_strlen($catatan) < 5) {
        json_error('Tambahkan catatan singkat untuk pemesan.', ['catatan' => 'Catatan wajib diisi, minimal 5 karakter.']);
    }

    $alasan = $alasanCepat === 'Lainnya'
        ? $catatan
        : ($catatan === '' ? $alasanCepat : $alasanCepat . '. ' . $catatan);
    $alasan = mb_substr($alasan, 0, 250);

    try {
        $pdo->beginTransaction();
        $booking = admin_pemesanan_ambil($pdo, (int) $idBooking, true);
        if (!$booking) {
            $pdo->rollBack();
            json_error('Pemesanan tidak ditemukan.', [], 404);
        }
        if ($booking['status'] !== 'Menunggu') {
            $pdo->rollBack();
            json_error('Hanya pemesanan Menunggu yang dapat ditolak.', [], 409);
        }

        $stmt = $pdo->prepare('SELECT id_payment FROM booking_payment WHERE id_booking = ? LIMIT 1 FOR UPDATE');
        $stmt->execute([(int) $idBooking]);
        if ($stmt->fetchColumn() !== false) {
            $pdo->rollBack();
            json_error('Tagihan sudah terbentuk; status pemesanan perlu diperiksa.', [], 409);
        }

        $stmt = $pdo->prepare(
            "UPDATE booking SET status = 'Ditolak', alasan_penolakan = ?, updated_at = NOW()
             WHERE id_booking = ? AND status = 'Menunggu'"
        );
        $stmt->execute([$alasan, (int) $idBooking]);
        if ($stmt->rowCount() !== 1) {
            $pdo->rollBack();
            json_error('Status pemesanan berubah. Muat ulang halaman.', [], 409);
        }

        $stmt = $pdo->prepare(
            "INSERT INTO booking_status_log
                (id_booking, status_lama, status_baru, id_pelaku, pelaku, catatan, dibaca, created_at)
             VALUES (?, 'Menunggu', 'Ditolak', ?, 'Admin', ?, 0, NOW())"
        );
        $stmt->execute([(int) $idBooking, (int) $admin['id_user'], $alasan]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[VELORA ADMIN BOOKING] Gagal menolak pemesanan: ' . $e->getMessage());
        json_error('Pemesanan belum dapat ditolak. Coba lagi.', [], 500);
    }

    json_ok(
        ['redirect' => url('admin-pemesanan-detail', ['id' => (int) $idBooking])],
        'Pemesanan ditolak dan alasan tercatat.'
    );
}

if ($aksi !== 'setujui') {
    json_error('Aksi persetujuan tidak dikenal.', [], 404);
}

try {
    $pdo->beginTransaction();

    // Room menjadi mutex untuk persetujuan paralel pada ruang yang sama.
    $stmt = $pdo->prepare('SELECT id_room FROM booking WHERE id_booking = ? LIMIT 1');
    $stmt->execute([(int) $idBooking]);
    $idRoom = $stmt->fetchColumn();
    if ($idRoom === false) {
        $pdo->rollBack();
        json_error('Pemesanan tidak ditemukan.', [], 404);
    }
    $stmt = $pdo->prepare('SELECT id_room FROM room WHERE id_room = ? FOR UPDATE');
    $stmt->execute([(int) $idRoom]);
    if ($stmt->fetchColumn() === false) {
        $pdo->rollBack();
        json_error('Ruangan pemesanan tidak ditemukan.', [], 409);
    }

    $booking = admin_pemesanan_ambil($pdo, (int) $idBooking, true);
    if (!$booking) {
        $pdo->rollBack();
        json_error('Pemesanan tidak ditemukan.', [], 404);
    }
    if ($booking['status'] !== 'Menunggu') {
        $pdo->rollBack();
        json_error('Hanya pemesanan Menunggu yang dapat disetujui.', [], 409);
    }

    $items = admin_pemesanan_item($pdo, (int) $idBooking, true);
    $blokir = admin_pemesanan_periksa($pdo, $booking, $items, true);
    if ($blokir !== []) {
        $pdo->rollBack();
        json_error('Persetujuan diblokir. Selesaikan masalah berikut terlebih dahulu.', [
            'pemeriksaan' => implode(' ', $blokir),
        ], 409);
    }

    $stmt = $pdo->prepare('SELECT id_payment FROM booking_payment WHERE id_booking = ? LIMIT 1 FOR UPDATE');
    $stmt->execute([(int) $idBooking]);
    if ($stmt->fetchColumn() !== false) {
        $pdo->rollBack();
        json_error('Tagihan sudah terbentuk; status pemesanan perlu diperiksa.', [], 409);
    }

    $hargaItem = [];
    $errors = [];
    $jumlahAddon = 0;
    $jumlahKonsumsi = 0;
    $jumlahCorkage = 0;
    $nilaiItemLama = 0;
    foreach ($items as $item) {
        $idItem = (int) $item['id_booking_item'];
        $jenis = (string) $item['jenis'];
        $jumlah = (int) $item['jumlah'];
        $hargaLama = $item['harga_satuan_snapshot'] === null
            ? null
            : (int) round((float) $item['harga_satuan_snapshot']);

        if ($jenis !== 'vendor_luar' && $item['subtotal_snapshot'] !== null) {
            $nilaiItemLama += (int) round((float) $item['subtotal_snapshot']);
        }

        if ($jenis === 'vendor_luar') {
            // Layanan vendor luar dibayar langsung oleh User, bukan melalui VELORA.
            $hargaItem[$idItem] = ['harga' => 0, 'subtotal' => 0, 'billable' => false];
            continue;
        }

        $butuhInputAdmin = in_array($jenis, ['addon', 'custom_addon'], true)
            || (in_array($jenis, ['konsumsi', 'corkage'], true) && $hargaLama === null);
        if ($butuhInputAdmin) {
            $key = 'harga_item_' . $idItem;
            $rawHarga = $input[$key] ?? null;
            $harga = is_string($rawHarga) || is_int($rawHarga)
                ? filter_var((string) $rawHarga, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 9999999999]])
                : false;
            if ($harga === false) {
                $errors[$key] = 'Masukkan harga final dalam rupiah (bilangan bulat 0 atau lebih).';
                continue;
            }
            $hargaFinal = (int) $harga;
        } elseif (in_array($jenis, ['konsumsi', 'corkage'], true) && $hargaLama !== null) {
            $hargaFinal = $hargaLama;
        } else {
            $errors['harga_item_' . $idItem] = 'Jenis item belum dapat ditagihkan. Hubungi pengelola.';
            continue;
        }

        if ($jumlah < 1 || $hargaFinal > intdiv(9999999999, max(1, $jumlah))) {
            $errors['harga_item_' . $idItem] = 'Subtotal item melewati batas nominal yang didukung.';
            continue;
        }
        $subtotal = $hargaFinal * $jumlah;
        $hargaItem[$idItem] = ['harga' => $hargaFinal, 'subtotal' => $subtotal, 'billable' => true];

        if (in_array($jenis, ['addon', 'custom_addon'], true)) {
            $jumlahAddon += $subtotal;
        } elseif ($jenis === 'konsumsi') {
            $jumlahKonsumsi += $subtotal;
        } elseif ($jenis === 'corkage') {
            $jumlahCorkage += $subtotal;
        }
    }
    if ($errors !== []) {
        $pdo->rollBack();
        json_error('Lengkapi harga final seluruh opsi sebelum menyetujui.', $errors);
    }

    $sewa = $booking['nilai_sewa_snapshot'] === null
        ? max(0, (int) round((float) $booking['total_biaya']) - $nilaiItemLama)
        : (int) round((float) $booking['nilai_sewa_snapshot']);
    $diskon = (int) round((float) ($booking['nilai_diskon_snapshot'] ?? 0));
    $biayaLayanan = (int) round((float) ($booking['biaya_layanan_snapshot'] ?? 0));
    $total = max(0, $sewa - $diskon) + $biayaLayanan
        + $jumlahAddon + $jumlahKonsumsi + $jumlahCorkage;
    if ($total <= 0 || $total > 9999999999) {
        $pdo->rollBack();
        json_error('Total tagihan final tidak valid.', ['total_biaya' => 'Total harus lebih dari Rp0 dan sesuai batas nominal.']);
    }

    $stmt = $pdo->prepare(
        'UPDATE booking_item
         SET harga_satuan_snapshot = ?, subtotal_snapshot = ?, perlu_penawaran = 0
         WHERE id_booking_item = ? AND id_booking = ?'
    );
    foreach ($hargaItem as $idItem => $nilai) {
        $stmt->execute([
            number_format((float) $nilai['harga'], 2, '.', ''),
            number_format((float) $nilai['subtotal'], 2, '.', ''),
            $idItem,
            (int) $idBooking,
        ]);
    }

    $stmt = $pdo->prepare(
        "UPDATE booking
         SET biaya_addon_snapshot = ?, biaya_konsumsi_snapshot = ?, corkage_fee_snapshot = ?,
             total_biaya = ?, perlu_penawaran = 0, status = 'Disetujui',
             alasan_penolakan = NULL, updated_at = NOW()
         WHERE id_booking = ? AND status = 'Menunggu'"
    );
    $stmt->execute([
        number_format((float) $jumlahAddon, 2, '.', ''),
        number_format((float) $jumlahKonsumsi, 2, '.', ''),
        number_format((float) $jumlahCorkage, 2, '.', ''),
        number_format((float) $total, 2, '.', ''),
        (int) $idBooking,
    ]);
    if ($stmt->rowCount() !== 1) {
        $pdo->rollBack();
        json_error('Status pemesanan berubah. Muat ulang halaman.', [], 409);
    }

    $stmt = $pdo->prepare(
        "INSERT INTO booking_status_log
            (id_booking, status_lama, status_baru, id_pelaku, pelaku, catatan, dibaca, created_at)
         VALUES (?, 'Menunggu', 'Disetujui', ?, 'Admin', ?, 0, NOW())"
    );
    $stmt->execute([
        (int) $idBooking,
        (int) $admin['id_user'],
        'Pemesanan disetujui; harga opsi dan total final telah ditetapkan Admin.',
    ]);

    // Jaga agar perubahan status dan pencatatan tagihan terjadi dalam satu transaksi.
    $stmt = $pdo->prepare('SELECT id_payment, nominal FROM booking_payment WHERE id_booking = ? LIMIT 1 FOR UPDATE');
    $stmt->execute([(int) $idBooking]);
    $pembayaran = $stmt->fetch();
    if (!$pembayaran || abs((float) $pembayaran['nominal'] - $total) > 0.009) {
        throw new RuntimeException('Tagihan final tidak terbentuk sesuai total pemesanan.');
    }

    // Pemesanan Menunggu tidak mengunci slot; setelah slot dipakai, yang bentrok ditolak otomatis.
    $stmt = $pdo->prepare(
        "SELECT id_booking, kode FROM booking
         WHERE id_room = ? AND id_booking <> ? AND status = 'Menunggu'
           AND mulai < ? AND selesai > ?
         ORDER BY mulai ASC, id_booking ASC FOR UPDATE"
    );
    $stmt->execute([
        (int) $booking['id_room'],
        (int) $idBooking,
        (string) $booking['selesai'],
        (string) $booking['mulai'],
    ]);
    $bertabrakan = $stmt->fetchAll();
    foreach ($bertabrakan as $pending) {
        $alasanSistem = 'Ditolak otomatis karena jadwal bertabrakan dengan pemesanan #' . (string) $booking['kode'] . '.';
        $stmtUpdate = $pdo->prepare(
            "UPDATE booking SET status = 'Ditolak', alasan_penolakan = ?, updated_at = NOW()
             WHERE id_booking = ? AND status = 'Menunggu'"
        );
        $stmtUpdate->execute([$alasanSistem, (int) $pending['id_booking']]);
        if ($stmtUpdate->rowCount() === 1) {
            $stmtLog = $pdo->prepare(
                "INSERT INTO booking_status_log
                    (id_booking, status_lama, status_baru, id_pelaku, pelaku, catatan, dibaca, created_at)
                 VALUES (?, 'Menunggu', 'Ditolak', NULL, 'Sistem', ?, 0, NOW())"
            );
            $stmtLog->execute([(int) $pending['id_booking'], $alasanSistem]);
        }
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[VELORA ADMIN BOOKING] Gagal menyetujui pemesanan: ' . $e->getMessage());
    json_error('Pemesanan belum dapat disetujui. Coba lagi atau periksa konfigurasi tagihan.', [], 500);
}

json_ok(
    ['redirect' => url('admin-pemesanan-detail', ['id' => (int) $idBooking])],
    'Pemesanan disetujui dengan harga final. Tagihan QRIS telah dibuat.'
);
