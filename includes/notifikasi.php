<?php
declare(strict_types=1);

/** Tipe notifikasi yang tersedia untuk pengguna. */
function notifikasi_tipe_pengguna(): array
{
    return ['pemesanan', 'pembayaran', 'laporan'];
}

/**
 * Gabungan riwayat perubahan yang relevan untuk notifikasi pengguna.
 * Sumber: status pemesanan, status pembayaran, dan status laporan dari Admin.
 */
function notifikasi_sql_pengguna(): string
{
    return "(
        SELECT 'pemesanan' AS tipe, l.id_log AS id_log, l.dibaca AS dibaca,
               l.created_at AS created_at, l.status_lama AS status_lama,
               l.status_baru AS status_baru, l.catatan AS catatan,
               b.id_booking AS id_booking, b.kode AS kode_booking,
               b.mulai AS mulai, b.selesai AS selesai,
               r.nama AS nama_ruangan,
               NULL AS id_laporan,
               NULL AS kode_laporan,
               NULL AS kategori,
               NULL AS nominal,
               COALESCE(l.pelaku, 'Sistem') AS pelaku,
               NULL AS nama_pengguna
        FROM booking_status_log l
        JOIN booking b ON b.id_booking = l.id_booking
        JOIN room r ON r.id_room = b.id_room
        WHERE b.id_user = ?
          AND (COALESCE(l.pelaku, 'Sistem') <> 'Pengguna' OR l.dibaca = 0)

        UNION ALL

        SELECT 'pembayaran', l.id_log, l.dibaca, l.created_at, l.status_lama,
               l.status_baru, l.catatan, b.id_booking, b.kode,
               b.mulai, b.selesai, r.nama,
               NULL, NULL, NULL, p.nominal,
               COALESCE(l.pelaku, 'Sistem'), NULL
        FROM booking_payment_status_log l
        JOIN booking_payment p ON p.id_payment = l.id_payment
        JOIN booking b ON b.id_booking = p.id_booking
        JOIN room r ON r.id_room = b.id_room
        WHERE b.id_user = ?
          AND (COALESCE(l.pelaku, 'Sistem') <> 'Pengguna' OR l.dibaca = 0)

        UNION ALL

        SELECT 'laporan', l.id_log, l.dibaca, l.created_at, l.status_lama,
               l.status_baru, l.catatan, b.id_booking, b.kode,
               b.mulai, b.selesai, r.nama,
               lap.id_laporan, lap.kode, lap.kategori,
               NULL, l.peran_pelaku, u.nama_lengkap
        FROM laporan_status_log l
        JOIN laporan lap ON lap.id_laporan = l.id_laporan
        JOIN users u ON u.id_user = lap.id_pelapor
        LEFT JOIN booking b ON b.id_booking = lap.id_booking
        LEFT JOIN room r ON r.id_room = b.id_room
        WHERE (lap.id_pelapor = ? OR lap.id_pengguna_terlapor = ?)
          AND l.peran_pelaku = 'Admin'
    )";
}

/** Jumlah seluruh notifikasi pengguna, opsional difilter per tipe. */
function notifikasi_jumlah_pengguna(PDO $pdo, int $idUser, string $tipe = ''): int
{
    $sql = 'SELECT COUNT(*) FROM ' . notifikasi_sql_pengguna() . ' AS n';
    $parameter = [$idUser, $idUser, $idUser, $idUser];
    if (in_array($tipe, notifikasi_tipe_pengguna(), true)) {
        $sql .= ' WHERE n.tipe = ?';
        $parameter[] = $tipe;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parameter);

    return (int) $stmt->fetchColumn();
}

/** @return array{semua: int, pemesanan: int, pembayaran: int, laporan: int} */
function notifikasi_jumlah_per_tipe(PDO $pdo, int $idUser): array
{
    $hasil = ['semua' => 0, 'pemesanan' => 0, 'pembayaran' => 0, 'laporan' => 0];
    $stmt = $pdo->prepare(
        'SELECT n.tipe, COUNT(*) AS jumlah FROM ' . notifikasi_sql_pengguna() . ' AS n GROUP BY n.tipe'
    );
    $stmt->execute([$idUser, $idUser, $idUser, $idUser]);

    foreach ($stmt->fetchAll() as $baris) {
        $tipe = (string) ($baris['tipe'] ?? '');
        $jumlah = (int) ($baris['jumlah'] ?? 0);
        if (array_key_exists($tipe, $hasil) && $tipe !== 'semua') {
            $hasil[$tipe] = $jumlah;
            $hasil['semua'] += $jumlah;
        }
    }

    return $hasil;
}

/** Jumlah notifikasi pengguna yang belum dibaca (dipakai badge sidebar dan topbar). */
function notifikasi_jumlah_belum_dibaca(PDO $pdo, int $idUser): int
{
    $stmt = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*)
             FROM booking_status_log l
             JOIN booking b ON b.id_booking = l.id_booking
             WHERE b.id_user = ? AND l.dibaca = 0)
          + (SELECT COUNT(*)
             FROM booking_payment_status_log l
             JOIN booking_payment p ON p.id_payment = l.id_payment
             JOIN booking b ON b.id_booking = p.id_booking
             WHERE b.id_user = ? AND l.dibaca = 0)
          + (SELECT COUNT(*)
             FROM laporan_status_log l
             JOIN laporan lap ON lap.id_laporan = l.id_laporan
             WHERE (lap.id_pelapor = ? OR lap.id_pengguna_terlapor = ?)
               AND l.peran_pelaku = 'Admin' AND l.dibaca = 0)"
    );
    $stmt->execute([$idUser, $idUser, $idUser, $idUser]);

    return (int) $stmt->fetchColumn();
}

/** Daftar notifikasi pengguna, terbaru lebih dulu. */
function notifikasi_daftar_pengguna(
    PDO $pdo,
    int $idUser,
    string $tipe = '',
    ?int $batas = 10,
    int $offset = 0
): array {
    $sql = 'SELECT n.* FROM ' . notifikasi_sql_pengguna() . ' AS n';
    $parameter = [$idUser, $idUser, $idUser, $idUser];

    if (in_array($tipe, notifikasi_tipe_pengguna(), true)) {
        $sql .= ' WHERE n.tipe = ?';
        $parameter[] = $tipe;
    }

    $sql .= ' ORDER BY n.created_at DESC, n.id_log DESC, n.tipe ASC';
    if ($batas !== null) {
        $sql .= ' LIMIT ' . max(1, $batas) . ' OFFSET ' . max(0, $offset);
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parameter);

    return $stmt->fetchAll();
}

/** Tandai satu notifikasi pengguna sebagai sudah dibaca. */
function notifikasi_tandai_dibaca(PDO $pdo, int $idUser, string $tipe, int $idLog): int
{
    if ($idLog < 1) {
        return 0;
    }

    switch ($tipe) {
        case 'pemesanan':
            $sql = 'UPDATE booking_status_log l
                    JOIN booking b ON b.id_booking = l.id_booking
                    SET l.dibaca = 1
                    WHERE l.id_log = ? AND b.id_user = ? AND l.dibaca = 0';
            $parameter = [$idLog, $idUser];
            break;
        case 'pembayaran':
            $sql = 'UPDATE booking_payment_status_log l
                    JOIN booking_payment p ON p.id_payment = l.id_payment
                    JOIN booking b ON b.id_booking = p.id_booking
                    SET l.dibaca = 1
                    WHERE l.id_log = ? AND b.id_user = ? AND l.dibaca = 0';
            $parameter = [$idLog, $idUser];
            break;
        case 'laporan':
            $sql = "UPDATE laporan_status_log l
                    JOIN laporan lap ON lap.id_laporan = l.id_laporan
                    SET l.dibaca = 1
                    WHERE l.id_log = ?
                      AND (lap.id_pelapor = ? OR lap.id_pengguna_terlapor = ?)
                      AND l.peran_pelaku = 'Admin' AND l.dibaca = 0";
            $parameter = [$idLog, $idUser, $idUser];
            break;
        default:
            return 0;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parameter);

    return $stmt->rowCount();
}

/** Tandai seluruh notifikasi pengguna sebagai sudah dibaca. */
function notifikasi_tandai_semua_dibaca(PDO $pdo, int $idUser): int
{
    $pdo->beginTransaction();
    try {
        $jumlah = 0;

        $stmt = $pdo->prepare(
            'UPDATE booking_status_log l
             JOIN booking b ON b.id_booking = l.id_booking
             SET l.dibaca = 1
             WHERE b.id_user = ? AND l.dibaca = 0'
        );
        $stmt->execute([$idUser]);
        $jumlah += $stmt->rowCount();

        $stmt = $pdo->prepare(
            'UPDATE booking_payment_status_log l
             JOIN booking_payment p ON p.id_payment = l.id_payment
             JOIN booking b ON b.id_booking = p.id_booking
             SET l.dibaca = 1
             WHERE b.id_user = ? AND l.dibaca = 0'
        );
        $stmt->execute([$idUser]);
        $jumlah += $stmt->rowCount();

        $stmt = $pdo->prepare(
            "UPDATE laporan_status_log l
             JOIN laporan lap ON lap.id_laporan = l.id_laporan
             SET l.dibaca = 1
             WHERE (lap.id_pelapor = ? OR lap.id_pengguna_terlapor = ?)
               AND l.peran_pelaku = 'Admin' AND l.dibaca = 0"
        );
        $stmt->execute([$idUser, $idUser]);
        $jumlah += $stmt->rowCount();

        $pdo->commit();
        return $jumlah;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Ringkasan tugas operasional yang perlu ditangani Admin/Superadmin. */
function notifikasi_panel_ringkasan(PDO $pdo): array
{
    $pemesanan = (int) $pdo->query("SELECT COUNT(*) FROM booking WHERE status = 'Menunggu'")->fetchColumn();
    $laporan = (int) $pdo->query("SELECT COUNT(*) FROM laporan WHERE status = 'Menunggu'")->fetchColumn();

    return [
        'pemesanan' => $pemesanan,
        'laporan' => $laporan,
        'total' => $pemesanan + $laporan,
    ];
}

/** Daftar notifikasi operasional panel (pemesanan dan laporan yang menunggu tindakan). */
function notifikasi_daftar_panel(
    PDO $pdo,
    string $tipe = '',
    ?int $batas = 10,
    int $offset = 0
): array {
    $sql = "SELECT n.* FROM (
        SELECT 'pemesanan' AS tipe, b.id_booking AS id_booking,
               b.kode AS kode_booking, b.mulai AS mulai, b.selesai AS selesai,
               r.nama AS nama_ruangan, u.nama_lengkap AS nama_pengguna,
               b.created_at AS created_at,
               NULL AS id_laporan,
               NULL AS kode_laporan,
               NULL AS kategori,
               NULL AS deskripsi
        FROM booking b
        JOIN users u ON u.id_user = b.id_user
        JOIN room r ON r.id_room = b.id_room
        WHERE b.status = 'Menunggu'

        UNION ALL

        SELECT 'laporan', b.id_booking, b.kode, b.mulai, b.selesai,
               r.nama, u.nama_lengkap, lap.created_at, lap.id_laporan,
               lap.kode, lap.kategori,
               lap.deskripsi
        FROM laporan lap
        JOIN users u ON u.id_user = lap.id_pelapor
        LEFT JOIN booking b ON b.id_booking = lap.id_booking
        LEFT JOIN room r ON r.id_room = b.id_room
        WHERE lap.status = 'Menunggu'
    ) AS n";
    $parameter = [];

    if (in_array($tipe, ['pemesanan', 'laporan'], true)) {
        $sql .= ' WHERE n.tipe = ?';
        $parameter[] = $tipe;
    }

    $sql .= ' ORDER BY n.created_at DESC, COALESCE(n.id_laporan, 0) DESC, COALESCE(n.id_booking, 0) DESC';
    if ($batas !== null) {
        $sql .= ' LIMIT ' . max(1, $batas) . ' OFFSET ' . max(0, $offset);
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parameter);

    return $stmt->fetchAll();
}

/** Ubah satu baris notifikasi pengguna menjadi data siap tampil. */
function notifikasi_presentasi(array $baris): array
{
    $tipe = (string) ($baris['tipe'] ?? '');
    $statusBaru = (string) ($baris['status_baru'] ?? '');
    $statusLama = $baris['status_lama'] ?? null;
    $kodeBooking = trim((string) ($baris['kode_booking'] ?? ''));
    $ruangan = trim((string) ($baris['nama_ruangan'] ?? ''));
    $mulai = trim((string) ($baris['mulai'] ?? ''));
    $selesai = trim((string) ($baris['selesai'] ?? ''));
    $jadwal = $mulai !== '' && $selesai !== '' ? rentang_jadwal($mulai, $selesai) : '';
    $catatan = trim((string) ($baris['catatan'] ?? ''));
    $tautan = '#';

    if ($tipe === 'pembayaran') {
        $judul = match ($statusBaru) {
            'Lunas' => 'Pembayaran berhasil',
            'Belum Dibayar' => 'Tagihan pemesanan tersedia',
            'Menunggu Pembayaran' => 'Menunggu pembayaran',
            default => 'Status pembayaran diperbarui',
        };
        $nada = match ($statusBaru) {
            'Lunas' => 'success',
            'Belum Dibayar' => 'warning',
            default => 'info',
        };
        $nominal = isset($baris['nominal']) && is_numeric($baris['nominal'])
            ? rupiah((string) $baris['nominal'])
            : '';
        $konteks = 'Pemesanan #' . $kodeBooking;
        if ($ruangan !== '') {
            $konteks .= ' di Ruang ' . $ruangan;
        }
        if ($jadwal !== '') {
            $konteks .= ' (' . $jadwal . ')';
        }
        if ($statusBaru === 'Lunas') {
            $pesan = 'Pembayaran ' . $konteks . ($nominal !== '' ? ' sebesar ' . $nominal : '') . ' telah Lunas.';
        } elseif ($statusBaru === 'Belum Dibayar') {
            $pesan = 'Tagihan ' . $konteks . ($nominal !== '' ? ' sebesar ' . $nominal : '') . ' sudah tersedia dan menunggu pembayaran.';
        } else {
            $pesan = 'Status pembayaran ' . $konteks . ' menjadi ' . $statusBaru . '.';
        }
        $ikon = 'receipt';
        $tautan = url('detail-pemesanan', ['id' => (int) ($baris['id_booking'] ?? 0)]);
    } elseif ($tipe === 'laporan') {
        $kodeLaporan = trim((string) ($baris['kode_laporan'] ?? ''));
        $kategori = trim((string) ($baris['kategori'] ?? ''));
        if ($statusLama === null && $statusBaru === 'Menunggu') {
            $judul = 'Laporan baru terkait pemesanan Anda';
        } else {
            $judul = match ($statusBaru) {
                'Diproses' => 'Laporan sedang ditindaklanjuti',
                'Selesai' => 'Laporan selesai ditindaklanjuti',
                'Menunggu' => 'Laporan menunggu pemeriksaan',
                default => 'Pembaruan status laporan',
            };
        }
        $nada = match ($statusBaru) {
            'Selesai' => 'success',
            'Diproses' => 'info',
            default => 'warning',
        };
        $pesan = 'Laporan #' . $kodeLaporan . ($kategori !== '' ? ' (' . $kategori . ')' : '');
        if ($kodeBooking !== '') {
            $pesan .= ' terkait pemesanan #' . $kodeBooking;
            if ($ruangan !== '') {
                $pesan .= ' di Ruang ' . $ruangan;
            }
        }
        $pesan .= ' berstatus ' . $statusBaru . '.';
        $ikon = 'clipboard-list';
        $tautan = url('laporan-detail', ['id' => (int) ($baris['id_laporan'] ?? 0)]);
    } else {
        $judul = match ($statusBaru) {
            'Disetujui' => 'Pemesanan disetujui',
            'Ditolak' => 'Pemesanan ditolak',
            'Dibatalkan' => 'Pemesanan dibatalkan',
            'Selesai' => 'Pemesanan selesai',
            'Menunggu' => 'Pemesanan menunggu persetujuan',
            default => 'Status pemesanan diperbarui',
        };
        $nada = match ($statusBaru) {
            'Disetujui', 'Selesai' => 'success',
            'Ditolak' => 'danger',
            'Dibatalkan' => 'muted',
            default => 'warning',
        };
        $konteks = 'Pemesanan #' . $kodeBooking;
        if ($ruangan !== '') {
            $konteks .= ' di Ruang ' . $ruangan;
        }
        if ($jadwal !== '') {
            $konteks .= ' (' . $jadwal . ')';
        }
        $pesan = $konteks . ' berstatus ' . $statusBaru . '.';
        $ikon = 'calendar-days';
        $tautan = url('detail-pemesanan', ['id' => (int) ($baris['id_booking'] ?? 0)]);
    }

    $createdAt = (string) ($baris['created_at'] ?? '');
    $tepat = $createdAt !== ''
        ? tanggal_singkat($createdAt) . ', ' . date('H.i', strtotime($createdAt)) . ' WIB'
        : '';

    return [
        'tipe' => $tipe,
        'id_log' => (int) ($baris['id_log'] ?? 0),
        'dibaca' => (int) ($baris['dibaca'] ?? 0) === 1,
        'judul' => $judul,
        'pesan' => $pesan,
        'catatan' => $catatan,
        'tautan' => $tautan,
        'ikon' => $ikon,
        'nada' => $nada,
        'waktu' => $createdAt,
        'waktu_relatif' => $createdAt !== '' ? waktu_relatif($createdAt) : '',
        'waktu_tepat' => $tepat,
    ];
}

/** Ubah satu baris notifikasi operasional panel menjadi data siap tampil. */
function notifikasi_presentasi_panel(array $baris): array
{
    $tipe = (string) ($baris['tipe'] ?? '');
    $createdAt = (string) ($baris['created_at'] ?? '');
    $nama = trim((string) ($baris['nama_pengguna'] ?? ''));
    $ruangan = trim((string) ($baris['nama_ruangan'] ?? ''));
    $kode = trim((string) ($baris['kode_booking'] ?? ''));
    $mulai = trim((string) ($baris['mulai'] ?? ''));
    $selesai = trim((string) ($baris['selesai'] ?? ''));
    $jadwal = $mulai !== '' && $selesai !== '' ? rentang_jadwal($mulai, $selesai) : '';

    if ($tipe === 'laporan') {
        $kategori = trim((string) ($baris['kategori'] ?? ''));
        $kodeLaporan = trim((string) ($baris['kode_laporan'] ?? ''));
        $judul = 'Laporan baru menunggu tindak lanjut';
        $pesan = ($nama !== '' ? $nama . ' mengirim laporan ' : 'Laporan ')
            . '#' . $kodeLaporan . ($kategori !== '' ? ' (' . $kategori . ')' : '')
            . ($kode !== '' ? ' terkait pemesanan #' . $kode : '')
            . '.';
        $catatan = trim((string) ($baris['deskripsi'] ?? ''));
        $tautan = url('laporan-detail', ['id' => (int) ($baris['id_laporan'] ?? 0)]);
        $ikon = 'clipboard-list';
        $nada = 'warning';
    } else {
        $judul = 'Permintaan pemesanan baru';
        $pesan = ($nama !== '' ? $nama : 'Pengguna')
            . ' memesan' . ($ruangan !== '' ? ' Ruang ' . $ruangan : ' ruangan')
            . ($jadwal !== '' ? ' pada ' . $jadwal : '')
            . ' dan menunggu persetujuan.';
        $catatan = '';
        $tautan = url('admin-pemesanan-detail', ['id' => (int) ($baris['id_booking'] ?? 0)]);
        $ikon = 'calendar-days';
        $nada = 'info';
    }

    return [
        'tipe' => $tipe,
        'id_log' => 0,
        'dibaca' => true,
        'judul' => $judul,
        'pesan' => $pesan,
        'catatan' => $catatan,
        'tautan' => $tautan,
        'ikon' => $ikon,
        'nada' => $nada,
        'waktu' => $createdAt,
        'waktu_relatif' => $createdAt !== '' ? waktu_relatif($createdAt) : '',
        'waktu_tepat' => $createdAt !== ''
            ? tanggal_singkat($createdAt) . ', ' . date('H.i', strtotime($createdAt)) . ' WIB'
            : '',
    ];
}
