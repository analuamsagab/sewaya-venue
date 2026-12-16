<?php
declare(strict_types=1);

/** "15 Des 2026 · 10.42 WIB" */
function admin_evaluasi_waktu(?string $datetime): string
{
    if ($datetime === null || trim($datetime) === '') {
        return '—';
    }

    $ts = strtotime($datetime);
    if ($ts === false) {
        return '—';
    }

    return tanggal_singkat($datetime) . ' · ' . date('H.i', $ts) . ' WIB';
}

/** "INV-0261" dari kode pemesanan "VL-0261". */
function admin_evaluasi_nomor_tagihan(string $kode): string
{
    $nomor = preg_replace('/^VL-/i', '', trim($kode));

    return 'INV-' . ($nomor === '' ? $kode : $nomor);
}

function admin_evaluasi_nomor_denda(int $idDenda, string $kategori = ''): string
{
    $awalan = in_array($kategori, ['Kerusakan', 'Kehilangan'], true) ? 'GRG' : 'DND';

    return $awalan . '-' . str_pad((string) $idDenda, 4, '0', STR_PAD_LEFT);
}

function admin_evaluasi_jenis_sanksi(string $kategori): string
{
    return match ($kategori) {
        'Keterlambatan' => 'Denda keterlambatan',
        'Kerusakan' => 'Ganti rugi fasilitas',
        'Kehilangan' => 'Ganti rugi kehilangan',
        default => 'Denda pelanggaran',
    };
}

/** Kelas warna status pembayaran/denda. */
function admin_evaluasi_status_kelas(?string $status): string
{
    return match ($status) {
        'Lunas', 'Selesai' => 'is-complete',
        'Menunggu Pembayaran' => 'is-processing',
        default => 'is-waiting',
    };
}

function admin_evaluasi_aktivitas_gabungan(): string
{
    $sql = <<<'SQL'
SELECT * FROM (
    SELECT 'activity' AS sumber, a.created_at AS waktu, a.nama_aktor AS aktor,
           COALESCE(r.nama_role, 'Admin') AS peran,
           CASE COALESCE(r.nama_role, 'Admin')
               WHEN 'Superadmin' THEN 'Aktivitas Superadmin'
               ELSE 'Aktivitas Admin'
           END AS jenis,
           NULL AS kode, NULL AS status_lama, NULL AS status_baru,
           CASE a.aksi
               WHEN 'profile.updated' THEN 'Profil diperbarui'
               WHEN 'password.changed' THEN 'Kata sandi diperbarui'
               ELSE a.aksi
           END AS catatan
    FROM activity_log a
    LEFT JOIN users u ON u.id_user = a.id_user
    LEFT JOIN role r ON r.id_role = u.id_role

    UNION ALL

    SELECT 'booking', l.created_at,
           COALESCE(u.nama_lengkap, NULLIF(l.pelaku, ''), 'Sistem'),
           CASE
               WHEN l.pelaku IN ('Pengguna', 'User') THEN 'User'
               WHEN l.pelaku = 'Admin' THEN 'Admin'
               ELSE 'Sistem'
           END,
           'Status Pemesanan', b.kode, l.status_lama, l.status_baru, l.catatan
    FROM booking_status_log l
    JOIN booking b ON b.id_booking = l.id_booking
    LEFT JOIN users u ON u.id_user = l.id_pelaku

    UNION ALL

    SELECT 'payment', l.created_at,
           COALESCE(u.nama_lengkap, NULLIF(l.pelaku, ''), 'Sistem'),
           CASE
               WHEN l.pelaku IN ('Pengguna', 'User') THEN 'User'
               WHEN l.pelaku = 'Admin' THEN 'Admin'
               ELSE 'Sistem'
           END,
           'Pembayaran Pemesanan', b.kode, l.status_lama, l.status_baru, l.catatan
    FROM booking_payment_status_log l
    JOIN booking_payment p ON p.id_payment = l.id_payment
    JOIN booking b ON b.id_booking = p.id_booking
    LEFT JOIN users u ON u.id_user = l.id_pelaku

    UNION ALL

    SELECT 'laporan', l.created_at, COALESCE(u.nama_lengkap, l.peran_pelaku),
           l.peran_pelaku, 'Status Laporan', r.kode,
           l.status_lama, l.status_baru, l.catatan
    FROM laporan_status_log l
    JOIN laporan r ON r.id_laporan = l.id_laporan
    LEFT JOIN users u ON u.id_user = l.id_pelaku

    UNION ALL

    SELECT 'denda', l.created_at, COALESCE(u.nama_lengkap, l.peran_pelaku),
           l.peran_pelaku, 'Pembayaran Denda', r.kode,
           l.status_lama, l.status_baru, l.catatan
    FROM denda_status_log l
    JOIN denda d ON d.id_denda = l.id_denda
    JOIN laporan r ON r.id_laporan = d.id_laporan
    LEFT JOIN users u ON u.id_user = l.id_pelaku
) gabung
SQL;

    return $sql;
}

/** @return list<array{sumber: string, waktu: string, aktor: string, peran: string, jenis: string, kode: ?string, status_lama: ?string, status_baru: ?string, catatan: ?string}> */
function admin_evaluasi_aktivitas(PDO $pdo, string $cari = '', string $aktor = '', ?int $batas = 200, int $offset = 0): array
{
    $sql = admin_evaluasi_aktivitas_gabungan();
    $sql = 'SELECT * FROM (' . $sql . ') aktivitas
        WHERE (? = \'\' OR peran = ?)
          AND (? = \'\' OR CONCAT_WS(\' \', aktor, jenis, kode, catatan) LIKE ?)
        ORDER BY waktu DESC, sumber ASC';
    if ($batas !== null) {
        $sql .= ' LIMIT ' . max(0, $batas) . ' OFFSET ' . max(0, $offset);
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $aktor,
        $aktor,
        $cari,
        $cari === '' ? '' : '%' . $cari . '%',
    ]);

    return $stmt->fetchAll();
}

function admin_evaluasi_aktivitas_total(PDO $pdo, string $cari = '', string $aktor = ''): int
{
    $sql = admin_evaluasi_aktivitas_gabungan();
    $sql = 'SELECT COUNT(*) FROM (' . $sql . ') aktivitas
        WHERE (? = \'\' OR peran = ?)
          AND (? = \'\' OR CONCAT_WS(\' \', aktor, jenis, kode, catatan) LIKE ?)';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $aktor,
        $aktor,
        $cari,
        $cari === '' ? '' : '%' . $cari . '%',
    ]);

    return (int) $stmt->fetchColumn();
}
