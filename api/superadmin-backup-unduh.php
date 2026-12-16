<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/includes/bootstrap.php';
header('Cache-Control: no-store, private');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    exit('Metode tidak diizinkan.');
}
if (!has_role('Superadmin')) {
    http_response_code(403);
    exit('Berkas ini hanya tersedia untuk Superadmin.');
}

$idBackup = pemesanan_integer($_GET['id'] ?? null);
if ($idBackup === false) {
    http_response_code(404);
    exit('Backup tidak ditemukan.');
}

$pdo = db();
$stmt = $pdo->prepare('SELECT * FROM `backup` WHERE id_backup = ? LIMIT 1');
$stmt->execute([(int) $idBackup]);
$backup = $stmt->fetch();
if (!$backup) {
    http_response_code(404);
    exit('Backup tidak ditemukan.');
}

$namaFile = (string) $backup['nama_file'];
if (preg_match('/\Avelora-\d{8}-\d{6}-[a-f0-9]{8}\.sql\.gz\z/', $namaFile) !== 1) {
    http_response_code(404);
    exit('Berkas backup tidak valid.');
}
$path = superadmin_direktori_backup() . DIRECTORY_SEPARATOR . $namaFile;
if (!is_file($path) || is_link($path)) {
    http_response_code(404);
    exit('Berkas backup tidak ditemukan.');
}

$ukuran = filesize($path);
if ($ukuran === false || hash_file('sha256', $path) !== (string) $backup['checksum_sha256']) {
    http_response_code(409);
    exit('Checksum backup tidak cocok. Berkas mungkin rusak.');
}

header('Content-Type: application/gzip');
header('Content-Disposition: attachment; filename="' . $namaFile . '"');
header('Content-Length: ' . (string) $ukuran);
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
