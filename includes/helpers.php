<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function nama_aplikasi(): string
{
    if (function_exists('superadmin_setting')) {
        $nama = superadmin_setting('nama_platform', '');
        if ($nama !== '') {
            return $nama;
        }
    }

    return (string) config('app.name', 'VELORA');
}

function url(string $page = 'beranda', array $params = []): string
{
    $query = array_merge(['page' => $page], $params);
    return '/?' . http_build_query($query);
}

function url_absolut(string $page, array $params = []): string
{
    $dasar = rtrim((string) config('app.url', ''), '/');
    $bagian = parse_url($dasar);

    if ($dasar === ''
        || filter_var($dasar, FILTER_VALIDATE_URL) === false
        || !is_array($bagian)
        || !in_array(strtolower((string) ($bagian['scheme'] ?? '')), ['http', 'https'], true)
        || empty($bagian['host'])
        || isset($bagian['user'])
        || isset($bagian['pass'])
        || isset($bagian['query'])
        || isset($bagian['fragment'])) {
        throw new RuntimeException('URL aplikasi belum dikonfigurasi dengan benar.');
    }

    return $dasar . url($page, $params);
}

function api_auth(string $aksi): string
{
    return '/api/auth.php?action=' . rawurlencode($aksi);
}

function api_profil(string $aksi): string
{
    return '/api/profil.php?action=' . rawurlencode($aksi);
}

function api_superadmin_akun(string $aksi): string
{
    return '/api/superadmin-akun.php?action=' . rawurlencode($aksi);
}

function api_superadmin_konfigurasi(string $aksi): string
{
    return '/api/superadmin-konfigurasi.php?action=' . rawurlencode($aksi);
}

function api_superadmin_backup(string $aksi): string
{
    return '/api/superadmin-backup.php?action=' . rawurlencode($aksi);
}

function asset(string $path): string
{
    $relative = ltrim($path, '/');
    static $versiBerkas = [];

    if (!array_key_exists($relative, $versiBerkas)) {
        $waktuModifikasi = @filemtime(APP_ROOT . '/' . $relative);
        $versiBerkas[$relative] = $waktuModifikasi === false ? 0 : $waktuModifikasi;
    }

    return '/' . $relative . '?v=' . $versiBerkas[$relative];
}

function redirect(string $page, array $params = []): never
{
    header('Location: ' . url($page, $params));
    exit;
}

function rupiah(float|int|string $amount): string
{
    return 'Rp' . number_format((float) $amount, 0, ',', '.');
}

/** "Rabu, 25 November 2026" */
function tanggal_indonesia(string $datetime): string
{
    $ts    = strtotime($datetime);
    $hari  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    return $hari[(int) date('w', $ts)] . ', ' . (int) date('j', $ts) . ' '
        . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

/** "26 Nov 2026" */
function tanggal_singkat(string $datetime): string
{
    $ts    = strtotime($datetime);
    $bulan = [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];

    return (int) date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

/** Format tanggal pemesanan, termasuk rentang multi-hari. */
function rentang_tanggal(string $mulai, string $selesai): string
{
    $waktuMulai = strtotime($mulai);
    $waktuSelesai = strtotime($selesai);

    if ($waktuMulai === false || $waktuSelesai === false || $waktuSelesai < $waktuMulai) {
        return '';
    }

    if (date('Y-m-d', $waktuMulai) === date('Y-m-d', $waktuSelesai)) {
        return tanggal_singkat($mulai);
    }

    if (date('Y-m', $waktuMulai) === date('Y-m', $waktuSelesai)) {
        $bulan = [
            1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
            'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
        ];

        return date('j', $waktuMulai) . '–' . date('j', $waktuSelesai) . ' '
            . $bulan[(int) date('n', $waktuMulai)] . ' ' . date('Y', $waktuMulai);
    }

    return tanggal_singkat($mulai) . ' – ' . tanggal_singkat($selesai);
}

/** "09.00 – 12.00 WIB" */
function jam_rentang(string $mulai, string $selesai): string
{
    return date('H.i', strtotime($mulai)) . ' – ' . date('H.i', strtotime($selesai)) . ' WIB';
}

/** Format tanggal dan waktu booking untuk daftar maupun ringkasan. */
function rentang_jadwal(string $mulai, string $selesai): string
{
    $tanggal = rentang_tanggal($mulai, $selesai);

    return $tanggal === '' ? '' : $tanggal . ' · ' . jam_rentang($mulai, $selesai);
}

function waktu_relatif(string $datetime): string
{
    $diff = time() - strtotime($datetime);

    if ($diff < 60) {
        return 'baru saja';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' menit lalu';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . ' jam lalu';
    }
    if ($diff < 172800) {
        return 'kemarin';
    }

    return floor($diff / 86400) . ' hari lalu';
}

function nama_depan(string $nama): string
{
    $bagian = preg_split('/\s+/', trim($nama));

    return $bagian[0] ?? $nama;
}

/** "Aditya Pratama" -> "Aditya P."; "Rizqi Hasan F" -> "Rizqi H. F." */
function nama_singkat(string $nama): string
{
    $bagian = preg_split('/\s+/', trim($nama)) ?: [];
    if (count($bagian) < 2) {
        return trim($nama);
    }

    $awal = array_shift($bagian);
    $inisial = array_map(
        static fn (string $kata): string => mb_strtoupper(mb_substr($kata, 0, 1)) . '.',
        $bagian
    );

    return $awal . ' ' . implode(' ', $inisial);
}

function salam(): string
{
    $jam = (int) date('G');

    if ($jam < 11) {
        return 'Selamat pagi';
    }
    if ($jam < 15) {
        return 'Selamat siang';
    }
    if ($jam < 18) {
        return 'Selamat sore';
    }

    return 'Selamat malam';
}

function flash_set(string $key, string $message): void
{
    $_SESSION['flash'][$key] = $message;
}

function flash_get(string $key): ?string
{
    $message = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);

    return $message;
}

function valid_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function sandi_memenuhi_kebijakan(string $sandi): bool
{
    return strlen($sandi) <= 72
        && mb_strlen($sandi) >= 8
        && preg_match('/\p{Lu}/u', $sandi) === 1
        && preg_match('/\p{Ll}/u', $sandi) === 1
        && (preg_match('/\p{N}/u', $sandi) === 1 || preg_match('/[\p{S}\p{P}]/u', $sandi) === 1);
}

function pesan_kebijakan_sandi(): string
{
    return 'Kata sandi 8–72 byte, memuat huruf besar dan kecil, serta angka atau simbol.';
}

/**
 * Rapikan nomor telepon ke bentuk lokal 08... supaya muat di varchar(14).
 * Menerima 08..., 8..., 628..., +62 812-3456-7890, dan spasi/tanda hubung.
 */
function normalisasi_telepon(string $nomor): string
{
    $digit = preg_replace('/\D+/', '', $nomor) ?? '';

    if (str_starts_with($digit, '620')) {
        $digit = '0' . substr($digit, 3);
    } elseif (str_starts_with($digit, '62')) {
        $digit = '0' . substr($digit, 2);
    } elseif (str_starts_with($digit, '8')) {
        $digit = '0' . $digit;
    }

    return $digit;
}

function valid_telepon(string $nomor): bool
{
    return (bool) preg_match('/^[0-9]{8,13}$/', $nomor);
}
