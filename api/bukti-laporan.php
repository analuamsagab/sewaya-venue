<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/includes/bootstrap.php';
auth_require();
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$idLaporan = pemesanan_integer($_GET['id'] ?? null);
if ($idLaporan === false) {
    http_response_code(404);
    exit('Bukti tidak ditemukan.');
}

$user = auth_user();
$pdo = db();
$stmt = $pdo->prepare(
    'SELECT id_pelapor, id_pengguna_terlapor, bukti_path
     FROM laporan WHERE id_laporan = ? LIMIT 1'
);
$stmt->execute([$idLaporan]);
$laporan = $stmt->fetch();
if (!$laporan) {
    http_response_code(404);
    exit('Bukti tidak ditemukan.');
}

$bolehLihat = is_admin_role()
    || (int) $laporan['id_pelapor'] === (int) $user['id_user']
    || (int) ($laporan['id_pengguna_terlapor'] ?? 0) === (int) $user['id_user'];
$namaFile = (string) ($laporan['bukti_path'] ?? '');
if (!$bolehLihat || preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/', $namaFile) !== 1) {
    http_response_code(404);
    exit('Bukti tidak ditemukan.');
}

$path = laporan_direktori_bukti() . DIRECTORY_SEPARATOR . $namaFile;
if (!is_file($path) || is_link($path)) {
    http_response_code(404);
    exit('Bukti tidak ditemukan.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
$tipeDiizinkan = ['image/jpeg', 'image/png', 'image/webp'];
if (!is_string($mime) || !in_array($mime, $tipeDiizinkan, true)) {
    http_response_code(404);
    exit('Bukti tidak ditemukan.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: inline; filename="bukti-laporan.' . match ($mime) {
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    default => 'webp',
} . '"');
readfile($path);
exit;
