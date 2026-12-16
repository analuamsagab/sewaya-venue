<?php
declare(strict_types=1);

function auth_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function auth_check(): bool
{
    return isset($_SESSION['user']);
}

/**
 * @return array{ok: bool, message: string}
 */
function auth_login(string $email, string $password, bool $ingat = false): array
{
    $stmt = db()->prepare(
        'SELECT u.id_user, u.nama_lengkap, u.email, u.no_telp, u.foto_profil, u.password, u.status,
                r.id_role, r.nama_role, r.permission
         FROM users u
         JOIN role r ON r.id_role = u.id_role
         WHERE u.email = ?
         LIMIT 1'
    );
    $stmt->execute([$email]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($password, (string) $row['password'])) {
        return ['ok' => false, 'message' => 'Email atau kata sandi salah.'];
    }

    if ($row['status'] !== 'aktif') {
        return ['ok' => false, 'message' => 'Akun Anda tidak aktif. Hubungi admin.'];
    }

    $permission = json_decode((string) $row['permission'], true);

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id_user'      => (int) $row['id_user'],
        'nama_lengkap' => (string) $row['nama_lengkap'],
        'email'        => (string) $row['email'],
        'no_telp'      => (string) $row['no_telp'],
        'foto_profil'  => $row['foto_profil'] === null ? null : (string) $row['foto_profil'],
        'id_role'      => (int) $row['id_role'],
        'role'         => (string) $row['nama_role'],
        'permission'   => is_array($permission) ? $permission : [],
    ];
    $_SESSION['last_activity'] = time();

    try {
        $ip = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP);
        $stmt = db()->prepare('UPDATE users SET last_login_at = NOW(), last_login_ip = ? WHERE id_user = ?');
        $stmt->execute([$ip === false ? null : (string) $ip, (int) $row['id_user']]);
    } catch (Throwable $e) {
        error_log('[VELORA AUTH] Gagal mencatat waktu masuk: ' . $e->getMessage());
    }

    if ($ingat) {
        $_SESSION['remember'] = true;
        setcookie('velora_ingat', '1', [
            'expires'  => time() + 2592000,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    return ['ok' => true, 'message' => 'Berhasil masuk.'];
}

function auth_logout(): void
{
    unset(
        $_SESSION['user'],
        $_SESSION['last_activity'],
        $_SESSION['remember'],
        $_SESSION['qris_tokens'],
        $_SESSION['qris_dibuat'],
        $_SESSION['denda_qris_tokens'],
        $_SESSION['denda_qris_dibuat'],
        $_SESSION['laporan_dibuat'],
        $_SESSION['draf_pemesanan'],
        $_SESSION['tujuan_setelah_masuk'],
        $_SESSION['pemesanan_konfirmasi'],
        $_SESSION['profil_sandi_berhasil'],
        $_SESSION['profile_password_attempts']
    );
    setcookie('velora_ingat', '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_regenerate_id(true);
}

function auth_require(): void
{
    if (!auth_check()) {
        flash_set('info', 'Silakan masuk dulu untuk memesan ruangan.');
        redirect('login');
    }

    if (!auth_session_perbarui()) {
        flash_set('error', 'Sesi berakhir karena tidak ada aktivitas. Silakan masuk lagi.');
        redirect('login');
    }

    try {
        $akunAktif = auth_session_sinkronkan(db());
    } catch (Throwable $e) {
        error_log('[VELORA AUTH] Gagal memverifikasi akun sesi: ' . $e->getMessage());
        http_response_code(503);
        exit('Akun belum dapat diverifikasi. Silakan coba lagi sebentar.');
    }

    if (!$akunAktif) {
        flash_set('error', 'Akun Anda tidak aktif. Hubungi admin.');
        redirect('login');
    }
}

function auth_session_perbarui(): bool
{
    if (!auth_check()) {
        return false;
    }

    $idle = (int) config('app.session_idle_minutes', 30) * 60;
    $last = (int) ($_SESSION['last_activity'] ?? time());
    if (empty($_SESSION['remember']) && $idle > 0 && (time() - $last) > $idle) {
        auth_logout();
        return false;
    }

    $_SESSION['last_activity'] = time();

    return true;
}

/** Segarkan peran dan izin dari database serta tolak akun yang tidak aktif. */
function auth_session_sinkronkan(PDO $pdo): bool
{
    if (!auth_check()) {
        return false;
    }

    $idUser = filter_var(
        $_SESSION['user']['id_user'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    if ($idUser === false) {
        auth_logout();
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT u.id_user, u.nama_lengkap, u.email, u.no_telp, u.foto_profil, u.status,
                r.id_role, r.nama_role, r.permission
         FROM users u JOIN role r ON r.id_role = u.id_role
         WHERE u.id_user = ? LIMIT 1'
    );
    $stmt->execute([(int) $idUser]);
    $row = $stmt->fetch();

    if (!$row || $row['status'] !== 'aktif') {
        auth_logout();
        return false;
    }

    $permission = json_decode((string) $row['permission'], true);
    $_SESSION['user'] = [
        'id_user' => (int) $row['id_user'],
        'nama_lengkap' => (string) $row['nama_lengkap'],
        'email' => (string) $row['email'],
        'no_telp' => (string) $row['no_telp'],
        'foto_profil' => $row['foto_profil'] === null ? null : (string) $row['foto_profil'],
        'id_role' => (int) $row['id_role'],
        'role' => (string) $row['nama_role'],
        'permission' => is_array($permission) ? $permission : [],
    ];

    return true;
}

function auth_guest(): void
{
    if (auth_check() && !auth_session_perbarui()) {
        flash_set('error', 'Sesi berakhir karena tidak ada aktivitas. Silakan masuk lagi.');
        return;
    }

    if (auth_check()) {
        if (in_array((string) (auth_user()['role'] ?? ''), ['Admin', 'Superadmin'], true)) {
            redirect('dashboard');
        }

        $draf = $_SESSION['draf_pemesanan'] ?? null;
        $idRoom = is_array($draf)
            ? pemesanan_integer($draf['id_room'] ?? null)
            : false;
        if ($idRoom !== false) {
            redirect('ruangan', ['id' => $idRoom]);
        }
        redirect('dashboard');
    }
}

function can(string $permission): bool
{
    $user = auth_user();
    if ($user === null) {
        return false;
    }

    $list = $user['permission'] ?? [];

    return in_array('*', $list, true) || in_array($permission, $list, true);
}

function has_role(string $role): bool
{
    return (auth_user()['role'] ?? '') === $role;
}

function is_admin_role(): bool
{
    return in_array(auth_user()['role'] ?? '', ['Admin', 'Superadmin'], true);
}
