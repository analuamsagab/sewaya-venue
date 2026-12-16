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
    error_log('[VELORA SUPERADMIN] Gagal memverifikasi sesi: ' . $e->getMessage());
    json_error('Akun belum dapat diverifikasi. Coba lagi sebentar.', [], 503);
}

$aktor = auth_user();
if (!has_role('Superadmin')) {
    json_error('Aksi ini hanya tersedia untuk Superadmin.', [], 403);
}

$aksi = is_string($_GET['action'] ?? null) ? (string) $_GET['action'] : '';
$input = json_input();

$roleDiizinkan = [];
foreach (superadmin_daftar_role($pdo) as $role) {
    $roleDiizinkan[(int) $role['id_role']] = (string) $role['nama_role'];
}

if ($aksi === 'simpan') {
    $idUser = null;
    if (array_key_exists('id_user', $input) && $input['id_user'] !== '' && $input['id_user'] !== null) {
        $idUser = pemesanan_integer($input['id_user']);
        if ($idUser === false) {
            json_error('Akun tidak valid.', [], 422);
        }
    }

    $nama = trim(is_string($input['nama_lengkap'] ?? null) ? $input['nama_lengkap'] : '');
    $email = mb_strtolower(trim(is_string($input['email'] ?? null) ? $input['email'] : ''));
    $telepon = normalisasi_telepon(is_string($input['no_telp'] ?? null) ? $input['no_telp'] : '');
    $idRole = pemesanan_integer($input['id_role'] ?? null);
    $password = is_string($input['password'] ?? null) ? $input['password'] : '';
    $ulangi = is_string($input['ulangi_password'] ?? null) ? $input['ulangi_password'] : '';
    $errors = [];

    if (mb_strlen($nama) < 2 || mb_strlen($nama) > 100 || preg_match('/\p{C}/u', $nama) === 1) {
        $errors['nama_lengkap'] = 'Nama lengkap 2 sampai 100 karakter dan tidak boleh memuat karakter kontrol.';
    }
    if (!valid_email($email) || mb_strlen($email) > 100) {
        $errors['email'] = 'Format email tidak valid atau melebihi 100 karakter.';
    }
    if (!valid_telepon($telepon)) {
        $errors['no_telp'] = 'Nomor telepon 8 sampai 13 angka.';
    }
    if ($idRole === false || !isset($roleDiizinkan[(int) $idRole])) {
        $errors['id_role'] = 'Pilih role User atau Admin.';
    }
    if ($idUser === null) {
        if (!sandi_memenuhi_kebijakan($password)) {
            $errors['password'] = pesan_kebijakan_sandi();
        }
    } elseif ($password !== '' && !sandi_memenuhi_kebijakan($password)) {
        $errors['password'] = pesan_kebijakan_sandi();
    }
    if ($password !== '' && $password !== $ulangi) {
        $errors['ulangi_password'] = 'Ulangan kata sandi tidak sama.';
    }
    if ($errors !== []) {
        json_error('Periksa kembali data akun.', $errors);
    }

    $sebelum = null;
    try {
        $pdo->beginTransaction();
        if ($idUser !== null) {
            $stmt = $pdo->prepare(
                "SELECT u.*, r.nama_role FROM users u JOIN role r ON r.id_role = u.id_role
                 WHERE u.id_user = ? AND r.nama_role IN ('User', 'Admin') FOR UPDATE"
            );
            $stmt->execute([$idUser]);
            $sebelum = $stmt->fetch();
            if (!$sebelum) {
                $pdo->rollBack();
                json_error('Akun tidak ditemukan atau tidak dapat diubah.', [], 404);
            }
        }

        $stmt = $pdo->prepare(
            'SELECT email, no_telp FROM users WHERE id_user <> ? AND (email = ? OR no_telp = ?)'
        );
        $stmt->execute([$idUser ?? 0, $email, $telepon]);
        $duplikat = $stmt->fetchAll();
        if ($duplikat !== []) {
            $galat = [];
            foreach ($duplikat as $baris) {
                if (mb_strtolower((string) $baris['email']) === $email) {
                    $galat['email'] = 'Email sudah digunakan akun lain.';
                }
                if ((string) $baris['no_telp'] === $telepon) {
                    $galat['no_telp'] = 'Nomor telepon sudah digunakan akun lain.';
                }
            }
            $pdo->rollBack();
            json_error('Email atau nomor telepon sudah digunakan.', $galat, 409);
        }

        if ($idUser === null) {
            $stmt = $pdo->prepare(
                "INSERT INTO users (id_role, nama_lengkap, email, no_telp, password, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 'aktif', NOW(), NOW())"
            );
            $stmt->execute([(int) $idRole, $nama, $email, $telepon, password_hash($password, PASSWORD_DEFAULT)]);
            $idUser = (int) $pdo->lastInsertId();
            profil_catat_aktivitas($pdo, $aktor, 'Akun pengguna dibuat', [
                'id_akun' => $idUser,
                'nama_akun' => $nama,
                'role' => $roleDiizinkan[(int) $idRole] ?? '',
            ]);
        } else {
            $sql = 'UPDATE users SET id_role = ?, nama_lengkap = ?, email = ?, no_telp = ?';
            $parameter = [(int) $idRole, $nama, $email, $telepon];
            if ($password !== '') {
                $sql .= ', password = ?';
                $parameter[] = password_hash($password, PASSWORD_DEFAULT);
            }
            $sql .= ' WHERE id_user = ?';
            $parameter[] = $idUser;
            $stmt = $pdo->prepare($sql);
            $stmt->execute($parameter);
            profil_catat_aktivitas($pdo, $aktor, 'Akun pengguna diperbarui', [
                'id_akun' => $idUser,
                'nama_akun' => $nama,
                'role_sebelum' => (string) ($sebelum['nama_role'] ?? ''),
                'role_sesudah' => $roleDiizinkan[(int) $idRole] ?? '',
                'password_diubah' => $password !== '',
            ]);
        }
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ((string) $e->getCode() === '23000') {
            json_error('Email atau nomor telepon sudah digunakan.', [], 409);
        }
        error_log('[VELORA SUPERADMIN] Gagal menyimpan akun: ' . $e->getMessage());
        json_error('Akun belum dapat disimpan. Coba lagi.', [], 500);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[VELORA SUPERADMIN] Gagal menyimpan akun: ' . $e->getMessage());
        json_error('Akun belum dapat disimpan. Coba lagi.', [], 500);
    }

    json_ok(
        ['redirect' => url('superadmin-akun', ['cari' => $email])],
        $sebelum === null ? 'Akun baru berhasil dibuat.' : 'Data akun berhasil diperbarui.'
    );
}

if ($aksi === 'status') {
    $idUser = pemesanan_integer($input['id_user'] ?? null);
    $status = is_string($input['status'] ?? null) ? (string) $input['status'] : '';
    if ($idUser === false || !in_array($status, ['aktif', 'nonaktif'], true)) {
        json_error('Permintaan status akun tidak valid.', [], 422);
    }
    if ($idUser === (int) ($aktor['id_user'] ?? 0)) {
        json_error('Anda tidak dapat mengubah status akun sendiri.', [], 409);
    }

    try {
        if ($status === 'nonaktif') {
            $hasil = superadmin_nonaktifkan_akun($pdo, (int) $idUser, $aktor);
            $pesan = 'Akun berhasil dinonaktifkan.';
            if ($hasil['booking_dibatalkan'] > 0) {
                $pesan .= ' ' . $hasil['booking_dibatalkan'] . ' pemesanan belum lunas ikut dibatalkan.';
            }
        } else {
            superadmin_aktifkan_akun($pdo, (int) $idUser, $aktor);
            $pesan = 'Akun berhasil diaktifkan kembali.';
        }
    } catch (Throwable $e) {
        error_log('[VELORA SUPERADMIN] Gagal mengubah status akun: ' . $e->getMessage());
        json_error('Status akun belum dapat diubah. Coba lagi.', [], 500);
    }

    json_ok(['redirect' => url('superadmin-akun')], $pesan);
}

if ($aksi === 'akses') {
    $idRole = pemesanan_integer($input['id_role'] ?? null);
    if ($idRole === false || !isset($roleDiizinkan[(int) $idRole])) {
        json_error('Role tidak valid.', [], 422);
    }

    $katalog = superadmin_katalog_permission();
    $permission = [];
    foreach ($input as $kunci => $nilai) {
        if (str_starts_with((string) $kunci, 'permission_') && is_string($nilai) && $nilai === '1') {
            $nama = substr((string) $kunci, strlen('permission_'));
            if (isset($katalog[$nama])) {
                $permission[] = $nama;
            }
        }
    }
    $permission = array_values(array_unique($permission));
    sort($permission);

    try {
        $stmt = $pdo->prepare('UPDATE role SET permission = ? WHERE id_role = ?');
        $stmt->execute([json_encode($permission, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), (int) $idRole]);
        profil_catat_aktivitas($pdo, $aktor, 'Hak akses role diperbarui', [
            'role' => $roleDiizinkan[(int) $idRole] ?? '',
            'jumlah_hak_akses' => count($permission),
        ]);
    } catch (Throwable $e) {
        error_log('[VELORA SUPERADMIN] Gagal menyimpan hak akses: ' . $e->getMessage());
        json_error('Hak akses belum dapat disimpan. Coba lagi.', [], 500);
    }

    json_ok(
        ['redirect' => url('superadmin-akun-akses', ['role' => (int) $idRole])],
        'Hak akses role berhasil diperbarui.'
    );
}

json_error('Aksi Superadmin tidak dikenal.', [], 404);
