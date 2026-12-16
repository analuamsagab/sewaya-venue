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
    error_log('[VELORA PROFIL] Gagal memverifikasi sesi: ' . $e->getMessage());
    json_error('Akun belum dapat diverifikasi. Coba lagi sebentar.', [], 503);
}

$aktor = auth_user();
$idUser = (int) ($aktor['id_user'] ?? 0);
$aksi = is_string($_GET['action'] ?? null) ? $_GET['action'] : '';
$input = json_input();

switch ($aksi) {
    case 'informasi':
        $nama = trim(is_string($input['nama_lengkap'] ?? null) ? $input['nama_lengkap'] : '');
        $email = mb_strtolower(trim(is_string($input['email'] ?? null) ? $input['email'] : ''));
        $teleponMentah = is_string($input['no_telp'] ?? null) ? $input['no_telp'] : '';
        $telepon = normalisasi_telepon($teleponMentah);

        $galat = [];
        if (mb_strlen($nama) < 2 || mb_strlen($nama) > 100 || preg_match('/\p{C}/u', $nama) === 1) {
            $galat['nama_lengkap'] = 'Nama lengkap 2 sampai 100 karakter dan tidak boleh memuat karakter kontrol.';
        }
        if (!valid_email($email) || mb_strlen($email) > 100) {
            $galat['email'] = 'Format email tidak valid atau melebihi 100 karakter.';
        }
        if (!valid_telepon($telepon)) {
            $galat['no_telp'] = 'Nomor telepon 8 sampai 13 angka.';
        }
        if ($galat !== []) {
            json_error('Periksa kembali informasi akun Anda.', $galat);
        }

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'SELECT nama_lengkap, email, no_telp FROM users WHERE id_user = ? FOR UPDATE'
            );
            $stmt->execute([$idUser]);
            $sebelum = $stmt->fetch();
            if (!$sebelum) {
                $pdo->rollBack();
                json_error('Akun tidak ditemukan.', [], 404);
            }

            $stmt = $pdo->prepare(
                'SELECT email, no_telp FROM users
                 WHERE id_user <> ? AND (email = ? OR no_telp = ?)'
            );
            $stmt->execute([$idUser, $email, $telepon]);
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

            $kolomBerubah = [];
            foreach (['nama_lengkap' => $nama, 'email' => $email, 'no_telp' => $telepon] as $kolom => $nilai) {
                if ((string) $sebelum[$kolom] !== $nilai) {
                    $kolomBerubah[] = $kolom;
                }
            }

            if ($kolomBerubah !== []) {
                $stmt = $pdo->prepare(
                    'UPDATE users SET nama_lengkap = ?, email = ?, no_telp = ? WHERE id_user = ?'
                );
                $stmt->execute([$nama, $email, $telepon, $idUser]);
                profil_catat_aktivitas($pdo, $aktor, 'profile.updated', ['fields' => $kolomBerubah]);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ((string) $e->getCode() === '23000') {
                json_error('Email atau nomor telepon sudah digunakan.', [], 409);
            }
            error_log('[VELORA PROFIL] Gagal menyimpan informasi akun: ' . $e->getMessage());
            json_error('Informasi akun belum dapat disimpan. Coba lagi.', [], 500);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[VELORA PROFIL] Gagal menyimpan informasi akun: ' . $e->getMessage());
            json_error('Informasi akun belum dapat disimpan. Coba lagi.', [], 500);
        }

        if (!auth_session_sinkronkan($pdo)) {
            json_error('Akun tidak aktif. Silakan masuk kembali.', [], 401);
        }
        json_ok(
            ['redirect' => url(match ((string) ($aktor['role'] ?? '')) {
                'Superadmin' => 'superadmin-profil',
                'Admin' => 'admin-profil',
                default => 'profil',
            })],
            'Informasi akun berhasil diperbarui.'
        );

    case 'sandi':
        $sandiLama = is_string($input['password_lama'] ?? null) ? $input['password_lama'] : '';
        $sandiBaru = is_string($input['password_baru'] ?? null) ? $input['password_baru'] : '';
        $ulangi = is_string($input['ulangi_password'] ?? null) ? $input['ulangi_password'] : '';
        $galat = [];

        if ($sandiLama === '' || strlen($sandiLama) > 72) {
            $galat['password_lama'] = 'Masukkan kata sandi saat ini.';
        }
        if (!sandi_memenuhi_kebijakan($sandiBaru)) {
            $galat['password_baru'] = pesan_kebijakan_sandi();
        }
        if ($sandiBaru !== $ulangi) {
            $galat['ulangi_password'] = 'Ulangan kata sandi baru tidak sama.';
        }
        if ($galat !== []) {
            json_error('Periksa kembali kata sandi Anda.', $galat);
        }

        $percobaan = array_values(array_filter(
            (array) ($_SESSION['profile_password_attempts'] ?? []),
            static fn ($waktu): bool => (int) $waktu > time() - 300
        ));
        if (count($percobaan) >= 5) {
            json_error('Terlalu banyak percobaan. Tunggu beberapa menit sebelum mencoba lagi.', [], 429);
        }

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT password FROM users WHERE id_user = ? FOR UPDATE');
            $stmt->execute([$idUser]);
            $hashLama = $stmt->fetchColumn();
            if (!is_string($hashLama) || !password_verify($sandiLama, $hashLama)) {
                $pdo->rollBack();
                $percobaan[] = time();
                $_SESSION['profile_password_attempts'] = $percobaan;
                json_error('Kata sandi saat ini tidak sesuai.', ['password_lama' => 'Periksa kata sandi saat ini.'], 422);
            }
            if (password_verify($sandiBaru, $hashLama)) {
                $pdo->rollBack();
                json_error('Pilih kata sandi baru yang berbeda dari kata sandi saat ini.', ['password_baru' => 'Gunakan kata sandi yang berbeda.']);
            }

            $hashBaru = password_hash($sandiBaru, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id_user = ?');
            $stmt->execute([$hashBaru, $idUser]);
            profil_catat_aktivitas($pdo, $aktor, 'password.changed', ['changed' => true]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[VELORA PROFIL] Gagal memperbarui kata sandi: ' . $e->getMessage());
            json_error('Kata sandi belum dapat diperbarui. Coba lagi.', [], 500);
        }

        unset($_SESSION['profile_password_attempts']);
        session_regenerate_id(true);
        $_SESSION['profil_sandi_berhasil'] = true;
        json_ok(['redirect' => url('profil-sandi-berhasil')], 'Kata sandi berhasil diperbarui.');

    case 'foto':
        if (($aktor['role'] ?? '') !== 'User') {
            json_error('Pengelolaan foto profil hanya tersedia untuk User.', [], 403);
        }
        if (!isset($_FILES['foto']) || !is_array($_FILES['foto'])) {
            json_error('Pilih foto yang akan diunggah.', ['foto' => 'Pilih foto profil terlebih dahulu.']);
        }

        $hasilUpload = simpan_gambar(
            $_FILES['foto'],
            'uploads/profil',
            ['image/jpeg' => 'jpg', 'image/png' => 'png']
        );
        if (empty($hasilUpload['ok']) || !is_string($hasilUpload['path'] ?? null)) {
            $pesanUpload = (string) ($hasilUpload['message'] ?? 'Foto gagal diunggah.');
            json_error($pesanUpload, ['foto' => $pesanUpload], 422);
        }
        $fotoBaru = $hasilUpload['path'];
        $fotoLama = null;

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT foto_profil FROM users WHERE id_user = ? FOR UPDATE');
            $stmt->execute([$idUser]);
            $fotoLamaDb = $stmt->fetchColumn();
            if ($fotoLamaDb === false) {
                $pdo->rollBack();
                profil_foto_hapus_aman($fotoBaru);
                json_error('Akun tidak ditemukan.', [], 404);
            }
            $fotoLama = $fotoLamaDb === null ? null : (string) $fotoLamaDb;
            $stmt = $pdo->prepare('UPDATE users SET foto_profil = ? WHERE id_user = ?');
            $stmt->execute([$fotoBaru, $idUser]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            profil_foto_hapus_aman($fotoBaru);
            error_log('[VELORA PROFIL] Gagal menyimpan foto profil: ' . $e->getMessage());
            json_error('Foto profil belum dapat disimpan. Coba lagi.', [], 500);
        }

        if ($fotoLama !== null && $fotoLama !== $fotoBaru) {
            profil_foto_hapus_aman($fotoLama);
        }
        if (!auth_session_sinkronkan($pdo)) {
            json_error('Akun tidak aktif. Silakan masuk kembali.', [], 401);
        }
        json_ok(['redirect' => url(($aktor['role'] ?? '') === 'Superadmin' ? 'superadmin-profil' : 'profil')], 'Foto profil berhasil diperbarui.');

    case 'foto-hapus':
        if (($aktor['role'] ?? '') !== 'User') {
            json_error('Pengelolaan foto profil hanya tersedia untuk User.', [], 403);
        }

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT foto_profil FROM users WHERE id_user = ? FOR UPDATE');
            $stmt->execute([$idUser]);
            $fotoLamaDb = $stmt->fetchColumn();
            if ($fotoLamaDb === false) {
                $pdo->rollBack();
                json_error('Akun tidak ditemukan.', [], 404);
            }
            $fotoLama = $fotoLamaDb === null ? null : (string) $fotoLamaDb;
            if ($fotoLama !== null) {
                $stmt = $pdo->prepare('UPDATE users SET foto_profil = NULL WHERE id_user = ?');
                $stmt->execute([$idUser]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[VELORA PROFIL] Gagal menghapus foto profil: ' . $e->getMessage());
            json_error('Foto profil belum dapat dihapus. Coba lagi.', [], 500);
        }

        if ($fotoLama !== null) {
            profil_foto_hapus_aman($fotoLama);
        }
        if (!auth_session_sinkronkan($pdo)) {
            json_error('Akun tidak aktif. Silakan masuk kembali.', [], 401);
        }
        json_ok(['redirect' => url(($aktor['role'] ?? '') === 'Superadmin' ? 'superadmin-profil' : 'profil')], 'Foto profil berhasil dihapus.');

    default:
        json_error('Aksi profil tidak dikenal.', [], 404);
}
