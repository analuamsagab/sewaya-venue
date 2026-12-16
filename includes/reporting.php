<?php
declare(strict_types=1);

function laporan_kategori_user(): array
{
    return [
        'Kerusakan',
        'Kebersihan',
        'Ketidaksesuaian Informasi',
        'Pelayanan',
    ];
}

function laporan_kategori_admin(): array
{
    return ['Kerusakan', 'Kehilangan', 'Keterlambatan', 'Pelanggaran'];
}

function laporan_kategori_wajib_booking(string $kategori, bool $admin = false): bool
{
    return $admin || in_array($kategori, ['Kerusakan', 'Kehilangan', 'Keterlambatan'], true);
}

function laporan_status_class(string $status): string
{
    return match ($status) {
        'Diproses' => 'is-processing',
        'Selesai' => 'is-complete',
        default => 'is-waiting',
    };
}

function laporan_direktori_bukti(): string
{
    return dirname(APP_ROOT) . DIRECTORY_SEPARATOR . 'velora-private'
        . DIRECTORY_SEPARATOR . 'laporan';
}

/** Simpan bukti dengan validasi MIME dan nama acak di luar document root. */
function laporan_simpan_bukti(array $file): array
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error !== UPLOAD_ERR_OK) {
        $message = match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran berkas terlalu besar.',
            UPLOAD_ERR_NO_FILE => 'Tidak ada berkas yang dipilih.',
            default => 'Berkas gagal diunggah.',
        };
        return ['ok' => false, 'message' => $message];
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'message' => 'Berkas tidak valid.'];
    }
    if ($size <= 0 || $size > UPLOAD_MAX_BYTES) {
        return ['ok' => false, 'message' => 'Ukuran gambar maksimal 2 MB.'];
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!is_string($mime) || !isset(UPLOAD_MIME_MAP[$mime])) {
        return ['ok' => false, 'message' => 'Format harus JPG, PNG, atau WebP.'];
    }
    if (@getimagesize($tmp) === false) {
        return ['ok' => false, 'message' => 'Berkas bukan gambar yang valid.'];
    }

    $directory = laporan_direktori_bukti();
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        return ['ok' => false, 'message' => 'Penyimpanan bukti laporan tidak dapat disiapkan.'];
    }
    $filename = bin2hex(random_bytes(16)) . '.' . UPLOAD_MIME_MAP[$mime];
    if (!move_uploaded_file($tmp, $directory . DIRECTORY_SEPARATOR . $filename)) {
        return ['ok' => false, 'message' => 'Bukti dokumentasi gagal disimpan.'];
    }

    return ['ok' => true, 'path' => $filename];
}

function laporan_hapus_bukti(string $filename): bool
{
    if (preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/', $filename) !== 1) {
        return false;
    }
    $path = laporan_direktori_bukti() . DIRECTORY_SEPARATOR . $filename;
    return is_file($path) && !is_link($path) && unlink($path);
}

function laporan_buat_kode(PDO $pdo): string
{
    for ($i = 0; $i < 5; $i++) {
        $kode = 'LPR-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $stmt = $pdo->prepare('SELECT 1 FROM laporan WHERE kode = ? LIMIT 1');
        $stmt->execute([$kode]);
        if (!$stmt->fetchColumn()) {
            return $kode;
        }
    }

    throw new RuntimeException('Kode laporan tidak dapat dibuat.');
}
