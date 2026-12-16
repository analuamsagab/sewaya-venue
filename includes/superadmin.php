<?php
declare(strict_types=1);

/** @return array<string, string> */
function superadmin_pengaturan_default(): array
{
    return [
        'nama_platform' => 'VELORA',
        'email_notifikasi' => 'notifikasi@velora.id',
        'zona_waktu' => 'Asia/Jakarta',
        'maintenance_mode' => '0',
        'jam_buka_weekday' => '07:00',
        'jam_tutup_weekday' => '21:00',
        'jam_buka_weekend' => '09:00',
        'jam_tutup_weekend' => '18:00',
        'tutup_hari_libur' => '1',
        'batas_durasi_jam' => '8',
        'batas_pemesanan_hari' => '30',
        'batas_bayar_jam' => '24',
        'toleransi_keterlambatan_menit' => '15',
        'tarif_denda_per_jam' => '75000',
        'diskon_aktif' => '1',
        'diskon_minimal_jam' => '4',
        'diskon_persen_harian' => '5',
        'diskon_persen_full_day' => '10',
        'diskon_persen_multihari' => '10',
        'diskon_persen_mingguan' => '15',
        'diskon_keterangan' => 'Diskon berlaku untuk pemesanan yang memenuhi ketentuan durasi minimum.',
    ];
}

/** @return array<string, string> */
function superadmin_pengaturan_semua(PDO $pdo): array
{
    $nilai = superadmin_pengaturan_default();
    foreach ($pdo->query('SELECT kunci, nilai FROM app_setting') as $baris) {
        $nilai[(string) $baris['kunci']] = (string) $baris['nilai'];
    }

    return $nilai;
}

function superadmin_setting(string $kunci, ?string $default = null): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = superadmin_pengaturan_default();
        try {
            foreach (db()->query('SELECT kunci, nilai FROM app_setting') as $baris) {
                $cache[(string) $baris['kunci']] = (string) $baris['nilai'];
            }
        } catch (Throwable $e) {
            error_log('[VELORA SETTING] Gagal membaca app_setting: ' . $e->getMessage());
        }
    }

    return array_key_exists($kunci, $cache) ? $cache[$kunci] : ($default ?? '');
}

function superadmin_setting_int(string $kunci, int $default): int
{
    $nilai = superadmin_setting($kunci, (string) $default);
    return preg_match('/\A\d+\z/', $nilai) === 1 ? (int) $nilai : $default;
}

function superadmin_setting_bool(string $kunci, bool $default = false): bool
{
    $nilai = superadmin_setting($kunci, $default ? '1' : '0');
    return in_array($nilai, ['1', 'true', 'aktif'], true);
}

function superadmin_maintenance_aktif(): bool
{
    return superadmin_setting_bool('maintenance_mode');
}

/** @param array<string, string> $nilai */
function superadmin_simpan_pengaturan(PDO $pdo, array $nilai): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO app_setting (kunci, nilai) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)'
    );
    foreach ($nilai as $kunci => $isi) {
        $stmt->execute([(string) $kunci, (string) $isi]);
    }
}

function superadmin_prefix_akun(string $role): string
{
    return match ($role) {
        'Admin' => 'ADM',
        'Superadmin' => 'SA',
        default => 'USR',
    };
}

function superadmin_id_akun(int $idUser, string $role): string
{
    return superadmin_prefix_akun($role) . '-' . str_pad((string) $idUser, 4, '0', STR_PAD_LEFT);
}

function superadmin_label_role(string $role): string
{
    return match ($role) {
        'Admin' => 'Admin — Operasional',
        'Superadmin' => 'Superadmin Utama',
        default => 'User — Penyewa',
    };
}

/** @return array<string, array{label: string, grup: string}> */
function superadmin_katalog_permission(): array
{
    return [
        'dashboard.view' => ['label' => 'Melihat dashboard', 'grup' => 'Umum'],
        'booking.create' => ['label' => 'Membuat pemesanan', 'grup' => 'Pemesanan'],
        'booking.cancel' => ['label' => 'Membatalkan pemesanan', 'grup' => 'Pemesanan'],
        'booking.approve' => ['label' => 'Menyetujui pemesanan', 'grup' => 'Pemesanan'],
        'booking.reject' => ['label' => 'Menolak pemesanan', 'grup' => 'Pemesanan'],
        'room.manage' => ['label' => 'Mengelola ruangan', 'grup' => 'Ruangan & Layanan'],
        'service.manage' => ['label' => 'Mengelola layanan', 'grup' => 'Ruangan & Layanan'],
        'payment.manage' => ['label' => 'Mengelola pembayaran', 'grup' => 'Pembayaran & Laporan'],
        'report.create' => ['label' => 'Membuat laporan', 'grup' => 'Pembayaran & Laporan'],
        'report.manage' => ['label' => 'Menindaklanjuti laporan', 'grup' => 'Pembayaran & Laporan'],
        'rating.create' => ['label' => 'Memberi rating', 'grup' => 'Evaluasi'],
        'rating.view' => ['label' => 'Melihat rating & ulasan', 'grup' => 'Evaluasi'],
        'activity.view' => ['label' => 'Melihat activity log', 'grup' => 'Evaluasi'],
        'account.manage' => ['label' => 'Mengelola akun pengguna', 'grup' => 'Sistem'],
        'system.configure' => ['label' => 'Mengubah konfigurasi sistem', 'grup' => 'Sistem'],
        'backup.manage' => ['label' => 'Mengelola backup & recovery', 'grup' => 'Sistem'],
    ];
}

/** @param list<string> $permission */
function superadmin_ringkasan_permission(array $permission): string
{
    if (in_array('*', $permission, true)) {
        return 'Akses penuh ke seluruh modul sistem.';
    }
    $katalog = superadmin_katalog_permission();
    $label = [];
    foreach ($permission as $kunci) {
        if (isset($katalog[$kunci])) {
            $label[] = $katalog[$kunci]['label'];
        }
    }

    return $label === [] ? 'Belum ada hak akses yang dipilih.' : implode(', ', array_slice($label, 0, 3)) . (count($label) > 3 ? ', dan lainnya.' : '.');
}

/** @return array{0: string, 1: list<mixed>} */
function superadmin_filter_akun(string $cari, int $idRole, string $status): array
{
    $kondisi = ["r.nama_role IN ('User', 'Admin')"];
    $parameter = [];
    if ($cari !== '') {
        $kondisi[] = '(u.nama_lengkap LIKE ? OR u.email LIKE ? OR u.no_telp LIKE ?)';
        $parameter[] = '%' . $cari . '%';
        $parameter[] = '%' . $cari . '%';
        $parameter[] = '%' . $cari . '%';
    }
    if ($idRole > 0) {
        $kondisi[] = 'u.id_role = ?';
        $parameter[] = $idRole;
    }
    if (in_array($status, ['aktif', 'nonaktif'], true)) {
        $kondisi[] = 'u.status = ?';
        $parameter[] = $status;
    }

    return [implode(' AND ', $kondisi), $parameter];
}

function superadmin_jumlah_akun(PDO $pdo, string $cari = '', int $idRole = 0, string $status = ''): int
{
    [$where, $parameter] = superadmin_filter_akun($cari, $idRole, $status);
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM users u JOIN role r ON r.id_role = u.id_role WHERE ' . $where
    );
    $stmt->execute($parameter);

    return (int) $stmt->fetchColumn();
}

/** @return list<array<string, mixed>> */
function superadmin_daftar_akun(PDO $pdo, string $cari = '', int $idRole = 0, string $status = '', ?int $batas = 200, int $offset = 0): array
{
    [$where, $parameter] = superadmin_filter_akun($cari, $idRole, $status);
    $sql = 'SELECT u.id_user, u.nama_lengkap, u.email, u.no_telp, u.status, u.created_at,
                   u.updated_at, u.deactivated_at, u.last_login_at,
                   r.id_role, r.nama_role, r.permission
            FROM users u JOIN role r ON r.id_role = u.id_role
            WHERE ' . $where . '
            ORDER BY FIELD(u.status, \'aktif\', \'nonaktif\'), u.nama_lengkap';
    if ($batas !== null) {
        $sql .= ' LIMIT ' . max(0, $batas) . ' OFFSET ' . max(0, $offset);
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parameter);

    return $stmt->fetchAll();
}

/** @return array<string, int> */
function superadmin_ringkasan_akun(PDO $pdo): array
{
    $baris = $pdo->query(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(r.nama_role = 'User'), 0) AS user,
                COALESCE(SUM(r.nama_role = 'Admin'), 0) AS admin,
                COALESCE(SUM(u.status = 'aktif'), 0) AS aktif,
                COALESCE(SUM(u.status <> 'aktif'), 0) AS nonaktif,
                COALESCE(SUM(u.created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')), 0) AS baru_bulan_ini
         FROM users u JOIN role r ON r.id_role = u.id_role"
    )->fetch() ?: [];

    return [
        'total' => (int) ($baris['total'] ?? 0),
        'user' => (int) ($baris['user'] ?? 0),
        'admin' => (int) ($baris['admin'] ?? 0),
        'aktif' => (int) ($baris['aktif'] ?? 0),
        'nonaktif' => (int) ($baris['nonaktif'] ?? 0),
        'baru_bulan_ini' => (int) ($baris['baru_bulan_ini'] ?? 0),
    ];
}

/** @return array<string, mixed>|null */
function superadmin_ambil_akun(PDO $pdo, int $idUser): ?array
{
    $stmt = $pdo->prepare(
        "SELECT u.*, r.nama_role, r.permission
         FROM users u JOIN role r ON r.id_role = u.id_role
         WHERE u.id_user = ? AND r.nama_role IN ('User', 'Admin') LIMIT 1"
    );
    $stmt->execute([$idUser]);
    $akun = $stmt->fetch();

    return $akun ?: null;
}

/** @return list<array<string, mixed>> */
function superadmin_daftar_role(PDO $pdo): array
{
    return $pdo->query(
        "SELECT id_role, nama_role, permission FROM role
         WHERE nama_role IN ('User', 'Admin') ORDER BY id_role"
    )->fetchAll();
}

/**
 * Nonaktifkan akun dan batalkan booking yang belum lunas.
 * @return array{booking_dibatalkan: int}
 */
function superadmin_nonaktifkan_akun(PDO $pdo, int $idUser, array $aktor): array
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "SELECT u.id_user, u.nama_lengkap, u.status, r.nama_role
             FROM users u JOIN role r ON r.id_role = u.id_role
             WHERE u.id_user = ? FOR UPDATE"
        );
        $stmt->execute([$idUser]);
        $akun = $stmt->fetch();
        if (!$akun || $akun['nama_role'] === 'Superadmin') {
            $pdo->rollBack();
            throw new RuntimeException('Akun tidak dapat dinonaktifkan.');
        }
        if ($akun['status'] !== 'aktif') {
            $pdo->rollBack();
            return ['booking_dibatalkan' => 0];
        }

        $stmt = $pdo->prepare(
            "UPDATE users SET status = 'nonaktif', deactivated_at = NOW() WHERE id_user = ?"
        );
        $stmt->execute([$idUser]);

        $stmt = $pdo->prepare(
            "SELECT b.id_booking, b.status
             FROM booking b
             WHERE b.id_user = ?
               AND b.status IN ('Menunggu', 'Disetujui')
               AND NOT EXISTS (
                   SELECT 1 FROM booking_payment p
                   WHERE p.id_booking = b.id_booking AND p.status = 'Lunas'
               )
             FOR UPDATE"
        );
        $stmt->execute([$idUser]);
        $daftarBooking = $stmt->fetchAll();
        $alasan = 'Pemesanan dibatalkan karena akun dinonaktifkan oleh Superadmin.';
        $jumlah = 0;
        foreach ($daftarBooking as $booking) {
            $stmt = $pdo->prepare(
                "UPDATE booking SET status = 'Dibatalkan', alasan_pembatalan = ?, updated_at = NOW()
                 WHERE id_booking = ? AND status IN ('Menunggu', 'Disetujui')"
            );
            $stmt->execute([$alasan, (int) $booking['id_booking']]);
            if ($stmt->rowCount() !== 1) {
                continue;
            }
            $stmt = $pdo->prepare(
                "INSERT INTO booking_status_log
                    (id_booking, status_lama, status_baru, pelaku, catatan, dibaca, created_at)
                 VALUES (?, ?, 'Dibatalkan', 'Sistem', ?, 0, NOW())"
            );
            $stmt->execute([(int) $booking['id_booking'], (string) $booking['status'], $alasan]);
            $jumlah++;
        }

        profil_catat_aktivitas($pdo, $aktor, 'Akun dinonaktifkan', [
            'id_akun' => $idUser,
            'nama_akun' => (string) $akun['nama_lengkap'],
            'booking_dibatalkan' => $jumlah,
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return ['booking_dibatalkan' => $jumlah];
}

function superadmin_aktifkan_akun(PDO $pdo, int $idUser, array $aktor): void
{
    $stmt = $pdo->prepare(
        "SELECT u.nama_lengkap, u.status, r.nama_role
         FROM users u JOIN role r ON r.id_role = u.id_role WHERE u.id_user = ? LIMIT 1"
    );
    $stmt->execute([$idUser]);
    $akun = $stmt->fetch();
    if (!$akun || $akun['nama_role'] === 'Superadmin') {
        throw new RuntimeException('Akun tidak ditemukan.');
    }
    if ($akun['status'] === 'aktif') {
        return;
    }

    $stmt = $pdo->prepare("UPDATE users SET status = 'aktif', deactivated_at = NULL WHERE id_user = ?");
    $stmt->execute([$idUser]);
    profil_catat_aktivitas($pdo, $aktor, 'Akun diaktifkan kembali', [
        'id_akun' => $idUser,
        'nama_akun' => (string) $akun['nama_lengkap'],
    ]);
}

function superadmin_direktori_backup(): string
{
    return dirname(APP_ROOT) . DIRECTORY_SEPARATOR . 'velora-private' . DIRECTORY_SEPARATOR . 'backup';
}

function superadmin_format_ukuran(int $ukuran): string
{
    if ($ukuran >= 1048576) {
        return number_format($ukuran / 1048576, 1, ',', '.') . ' MB';
    }
    if ($ukuran >= 1024) {
        return number_format($ukuran / 1024, 1, ',', '.') . ' KB';
    }

    return $ukuran . ' B';
}

/** @return list<array<string, mixed>> */
function superadmin_riwayat_backup(PDO $pdo, ?int $batas = 100, int $offset = 0): array
{
    $sql = 'SELECT b.*, u.nama_lengkap AS nama_pembuat, p.nama_lengkap AS nama_pemulih
         FROM `backup` b
         LEFT JOIN users u ON u.id_user = b.dibuat_oleh
         LEFT JOIN users p ON p.id_user = b.dipulihkan_oleh
         ORDER BY b.created_at DESC, b.id_backup DESC';
    if ($batas !== null) {
        $sql .= ' LIMIT ' . max(0, $batas) . ' OFFSET ' . max(0, $offset);
    }

    return $pdo->query($sql)->fetchAll();
}

function superadmin_dump_sql(PDO $pdo): string
{
    $tabel = [];
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $nama) {
        $nama = (string) $nama;
        if ($nama === 'backup' || preg_match('/\A[A-Za-z0-9_]+\z/', $nama) !== 1) {
            continue;
        }
        $tabel[] = $nama;
    }

    $sql = "-- VELORA backup database\n";
    $sql .= "-- Dibuat: " . date('Y-m-d H:i:s') . " WIB\n";
    $sql .= "SET NAMES utf8mb4;\n";
    $sql .= "SET time_zone = '+07:00';\n";
    $sql .= "SET FOREIGN_KEY_CHECKS = 0;\n";

    foreach ($tabel as $nama) {
        $sql .= "\nDELETE FROM `{$nama}`;\n";
        $kolom = [];
        foreach ($pdo->query("SHOW COLUMNS FROM `{$nama}`")->fetchAll() as $info) {
            $kolom[] = '`' . (string) $info['Field'] . '`';
        }
        if ($kolom === []) {
            continue;
        }
        $daftar = $pdo->query("SELECT * FROM `{$nama}`")->fetchAll();
        if ($daftar === []) {
            continue;
        }
        $potongan = [];
        foreach ($daftar as $baris) {
            $nilai = [];
            foreach ($baris as $isi) {
                $nilai[] = $isi === null ? 'NULL' : $pdo->quote((string) $isi);
            }
            $potongan[] = '(' . implode(', ', $nilai) . ')';
        }
        foreach (array_chunk($potongan, 200) as $grup) {
            $sql .= 'INSERT INTO `' . $nama . '` (' . implode(', ', $kolom) . ") VALUES\n"
                . implode(",\n", $grup) . ";\n";
        }
    }

    $sql .= "\nSET FOREIGN_KEY_CHECKS = 1;\n";

    return $sql;
}

/** @return list<string> */
function superadmin_split_sql(string $sql): array
{
    $hasil = [];
    $buffer = '';
    $dalamKutip = false;
    $dalamKutipGanda = false;
    $dalamBacktick = false;
    $panjang = strlen($sql);
    for ($i = 0; $i < $panjang; $i++) {
        $karakter = $sql[$i];
        if ($dalamKutip) {
            $buffer .= $karakter;
            if ($karakter === '\\' && $i + 1 < $panjang) {
                $buffer .= $sql[++$i];
            } elseif ($karakter === "'") {
                if ($i + 1 < $panjang && $sql[$i + 1] === "'") {
                    $buffer .= $sql[++$i];
                } else {
                    $dalamKutip = false;
                }
            }
            continue;
        }
        if ($dalamKutipGanda) {
            $buffer .= $karakter;
            if ($karakter === '\\' && $i + 1 < $panjang) {
                $buffer .= $sql[++$i];
            } elseif ($karakter === '"') {
                if ($i + 1 < $panjang && $sql[$i + 1] === '"') {
                    $buffer .= $sql[++$i];
                } else {
                    $dalamKutipGanda = false;
                }
            }
            continue;
        }
        if ($dalamBacktick) {
            $buffer .= $karakter;
            if ($karakter === '`') {
                $dalamBacktick = false;
            }
            continue;
        }
        if ($karakter === "'") {
            $dalamKutip = true;
            $buffer .= $karakter;
        } elseif ($karakter === '"') {
            $dalamKutipGanda = true;
            $buffer .= $karakter;
        } elseif ($karakter === '`') {
            $dalamBacktick = true;
            $buffer .= $karakter;
        } elseif ($karakter === ';') {
            $isi = trim($buffer);
            if ($isi !== '') {
                $hasil[] = $isi;
            }
            $buffer = '';
        } else {
            $buffer .= $karakter;
        }
    }
    $isi = trim($buffer);
    if ($isi !== '') {
        $hasil[] = $isi;
    }

    return $hasil;
}

/** @return array<string, mixed> */
function superadmin_buat_backup(PDO $pdo, array $aktor, string $jenis = 'Penuh'): array
{
    if (!function_exists('gzencode')) {
        throw new RuntimeException('Ekstensi zlib tidak tersedia untuk membuat backup.');
    }

    $direktori = superadmin_direktori_backup();
    if (!is_dir($direktori) && !mkdir($direktori, 0700, true) && !is_dir($direktori)) {
        throw new RuntimeException('Direktori backup tidak dapat disiapkan.');
    }

    $sql = superadmin_dump_sql($pdo);
    $terkompresi = gzencode($sql, 6);
    if ($terkompresi === false) {
        throw new RuntimeException('Berkas backup gagal dikompresi.');
    }

    $nama = 'velora-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sql.gz';
    $path = $direktori . DIRECTORY_SEPARATOR . $nama;
    if (file_put_contents($path, $terkompresi, LOCK_EX) !== strlen($terkompresi)) {
        @unlink($path);
        throw new RuntimeException('Berkas backup gagal ditulis.');
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO `backup`
                (nama_file, ukuran, checksum_sha256, jenis, status, keterangan, dibuat_oleh, created_at)
             VALUES (?, ?, ?, ?, \'Berhasil\', ?, ?, NOW())'
        );
        $stmt->execute([
            $nama,
            strlen($terkompresi),
            hash('sha256', $terkompresi),
            $jenis,
            'Pencadangan dibuat oleh ' . (string) ($aktor['nama_lengkap'] ?? 'Superadmin') . '.',
            (int) ($aktor['id_user'] ?? 0) ?: null,
        ]);
    } catch (Throwable $e) {
        @unlink($path);
        throw $e;
    }

    $id = (int) $pdo->lastInsertId();
    profil_catat_aktivitas($pdo, $aktor, 'Backup database dibuat', [
        'id_backup' => $id,
        'nama_file' => $nama,
        'jenis' => $jenis,
    ]);

    return [
        'id_backup' => $id,
        'nama_file' => $nama,
        'ukuran' => strlen($terkompresi),
        'checksum' => hash('sha256', $terkompresi),
    ];
}

/** @return array<string, mixed> */
function superadmin_pulihkan_backup(PDO $pdo, int $idBackup, array $aktor): array
{
    $stmt = $pdo->prepare('SELECT * FROM `backup` WHERE id_backup = ? LIMIT 1');
    $stmt->execute([$idBackup]);
    $backup = $stmt->fetch();
    if (!$backup) {
        throw new RuntimeException('Data backup tidak ditemukan.');
    }
    if (preg_match('/\Avelora-\d{8}-\d{6}-[a-f0-9]{8}\.sql\.gz\z/', (string) $backup['nama_file']) !== 1) {
        throw new RuntimeException('Nama berkas backup tidak valid.');
    }

    $path = superadmin_direktori_backup() . DIRECTORY_SEPARATOR . $backup['nama_file'];
    if (!is_file($path) || is_link($path)) {
        throw new RuntimeException('Berkas backup tidak ditemukan di penyimpanan.');
    }
    $isi = file_get_contents($path);
    if ($isi === false || hash('sha256', $isi) !== (string) $backup['checksum_sha256']) {
        throw new RuntimeException('Checksum backup tidak cocok. Berkas mungkin rusak.');
    }
    $sql = gzdecode($isi);
    if ($sql === false) {
        throw new RuntimeException('Berkas backup tidak dapat dibaca.');
    }

    $pengaman = superadmin_buat_backup($pdo, $aktor, 'Pengaman');

    $pernyataan = superadmin_split_sql($sql);
    try {
        foreach ($pernyataan as $satu) {
            $pdo->exec($satu);
        }
    } catch (Throwable $e) {
        error_log('[VELORA BACKUP] Restore gagal: ' . $e->getMessage());
        throw new RuntimeException('Pemulihan gagal. Backup pengaman tersedia: ' . $pengaman['nama_file']);
    }

    $stmt = $pdo->prepare(
        'UPDATE `backup` SET dipulihkan_at = NOW(), dipulihkan_oleh = ? WHERE id_backup = ?'
    );
    $stmt->execute([(int) ($aktor['id_user'] ?? 0) ?: null, $idBackup]);
    profil_catat_aktivitas($pdo, $aktor, 'Backup database dipulihkan', [
        'id_backup' => $idBackup,
        'nama_file' => (string) $backup['nama_file'],
        'backup_pengaman' => $pengaman['nama_file'],
    ]);

    return [
        'id_backup' => $idBackup,
        'nama_file' => (string) $backup['nama_file'],
        'backup_pengaman' => $pengaman['nama_file'],
    ];
}
