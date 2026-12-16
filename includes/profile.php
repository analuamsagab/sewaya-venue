<?php
declare(strict_types=1);

function profil_ambil(PDO $pdo, int $idUser): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id_user, nama_lengkap, email, no_telp, foto_profil, status
         FROM users WHERE id_user = ? LIMIT 1'
    );
    $stmt->execute([$idUser]);
    $profil = $stmt->fetch();

    return $profil ?: null;
}

function profil_foto_url(mixed $path): ?string
{
    if (!is_string($path)
        || preg_match('#^uploads/profil/[a-f0-9]{32}\.(?:jpg|png)$#D', $path) !== 1) {
        return null;
    }

    return '/' . $path;
}

function profil_inisial(string $nama): string
{
    $bagian = preg_split('/\s+/u', trim($nama), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if ($bagian === []) {
        return 'V';
    }

    $inisial = mb_substr($bagian[0], 0, 1);
    if (count($bagian) > 1) {
        $inisial .= mb_substr($bagian[count($bagian) - 1], 0, 1);
    }

    return mb_strtoupper($inisial);
}

function profil_foto_hapus_aman(?string $path): bool
{
    $url = profil_foto_url($path);
    if ($url === null) {
        return false;
    }

    $direktori = APP_ROOT . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'profil';
    $pathFile = APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($url, '/'));
    $direktoriYangDiharapkan = APP_ROOT . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'profil';
    if (is_link($direktori) || is_link($pathFile)) {
        return false;
    }

    $direktoriAsli = realpath($direktori);
    $fileAsli = realpath($pathFile);
    if ($direktoriAsli === false
        || $fileAsli === false
        || !is_file($fileAsli)
        || strcasecmp($direktoriAsli, $direktoriYangDiharapkan) !== 0) {
        return false;
    }

    $awalanAman = rtrim($direktoriAsli, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with($fileAsli, $awalanAman)) {
        return false;
    }

    return unlink($fileAsli);
}

/** @param array<string, scalar|array|null> $detail */
function profil_catat_aktivitas(PDO $pdo, array $aktor, string $aksi, array $detail): void
{
    if (!in_array((string) ($aktor['role'] ?? ''), ['Admin', 'Superadmin'], true)) {
        return;
    }

    $json = json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $stmt = $pdo->prepare(
        'INSERT INTO activity_log (id_user, nama_aktor, aksi, detail) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([(int) $aktor['id_user'], (string) ($aktor['nama_lengkap'] ?? 'Admin'), $aksi, $json]);
}
