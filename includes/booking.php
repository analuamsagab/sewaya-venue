<?php
declare(strict_types=1);

final class ValidasiPemesananException extends RuntimeException
{
    /** @param array<string, string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Periksa kembali detail pemesanan Anda.');
    }
}

function pemesanan_integer(mixed $nilai, int $minimum = 1): int|false
{
    if (!is_int($nilai) && !is_string($nilai)) {
        return false;
    }

    $hasil = filter_var($nilai, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);

    return $hasil === false ? false : (int) $hasil;
}

function pemesanan_datetime(string $tanggal, string $jam): ?DateTimeImmutable
{
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) !== 1
        || preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $jam) !== 1) {
        return null;
    }

    $hasil = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i',
        $tanggal . ' ' . $jam,
        new DateTimeZone('Asia/Jakarta')
    );
    $galat = DateTimeImmutable::getLastErrors();

    if (!$hasil
        || ($galat !== false && ($galat['warning_count'] > 0 || $galat['error_count'] > 0))
        || $hasil->format('Y-m-d H:i') !== $tanggal . ' ' . $jam) {
        return null;
    }

    return $hasil;
}

function pemesanan_format_countdown(int $detik): string
{
    $detik = max(0, $detik);
    $jam = intdiv($detik, 3600);
    $menit = intdiv($detik % 3600, 60);
    $sisaDetik = $detik % 60;

    return sprintf('%02d:%02d:%02d', $jam, $menit, $sisaDetik);
}

/** @return array{id_room: string, tanggal: string, mulai: string, selesai: string, jumlah_peserta: string, keperluan: string} */
function pemesanan_jadwal_default(PDO $pdo, int $idRoom): array
{
    $zona = new DateTimeZone('Asia/Jakarta');
    $hariIni = new DateTimeImmutable('today', $zona);
    $batasHari = max(1, superadmin_setting_int('batas_pemesanan_hari', 30));
    $tanggalAwal = $hariIni->modify('+1 day');
    $tanggalAkhir = $hariIni->modify('+' . $batasHari . ' days');
    $batasAtas = $tanggalAkhir->modify('+1 day');

    $stmt = $pdo->prepare(
        "SELECT mulai, selesai FROM booking
         WHERE id_room = ? AND status = 'Disetujui' AND mulai < ? AND selesai > ?
         ORDER BY mulai"
    );
    $stmt->execute([
        $idRoom,
        $batasAtas->format('Y-m-d H:i:s'),
        $tanggalAwal->format('Y-m-d H:i:s'),
    ]);
    $jadwalTerpakai = $stmt->fetchAll();

    // Pertahankan pilihan 09.00–12.00 jika kosong; jika tidak, cari blok 3 jam lain.
    $urutanJam = [9, 8, 10, 11, 12, 13, 14];
    for ($offset = 1; $offset <= 30; $offset++) {
        $tanggal = $hariIni->modify('+' . $offset . ' days');
        foreach ($urutanJam as $jamMulai) {
            $mulai = $tanggal->setTime($jamMulai, 0);
            $selesai = $mulai->modify('+3 hours');
            $bertabrakan = false;

            foreach ($jadwalTerpakai as $jadwal) {
                $mulaiTerpakai = new DateTimeImmutable((string) $jadwal['mulai'], $zona);
                $selesaiTerpakai = new DateTimeImmutable((string) $jadwal['selesai'], $zona);
                if ($mulai < $selesaiTerpakai && $selesai > $mulaiTerpakai) {
                    $bertabrakan = true;
                    break;
                }
            }

            if (!$bertabrakan) {
                return [
                    'id_room' => (string) $idRoom,
                    'tanggal' => $tanggal->format('Y-m-d'),
                    'mulai' => $mulai->format('H:i'),
                    'selesai' => $selesai->format('H:i'),
                    'jumlah_peserta' => '1',
                    'keperluan' => '',
                ];
            }
        }
    }

    return [
        'id_room' => (string) $idRoom,
        'tanggal' => $tanggalAwal->format('Y-m-d'),
        'mulai' => '09:00',
        'selesai' => '12:00',
        'jumlah_peserta' => '1',
        'keperluan' => '',
    ];
}

/** @return array{id_room: string, tanggal: string, mulai: string, selesai: string, jumlah_peserta: string, keperluan: string} */
function pemesanan_bersihkan_draf(array $input): array
{
    $idRoom = pemesanan_integer($input['id_room'] ?? null);
    $ambil = static function (string $kunci, int $maksimum) use ($input): string {
        $nilai = $input[$kunci] ?? '';
        if (!is_scalar($nilai)) {
            return '';
        }

        return mb_substr(trim((string) $nilai), 0, $maksimum);
    };

    return [
        'id_room' => $idRoom === false ? '' : (string) $idRoom,
        'tanggal' => $ambil('tanggal', 10),
        'mulai' => $ambil('mulai', 5),
        'selesai' => $ambil('selesai', 5),
        'jumlah_peserta' => $ambil('jumlah_peserta', 4),
        'keperluan' => $ambil('keperluan', 500),
    ];
}

/** @return array{0: DateTimeImmutable, 1: DateTimeImmutable, 2: int, 3: int, 4: string} */
function pemesanan_validasi_input(PDO $pdo, array $input, bool $validasiKeperluan = true): array
{
    $draf = pemesanan_bersihkan_draf($input);
    $errors = [];
    $idRoom = pemesanan_integer($draf['id_room']);

    if ($idRoom === false) {
        $errors['id_room'] = 'Ruangan tidak valid.';
    }

    $mulai = pemesanan_datetime($draf['tanggal'], $draf['mulai']);
    $selesai = pemesanan_datetime($draf['tanggal'], $draf['selesai']);
    if (!$mulai || !$selesai) {
        $errors['tanggal'] = 'Tanggal atau waktu pemesanan tidak valid.';
    } else {
        $sekarang = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $batasHari = max(1, superadmin_setting_int('batas_pemesanan_hari', 30));
        $batasDurasi = max(1, superadmin_setting_int('batas_durasi_jam', 8));
        $tanggalMin = $sekarang->modify('+1 day')->setTime(0, 0);
        $tanggalMaks = $sekarang->modify('+' . $batasHari . ' days')->setTime(0, 0);
        $tanggalBooking = $mulai->setTime(0, 0);

        if ($tanggalBooking < $tanggalMin || $tanggalBooking > $tanggalMaks) {
            $errors['tanggal'] = 'Pilih tanggal antara H-1 dan ' . $batasHari . ' hari ke depan.';
        }

        $jamMulai = (int) $mulai->format('H');
        $jamSelesai = (int) $selesai->format('H');
        $menitMulai = (int) $mulai->format('i');
        $menitSelesai = (int) $selesai->format('i');
        $durasiMenit = (int) (($selesai->getTimestamp() - $mulai->getTimestamp()) / 60);

        if ($menitMulai !== 0 || $menitSelesai !== 0
            || $jamMulai < 8 || $jamSelesai > 17
            || $durasiMenit < 60 || $durasiMenit > $batasDurasi * 60) {
            $errors['mulai'] = 'Pemesanan per jam harus berada pada 08.00–17.00 dengan durasi 1–' . $batasDurasi . ' jam.';
        }
        if ($selesai <= $mulai) {
            $errors['selesai'] = 'Waktu selesai harus setelah waktu mulai.';
        }
    }

    $jumlahPeserta = filter_var($draf['jumlah_peserta'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($jumlahPeserta === false) {
        $errors['jumlah_peserta'] = 'Jumlah peserta minimal 1 orang.';
    }

    $keperluan = trim($draf['keperluan']);
    if ($validasiKeperluan && (mb_strlen($keperluan) < 3 || mb_strlen($keperluan) > 500)) {
        $errors['keperluan'] = 'Keperluan harus diisi, maksimal 500 karakter.';
    }

    $ruangan = null;
    if ($idRoom !== false) {
        $stmt = $pdo->prepare(
            'SELECT id_room, nama, kapasitas, harga_per_jam, status, aktif
             FROM room WHERE id_room = ? LIMIT 1'
        );
        $stmt->execute([$idRoom]);
        $ruangan = $stmt->fetch();
        if (!$ruangan) {
            $errors['id_room'] = 'Ruangan tidak ditemukan.';
        } elseif (!(bool) $ruangan['aktif']) {
            $errors['id_room'] = 'Ruangan sedang tidak menerima pemesanan baru.';
        } elseif (strtolower((string) $ruangan['status']) !== 'tersedia') {
            $errors['id_room'] = 'Ruangan sedang tidak tersedia untuk dipesan.';
        } elseif ((int) $jumlahPeserta > (int) $ruangan['kapasitas']) {
            $errors['jumlah_peserta'] = 'Jumlah peserta melebihi kapasitas ruangan.';
        } elseif ((float) $ruangan['harga_per_jam'] <= 0) {
            $errors['id_room'] = 'Tarif ruangan belum tersedia. Hubungi pengelola.';
        }
    }

    if ($errors !== []) {
        throw new ValidasiPemesananException($errors);
    }

    return [$mulai, $selesai, (int) $jumlahPeserta, (int) $idRoom, $keperluan];
}

/** @return array{ruangan: array<string, mixed>, mulai: DateTimeImmutable, selesai: DateTimeImmutable, jumlah_peserta: int, keperluan: string, jam: int, tarif: float, total: int} */
function pemesanan_pratinjau(PDO $pdo, array $input, bool $validasiKeperluan = true): array
{
    [$mulai, $selesai, $jumlahPeserta, $idRoom, $keperluan] = pemesanan_validasi_input($pdo, $input, $validasiKeperluan);

    $stmt = $pdo->prepare(
        'SELECT id_room, nama, kategori, lantai, kapasitas, harga_per_jam
         FROM room WHERE id_room = ? LIMIT 1'
    );
    $stmt->execute([$idRoom]);
    $ruangan = $stmt->fetch();
    if (!$ruangan) {
        throw new ValidasiPemesananException(['id_room' => 'Ruangan tidak ditemukan.']);
    }

    $stmt = $pdo->prepare(
        "SELECT id_booking FROM booking
         WHERE id_room = ? AND status = 'Disetujui'
           AND mulai < ? AND selesai > ?
         LIMIT 1"
    );
    $stmt->execute([$idRoom, $selesai->format('Y-m-d H:i:s'), $mulai->format('Y-m-d H:i:s')]);
    if ($stmt->fetchColumn()) {
        throw new ValidasiPemesananException(['tanggal' => 'Jadwal ruangan bertabrakan dengan pemesanan yang sudah disetujui.']);
    }

    $jam = (int) (($selesai->getTimestamp() - $mulai->getTimestamp()) / 3600);
    $tarif = (float) $ruangan['harga_per_jam'];

    return [
        'ruangan' => $ruangan,
        'mulai' => $mulai,
        'selesai' => $selesai,
        'jumlah_peserta' => $jumlahPeserta,
        'keperluan' => $keperluan,
        'jam' => $jam,
        'tarif' => $tarif,
        'total' => (int) round($tarif * $jam),
    ];
}

/** @return array{id_booking: int, kode: string, total_biaya: int, jam: int} */
function pemesanan_buat(PDO $pdo, int $idUser, array $input): array
{
    $draf = pemesanan_bersihkan_draf($input);
    $pdo->beginTransaction();

    try {
        // Mengunci row ruangan menserialisasi pengajuan pada ruangan yang sama.
        $idRoom = pemesanan_integer($draf['id_room']);
        if ($idRoom === false) {
            throw new ValidasiPemesananException(['id_room' => 'Ruangan tidak valid.']);
        }
        $stmt = $pdo->prepare(
            'SELECT id_room, nama, kapasitas, harga_per_jam, status
             FROM room WHERE id_room = ? FOR UPDATE'
        );
        $stmt->execute([$idRoom]);
        $ruangan = $stmt->fetch();
        if (!$ruangan) {
            throw new ValidasiPemesananException(['id_room' => 'Ruangan tidak ditemukan.']);
        }
        [$mulai, $selesai, $jumlahPeserta, $idRoom, $keperluan] = pemesanan_validasi_input($pdo, $input);
        if (strtolower((string) $ruangan['status']) !== 'tersedia') {
            throw new ValidasiPemesananException(['id_room' => 'Ruangan sedang tidak tersedia untuk dipesan.']);
        }

        $stmt = $pdo->prepare(
            "SELECT id_booking FROM booking
             WHERE id_room = ? AND status = 'Disetujui'
               AND mulai < ? AND selesai > ?
             LIMIT 1"
        );
        $stmt->execute([
            $idRoom,
            $selesai->format('Y-m-d H:i:s'),
            $mulai->format('Y-m-d H:i:s'),
        ]);
        if ($stmt->fetchColumn()) {
            throw new ValidasiPemesananException(['tanggal' => 'Jadwal ruangan bertabrakan dengan pemesanan yang sudah disetujui.']);
        }

        if ($jumlahPeserta > (int) $ruangan['kapasitas']) {
            throw new ValidasiPemesananException(['jumlah_peserta' => 'Jumlah peserta melebihi kapasitas ruangan.']);
        }

        $jam = (int) (($selesai->getTimestamp() - $mulai->getTimestamp()) / 3600);
        $tarif = (float) $ruangan['harga_per_jam'];
        $total = (int) round($tarif * $jam);
        $kode = 'VL-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

        $stmt = $pdo->prepare(
            "INSERT INTO booking
                (kode, id_user, id_room, jenis_durasi, mulai, selesai, jumlah_peserta,
                 total_biaya, status, alasan_penolakan, keperluan, jumlah_jam,
                 harga_per_jam_snapshot, created_at, updated_at)
             VALUES (?, ?, ?, 'per_jam', ?, ?, ?, ?, 'Menunggu', NULL, ?, ?, ?, NOW(), NOW())"
        );
        $stmt->execute([
            $kode,
            $idUser,
            $idRoom,
            $mulai->format('Y-m-d H:i:s'),
            $selesai->format('Y-m-d H:i:s'),
            $jumlahPeserta,
            $total,
            $keperluan,
            $jam,
            number_format($tarif, 2, '.', ''),
        ]);
        $idBooking = (int) $pdo->lastInsertId();

        $stmt = $pdo->prepare(
            "INSERT INTO booking_status_log
                (id_booking, status_lama, status_baru, id_pelaku, pelaku, catatan, dibaca, created_at)
             VALUES (?, NULL, 'Menunggu', ?, 'Pengguna', 'Permintaan pemesanan dibuat.', 1, NOW())"
        );
        $stmt->execute([$idBooking, $idUser]);
        $pdo->commit();

        unset(
            $_SESSION['draf_pemesanan'],
            $_SESSION['tujuan_setelah_masuk'],
            $_SESSION['pemesanan_konfirmasi']
        );

        return [
            'id_booking' => $idBooking,
            'kode' => $kode,
            'total_biaya' => $total,
            'jam' => $jam,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function pemesanan_pastikan_tagihan(PDO $pdo, int $idBooking): ?array
{
    $kelolaTransaksi = !$pdo->inTransaction();
    if ($kelolaTransaksi) {
        $pdo->beginTransaction();
    }

    try {
        $stmt = $pdo->prepare('SELECT * FROM booking WHERE id_booking = ? FOR UPDATE');
        $stmt->execute([$idBooking]);
        $booking = $stmt->fetch();
        if (!$booking || $booking['status'] !== 'Disetujui' || !empty($booking['perlu_penawaran'])) {
            if ($kelolaTransaksi) {
                $pdo->commit();
            }
            return null;
        }

        // Booking legacy/demo tanpa total positif tidak boleh menghasilkan QR gratis.
        if ((float) $booking['total_biaya'] <= 0) {
            if ($kelolaTransaksi) {
                $pdo->commit();
            }
            return null;
        }

        $stmt = $pdo->prepare('SELECT * FROM booking_payment WHERE id_booking = ? FOR UPDATE');
        $stmt->execute([$idBooking]);
        $pembayaran = $stmt->fetch();

        if (!$pembayaran) {
            $disetujuiAt = (string) ($booking['disetujui_at'] ?: $booking['updated_at']);
            $waktuDisetujui = new DateTimeImmutable($disetujuiAt, new DateTimeZone('Asia/Jakarta'));
            $waktuMulai = new DateTimeImmutable((string) $booking['mulai'], new DateTimeZone('Asia/Jakarta'));
            $jamBatas = max(1, superadmin_setting_int('batas_bayar_jam', 24));
            $batasJam = $waktuDisetujui->modify('+' . $jamBatas . ' hours');
            $batasBayar = $batasJam < $waktuMulai ? $batasJam : $waktuMulai;

            if (empty($booking['disetujui_at'])) {
                $stmt = $pdo->prepare('UPDATE booking SET disetujui_at = ? WHERE id_booking = ? AND disetujui_at IS NULL');
                $stmt->execute([$disetujuiAt, $idBooking]);
            }

            $pengaturanQris = pembayaran_qris_pengaturan($pdo);
            $stmt = $pdo->prepare(
                "INSERT INTO booking_payment
                    (id_booking, nominal, status, nama_merchant, gambar_qris_snapshot, batas_bayar, created_at, updated_at)
                 VALUES (?, ?, 'Belum Dibayar', ?, ?, ?, NOW(), NOW())"
            );
            $stmt->execute([
                $idBooking,
                number_format((float) $booking['total_biaya'], 2, '.', ''),
                $pengaturanQris['nama_merchant'],
                $pengaturanQris['gambar'] !== '' ? $pengaturanQris['gambar'] : null,
                $batasBayar->format('Y-m-d H:i:s'),
            ]);
            $idPayment = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare(
                "INSERT INTO booking_payment_status_log
                    (id_payment, status_lama, status_baru, pelaku, catatan, dibaca, created_at)
                 VALUES (?, NULL, 'Belum Dibayar', 'Sistem', 'Tagihan dibuat setelah pemesanan disetujui.', 0, NOW())"
            );
            $stmt->execute([$idPayment]);

            $stmt = $pdo->prepare('SELECT * FROM booking_payment WHERE id_payment = ?');
            $stmt->execute([$idPayment]);
            $pembayaran = $stmt->fetch();
        }

        if ($kelolaTransaksi) {
            $pdo->commit();
        }

        return $pembayaran ?: null;
    } catch (Throwable $e) {
        if ($kelolaTransaksi && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function pemesanan_proses_kedaluwarsa(PDO $pdo, int $idBooking): bool
{
    $kelolaTransaksi = !$pdo->inTransaction();
    if ($kelolaTransaksi) {
        $pdo->beginTransaction();
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT id_booking, id_user, status AS status_booking
             FROM booking WHERE id_booking = ? FOR UPDATE'
        );
        $stmt->execute([$idBooking]);
        $baris = $stmt->fetch();
        if ($baris) {
            $stmt = $pdo->prepare(
                'SELECT id_payment, status AS status_pembayaran, batas_bayar
                 FROM booking_payment WHERE id_booking = ? FOR UPDATE'
            );
            $stmt->execute([$idBooking]);
            $pembayaran = $stmt->fetch();
            if ($pembayaran) {
                $baris = array_merge($baris, $pembayaran);
            }
        }
        $kedaluwarsa = $baris
            && $baris['status_booking'] === 'Disetujui'
            && ($baris['id_payment'] ?? null) !== null
            && ($baris['status_pembayaran'] ?? null) !== 'Lunas'
            && ($baris['batas_bayar'] ?? null) !== null
            && strtotime((string) $baris['batas_bayar']) <= time();

        if ($kedaluwarsa) {
            $alasan = 'Batas waktu pembayaran terlewati.';
            $stmt = $pdo->prepare(
                "UPDATE booking SET status = 'Dibatalkan', alasan_pembatalan = ?, updated_at = NOW()
                 WHERE id_booking = ? AND status = 'Disetujui'"
            );
            $stmt->execute([$alasan, $idBooking]);

            if ($stmt->rowCount() === 1) {
                $stmt = $pdo->prepare(
                    "INSERT INTO booking_status_log
                        (id_booking, status_lama, status_baru, pelaku, catatan, dibaca, created_at)
                     VALUES (?, 'Disetujui', 'Dibatalkan', 'Sistem', ?, 0, NOW())"
                );
                $stmt->execute([$idBooking, $alasan]);
            } else {
                $kedaluwarsa = false;
            }
        }

        if ($kelolaTransaksi) {
            $pdo->commit();
        }

        return (bool) $kedaluwarsa;
    } catch (Throwable $e) {
        if ($kelolaTransaksi && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function pemesanan_token_qr(): string
{
    return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}

function pemesanan_hash_token(string $token): string
{
    return hash('sha256', $token);
}

/** Status antarmuka; Berlangsung tidak disimpan pada kolom booking.status. */
function booking_status_tampilan(array $booking): string
{
    if ((string) ($booking['status'] ?? '') === 'Disetujui'
        && !empty($booking['checked_in_at'])
        && empty($booking['checked_out_at'])) {
        return 'Berlangsung';
    }

    return (string) ($booking['status'] ?? '');
}
