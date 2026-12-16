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
    json_error('Sesi Anda berakhir. Silakan masuk kembali.', [], 401);
}

try {
    $pdo = db();
    if (!auth_session_sinkronkan($pdo)) {
        json_error('Sesi akun tidak aktif. Silakan masuk kembali.', [], 401);
    }
} catch (Throwable $e) {
    error_log('[VELORA ADMIN PAYMENT] Gagal memverifikasi sesi: ' . $e->getMessage());
    json_error('Akun belum dapat diverifikasi. Coba lagi sebentar.', [], 503);
}

$admin = auth_user();
if (!is_admin_role()) {
    json_error('Aksi ini hanya tersedia untuk Admin.', [], 403);
}

$aksi = is_string($_GET['action'] ?? null) ? (string) $_GET['action'] : '';

if ($aksi === 'qris-simpan') {
    $namaMerchant = is_string($_POST['nama_merchant'] ?? null) ? trim($_POST['nama_merchant']) : '';
    if ($namaMerchant === '' || mb_strlen($namaMerchant) > 100 || preg_match('/\p{C}/u', $namaMerchant) === 1) {
        json_error('Periksa kembali nama merchant.', ['nama_merchant' => 'Nama merchant wajib diisi dan maksimal 100 karakter.']);
    }

    $pengaturanLama = pembayaran_qris_pengaturan($pdo);
    $gambarLama = $pengaturanLama['gambar'];
    $gambarBaru = $gambarLama;
    $file = $_FILES['gambar_qris'] ?? null;
    if ($file !== null) {
        if (!is_array($file)
            || !is_int($file['error'] ?? null)
            || !is_int($file['size'] ?? null)
            || !is_string($file['tmp_name'] ?? null)) {
            json_error('Berkas gambar QRIS tidak valid.', ['gambar_qris' => 'Pilih gambar QRIS yang valid.']);
        }
        if ($file['error'] !== UPLOAD_ERR_NO_FILE) {
            $hasilUpload = simpan_gambar($file, 'uploads/qris');
            if (empty($hasilUpload['ok'])) {
                json_error((string) ($hasilUpload['message'] ?? 'Gambar QRIS tidak valid.'), ['gambar_qris' => (string) ($hasilUpload['message'] ?? 'Gambar QRIS tidak valid.')]);
            }
            $gambarBaru = (string) $hasilUpload['path'];
        }
    }

    if ($gambarBaru === '' || pembayaran_qris_gambar_url($gambarBaru) === null) {
        json_error('Unggah gambar QRIS terlebih dahulu.', ['gambar_qris' => 'Gambar QRIS wajib tersedia.']);
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'INSERT INTO app_setting (kunci, nilai) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)'
        );
        $stmt->execute(['qris_nama_merchant', $namaMerchant]);
        $stmt->execute(['qris_gambar', $gambarBaru]);
        profil_catat_aktivitas($pdo, $admin, 'Pengaturan QRIS diperbarui', [
            'nama_merchant_sebelum' => $pengaturanLama['nama_merchant'],
            'nama_merchant_sesudah' => $namaMerchant,
            'gambar_qris' => $gambarBaru !== $gambarLama ? 'Diperbarui' : 'Tidak berubah',
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($gambarBaru !== $gambarLama) {
            hapus_gambar($gambarBaru);
        }
        error_log('[VELORA ADMIN PAYMENT] Gagal menyimpan pengaturan QRIS: ' . $e->getMessage());
        json_error('Informasi QRIS belum dapat disimpan. Coba lagi.', [], 500);
    }

    json_ok(['redirect' => url('admin-pembayaran', ['tab' => 'qris'])], 'Informasi QRIS berhasil disimpan.');
}

if ($aksi === 'denda-lunas') {
    $input = json_input();
    $idDenda = pemesanan_integer($input['id_denda'] ?? null);
    if ($idDenda === false) {
        json_error('Tagihan denda tidak valid.', [], 422);
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT id_denda, status FROM denda WHERE id_denda = ? FOR UPDATE');
        $stmt->execute([$idDenda]);
        $denda = $stmt->fetch();
        if (!$denda) {
            $pdo->rollBack();
            json_error('Tagihan denda tidak ditemukan.', [], 404);
        }
        if ($denda['status'] !== 'Belum Dibayar') {
            $pdo->rollBack();
            json_error('Tagihan ini sudah tercatat Lunas.', [], 409);
        }

        $stmt = $pdo->prepare(
            "UPDATE denda
             SET status = 'Lunas', lunas_at = NOW(), token_hash = NULL,
                 token_expires_at = NULL, token_used_at = NULL, updated_at = NOW()
             WHERE id_denda = ? AND status = 'Belum Dibayar'"
        );
        $stmt->execute([(int) $idDenda]);
        if ($stmt->rowCount() !== 1) {
            $pdo->rollBack();
            json_error('Status tagihan berubah. Muat ulang halaman.', [], 409);
        }

        $stmt = $pdo->prepare(
            "INSERT INTO denda_status_log
                (id_denda, status_lama, status_baru, id_pelaku, peran_pelaku, catatan, created_at)
             VALUES (?, 'Belum Dibayar', 'Lunas', ?, 'Admin', 'Pembayaran denda dicatat Admin setelah diterima.', NOW())"
        );
        $stmt->execute([(int) $idDenda, (int) $admin['id_user']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[VELORA ADMIN PAYMENT] Gagal mencatat pembayaran denda: ' . $e->getMessage());
        json_error('Pembayaran denda belum dapat dicatat. Coba lagi.', [], 500);
    }

    json_ok(['redirect' => url('admin-pembayaran', ['tab' => 'denda'])], 'Pembayaran denda berhasil dicatat.');
}

json_error('Aksi pembayaran tidak dikenal.', [], 404);
