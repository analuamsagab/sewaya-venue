<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/includes/bootstrap.php';
header('Cache-Control: no-store, private');

$aksi = (string) ($_GET['action'] ?? '');
$metode = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$user = auth_user();
$simulasiDenda = $aksi === 'simulasi-bayar-denda';

if ($metode !== 'POST') {
    json_error('Metode tidak diizinkan.', [], 405);
}
csrf_require();

try {
    $pdo = db();
} catch (Throwable $e) {
    error_log('[VELORA REPORT] Gagal terhubung ke database: ' . $e->getMessage());
    json_error('Layanan belum dapat diakses. Coba lagi sebentar.', [], 503);
}

if (!$simulasiDenda) {
    if ($user === null || !auth_session_perbarui()) {
        json_error('Silakan masuk untuk mengakses pelaporan.', [], 401);
    }
    try {
        if (!auth_session_sinkronkan($pdo)) {
            json_error('Sesi akun tidak aktif. Silakan masuk kembali.', [], 401);
        }
        $user = auth_user();
    } catch (Throwable $e) {
        error_log('[VELORA REPORT] Gagal memverifikasi sesi: ' . $e->getMessage());
        json_error('Akun belum dapat diverifikasi. Coba lagi sebentar.', [], 503);
    }
}

$idUser = (int) ($user['id_user'] ?? 0);
$role = (string) ($user['role'] ?? '');

switch ($aksi) {
    case 'buat':
        $admin = in_array($role, ['Admin', 'Superadmin'], true);
        $peranSimpan = $admin ? 'Admin' : 'User';
        if (!in_array($role, ['User', 'Admin', 'Superadmin'], true)) {
            json_error('Aksi ini tidak tersedia untuk akun Anda.', [], 403);
        }

        $percobaan = array_values(array_filter(
            (array) ($_SESSION['laporan_dibuat'] ?? []),
            static fn ($waktu): bool => (int) $waktu > time() - 600
        ));
        if (count($percobaan) >= 8) {
            json_error('Terlalu banyak laporan baru. Coba lagi beberapa menit.', [], 429);
        }

        $kategori = is_string($_POST['kategori'] ?? null) ? trim($_POST['kategori']) : '';
        $kategoriDiizinkan = $admin ? laporan_kategori_admin() : laporan_kategori_user();
        $tanggal = is_string($_POST['tanggal_kejadian'] ?? null) ? trim($_POST['tanggal_kejadian']) : '';
        $deskripsi = is_string($_POST['deskripsi'] ?? null) ? trim($_POST['deskripsi']) : '';
        $idBookingRaw = $_POST['id_booking'] ?? '';
        $idBookingMalformed = !is_string($idBookingRaw) && !is_int($idBookingRaw);
        $idBookingInput = $idBookingMalformed ? '' : trim((string) $idBookingRaw);
        $idBooking = $idBookingMalformed
            ? false
            : ($idBookingInput === '' ? null : pemesanan_integer($idBookingInput));
        $errors = [];

        if (!in_array($kategori, $kategoriDiizinkan, true)) {
            $errors['kategori'] = 'Pilih kategori laporan yang tersedia.';
        }
        if ($deskripsi === '') {
            $errors['deskripsi'] = 'Deskripsi kejadian wajib diisi.';
        } elseif (mb_strlen($deskripsi) > 5000) {
            $errors['deskripsi'] = 'Deskripsi maksimal 5.000 karakter.';
        }
        $tanggalValid = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal);
        $tanggalError = DateTimeImmutable::getLastErrors();
        if (!$tanggalValid
            || $tanggalValid->format('Y-m-d') !== $tanggal
            || (is_array($tanggalError) && ($tanggalError['warning_count'] > 0 || $tanggalError['error_count'] > 0))) {
            $errors['tanggal_kejadian'] = 'Masukkan tanggal kejadian yang valid.';
        } elseif ($tanggalValid > new DateTimeImmutable('today')) {
            $errors['tanggal_kejadian'] = 'Tanggal kejadian tidak boleh di masa depan.';
        }
        if ($idBooking === false) {
            $errors['id_booking'] = 'Pilih pemesanan yang valid.';
        }

        if ($kategori !== '' && laporan_kategori_wajib_booking($kategori, $admin) && $idBooking === null) {
            $errors['id_booking'] = 'Kategori ini wajib dikaitkan dengan satu pemesanan.';
        }

        $booking = null;
        if ($idBooking !== null && $idBooking !== false) {
            $sql = 'SELECT b.id_booking, b.id_user, b.kode, r.nama AS nama_ruangan
                    FROM booking b JOIN room r ON r.id_room = b.id_room
                    WHERE b.id_booking = ?';
            $parameter = [$idBooking];
            if (!$admin) {
                $sql .= ' AND b.id_user = ?';
                $parameter[] = $idUser;
            }
            $stmt = $pdo->prepare($sql . ' LIMIT 1');
            $stmt->execute($parameter);
            $booking = $stmt->fetch();
            if (!$booking) {
                $errors['id_booking'] = 'Pemesanan tidak ditemukan atau bukan milik Anda.';
            }
        }

        $fileInput = $_FILES['bukti'] ?? null;
        $fileAda = false;
        $buktiPath = null;
        if ($fileInput !== null) {
            if (!is_array($fileInput)
                || !is_int($fileInput['error'] ?? null)
                || !is_int($fileInput['size'] ?? null)
                || !is_string($fileInput['tmp_name'] ?? null)) {
                $errors['bukti'] = 'Berkas tidak valid.';
            } else {
                $fileAda = $fileInput['error'] !== UPLOAD_ERR_NO_FILE;
            }
        }
        if ($fileAda) {
            $hasilUpload = laporan_simpan_bukti($fileInput);
            if (empty($hasilUpload['ok'])) {
                $errors['bukti'] = (string) ($hasilUpload['message'] ?? 'Bukti dokumentasi tidak valid.');
            } else {
                $buktiPath = (string) $hasilUpload['path'];
            }
        }
        if ($kategori === 'Kerusakan' && !$fileAda && !isset($errors['bukti'])) {
            $errors['bukti'] = 'Bukti foto wajib disertakan untuk laporan Kerusakan.';
        }

        if ($errors !== []) {
            if ($buktiPath !== null) {
                laporan_hapus_bukti($buktiPath);
            }
            json_error('Periksa kembali formulir laporan.', $errors);
        }

        try {
            $pdo->beginTransaction();
            $kode = laporan_buat_kode($pdo);
            $targetUser = $admin && $booking ? (int) $booking['id_user'] : null;
            $stmt = $pdo->prepare(
                "INSERT INTO laporan
                    (kode, id_pelapor, peran_pelapor, id_pengguna_terlapor, id_booking,
                     kategori, deskripsi, tanggal_kejadian, bukti_path, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Menunggu', NOW(), NOW())"
            );
            $stmt->execute([
                $kode,
                $idUser,
                $peranSimpan,
                $targetUser,
                $booking ? (int) $booking['id_booking'] : null,
                $kategori,
                $deskripsi,
                $tanggal,
                $buktiPath,
            ]);
            $idLaporan = (int) $pdo->lastInsertId();
            $stmt = $pdo->prepare(
                "INSERT INTO laporan_status_log
                    (id_laporan, status_lama, status_baru, id_pelaku, peran_pelaku, catatan, dibaca, created_at)
                 VALUES (?, NULL, 'Menunggu', ?, ?, 'Laporan dibuat dan menunggu pemeriksaan.', ?, NOW())"
            );
            $stmt->execute([$idLaporan, $idUser, $peranSimpan, $admin ? 0 : 1]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($buktiPath !== null) {
                laporan_hapus_bukti($buktiPath);
            }
            error_log('[VELORA REPORT] Gagal membuat laporan: ' . $e->getMessage());
            json_error('Laporan belum dapat dikirim. Coba lagi.', [], 500);
        }

        $_SESSION['laporan_dibuat'] = [...$percobaan, time()];
        json_ok(['redirect' => url('laporan-detail', ['id' => $idLaporan])], 'Laporan berhasil dikirim.');

    case 'tandai-dibaca':
        if ($role !== 'User') {
            json_error('Aksi ini hanya tersedia untuk akun pengguna.', [], 403);
        }
        $input = json_input();
        $idLaporan = pemesanan_integer($input['id_laporan'] ?? null);
        if ($idLaporan === false) {
            json_error('Laporan tidak valid.', [], 422);
        }
        $stmt = $pdo->prepare(
            "UPDATE laporan_status_log log
             JOIN laporan l ON l.id_laporan = log.id_laporan
             SET log.dibaca = 1
             WHERE log.id_laporan = ? AND log.peran_pelaku = 'Admin' AND log.dibaca = 0
               AND (l.id_pelapor = ? OR l.id_pengguna_terlapor = ?)"
        );
        $stmt->execute([$idLaporan, $idUser, $idUser]);
        json_ok(null, 'Pembaruan laporan ditandai sudah dibaca.');

    case 'tindak-lanjut':
        if (!in_array($role, ['Admin', 'Superadmin'], true)) {
            json_error('Hanya Admin yang dapat menindaklanjuti laporan.', [], 403);
        }
        $input = json_input();
        $idLaporan = pemesanan_integer($input['id_laporan'] ?? null);
        $statusBaru = is_string($input['status'] ?? null) ? trim($input['status']) : '';
        $catatan = is_string($input['catatan'] ?? null) ? trim($input['catatan']) : '';
        if ($idLaporan === false) {
            json_error('Laporan tidak valid.', [], 422);
        }
        if (!in_array($statusBaru, ['Menunggu', 'Diproses', 'Selesai'], true)) {
            json_error('Pilih status tindak lanjut yang valid.', ['status' => 'Status laporan tidak dikenal.']);
        }
        if (mb_strlen($catatan) > 5000) {
            json_error('Catatan maksimal 5.000 karakter.', ['catatan' => 'Catatan terlalu panjang.']);
        }
        if ($statusBaru === 'Selesai' && $catatan === '') {
            json_error('Hasil tindak lanjut wajib diisi sebelum laporan diselesaikan.', ['catatan' => 'Isi hasil tindak lanjut.']);
        }

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT status FROM laporan WHERE id_laporan = ? FOR UPDATE');
            $stmt->execute([$idLaporan]);
            $statusLama = $stmt->fetchColumn();
            if ($statusLama === false) {
                $pdo->rollBack();
                json_error('Laporan tidak ditemukan.', [], 404);
            }
            $urutan = ['Menunggu' => 0, 'Diproses' => 1, 'Selesai' => 2];
            if ($urutan[$statusBaru] < $urutan[(string) $statusLama]) {
                $pdo->rollBack();
                json_error('Status laporan hanya dapat bergerak maju.', [], 409);
            }
            if ($statusLama === 'Menunggu' && $statusBaru === 'Selesai') {
                $pdo->rollBack();
                json_error('Pindahkan laporan ke status Diproses sebelum menyelesaikannya.', [], 409);
            }
            if ($statusLama === 'Selesai') {
                $pdo->rollBack();
                json_error('Laporan yang sudah selesai tidak dapat diubah kembali.', [], 409);
            }
            if ($statusLama === $statusBaru && $catatan === '') {
                $pdo->rollBack();
                json_error('Tambahkan catatan tindak lanjut atau pilih status berikutnya.', [], 422);
            }

            $hasil = $statusBaru === 'Selesai' ? $catatan : null;
            $stmt = $pdo->prepare(
                'UPDATE laporan SET status = ?, hasil_tindak_lanjut = COALESCE(?, hasil_tindak_lanjut), updated_at = NOW()
                 WHERE id_laporan = ?'
            );
            $stmt->execute([$statusBaru, $hasil, $idLaporan]);
            $catatanLog = $catatan !== '' ? $catatan : 'Status laporan diperbarui menjadi ' . $statusBaru . '.';
            $stmt = $pdo->prepare(
                'INSERT INTO laporan_status_log
                    (id_laporan, status_lama, status_baru, id_pelaku, peran_pelaku, catatan, dibaca, created_at)
                 VALUES (?, ?, ?, ?, \'Admin\', ?, 0, NOW())'
            );
            $stmt->execute([$idLaporan, (string) $statusLama, $statusBaru, $idUser, $catatanLog]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[VELORA REPORT] Gagal menyimpan tindak lanjut: ' . $e->getMessage());
            json_error('Tindak lanjut belum dapat disimpan. Coba lagi.', [], 500);
        }
        json_ok(['redirect' => url('laporan-detail', ['id' => $idLaporan])], 'Tindak lanjut laporan berhasil disimpan.');

    case 'tetapkan-denda':
        if (!in_array($role, ['Admin', 'Superadmin'], true)) {
            json_error('Hanya Admin yang dapat menetapkan denda.', [], 403);
        }
        $input = json_input();
        $idLaporan = pemesanan_integer($input['id_laporan'] ?? null);
        $nominalInput = is_string($input['nominal'] ?? null) ? trim($input['nominal']) : '';
        $alasan = is_string($input['alasan'] ?? null) ? trim($input['alasan']) : '';
        $terbukti = is_string($input['terbukti'] ?? null) && $input['terbukti'] === '1';
        $errors = [];
        if ($idLaporan === false) {
            json_error('Laporan tidak valid.', [], 422);
        }
        if (!$terbukti) {
            $errors['terbukti'] = 'Konfirmasi bahwa pelanggaran telah terbukti.';
        }
        if ($alasan === '') {
            $errors['alasan'] = 'Alasan denda wajib ditulis.';
        } elseif (mb_strlen($alasan) > 2000) {
            $errors['alasan'] = 'Alasan maksimal 2.000 karakter.';
        }
        if ($errors !== []) {
            json_error('Periksa kembali rincian denda.', $errors);
        }

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'SELECT l.id_laporan, l.id_pengguna_terlapor, l.peran_pelapor, l.kategori, l.status,
                        b.selesai, b.jam_keluar_aktual, b.harga_per_jam_snapshot
                 FROM laporan l LEFT JOIN booking b ON b.id_booking = l.id_booking
                 WHERE l.id_laporan = ? FOR UPDATE'
            );
            $stmt->execute([$idLaporan]);
            $laporan = $stmt->fetch();
            if (!$laporan) {
                $pdo->rollBack();
                json_error('Laporan tidak ditemukan.', [], 404);
            }
            if ($laporan['peran_pelapor'] !== 'Admin' || $laporan['id_pengguna_terlapor'] === null) {
                $pdo->rollBack();
                json_error('Denda hanya dapat ditetapkan pada laporan Admin yang ditujukan kepada pengguna.', [], 422);
            }
            if ($laporan['status'] === 'Menunggu') {
                $pdo->rollBack();
                json_error('Periksa dan proses laporan terlebih dahulu sebelum menetapkan denda.', [], 409);
            }
            if ($laporan['kategori'] === 'Keterlambatan') {
                $perhitungan = pembayaran_denda_keterlambatan(
                    $laporan,
                    superadmin_setting_int('toleransi_keterlambatan_menit', 15),
                    (float) superadmin_setting_int('tarif_denda_per_jam', 0)
                );
                if ($perhitungan === null) {
                    $pdo->rollBack();
                    json_error('Denda keterlambatan tidak dapat dihitung. Pastikan checkout terlambat dan tarif denda tersedia.', [], 409);
                }
                $nominalInput = number_format($perhitungan['nominal'], 2, '.', '');
            } elseif (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $nominalInput) !== 1 || (float) $nominalInput <= 0) {
                $pdo->rollBack();
                json_error('Periksa kembali rincian denda.', ['nominal' => 'Masukkan nominal positif maksimal 10 digit.']);
            }
            $stmt = $pdo->prepare('SELECT id_denda FROM denda WHERE id_laporan = ? LIMIT 1');
            $stmt->execute([$idLaporan]);
            if ($stmt->fetchColumn()) {
                $pdo->rollBack();
                json_error('Denda untuk laporan ini sudah ditetapkan.', [], 409);
            }

            $qris = pembayaran_qris_pengaturan($pdo);
            $merchant = $qris['nama_merchant'];
            $stmt = $pdo->prepare(
                "INSERT INTO denda
                    (id_laporan, id_user, nominal, alasan, status, nama_merchant, gambar_qris_snapshot,
                     ditetapkan_oleh, created_at, updated_at)
                 VALUES (?, ?, ?, ?, 'Belum Dibayar', ?, ?, ?, NOW(), NOW())"
            );
            $stmt->execute([
                $idLaporan,
                (int) $laporan['id_pengguna_terlapor'],
                $nominalInput,
                $alasan,
                $merchant,
                $qris['gambar'] !== '' ? $qris['gambar'] : null,
                $idUser,
            ]);
            $idDenda = (int) $pdo->lastInsertId();
            $stmt = $pdo->prepare(
                "INSERT INTO denda_status_log
                    (id_denda, status_lama, status_baru, id_pelaku, peran_pelaku, catatan, created_at)
                 VALUES (?, NULL, 'Belum Dibayar', ?, 'Admin', 'Denda ditetapkan setelah pelanggaran terbukti.', NOW())"
            );
            $stmt->execute([$idDenda, $idUser]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[VELORA FINE] Gagal menetapkan denda: ' . $e->getMessage());
            json_error('Denda belum dapat ditetapkan. Coba lagi.', [], 500);
        }
        json_ok(['redirect' => url('laporan-detail', ['id' => $idLaporan])], 'Denda berhasil ditetapkan secara terpisah dari tagihan pemesanan.');

    case 'mulai-bayar-denda':
        if ($role !== 'User') {
            json_error('Pembayaran QRIS denda hanya tersedia untuk akun pengguna.', [], 403);
        }

        $percobaanDenda = array_values(array_filter(
            (array) ($_SESSION['denda_qris_dibuat'] ?? []),
            static fn ($waktu): bool => (int) $waktu > time() - 600
        ));
        if (count($percobaanDenda) >= 10) {
            json_error('Terlalu banyak permintaan kode QRIS. Coba lagi beberapa menit.', [], 429);
        }

        $input = json_input();
        $idDenda = pemesanan_integer($input['id_denda'] ?? null);
        if ($idDenda === false) {
            json_error('Tagihan denda tidak valid.', [], 422);
        }

        $tokenBaru = pemesanan_token_qr();
        $batasJam = max(1, superadmin_setting_int('batas_bayar_jam', 24));
        $kedaluwarsa = date('Y-m-d H:i:s', time() + $batasJam * 3600);
        try {
            $stmt = $pdo->prepare('SELECT id_denda, status FROM denda WHERE id_denda = ? AND id_user = ? LIMIT 1');
            $stmt->execute([(int) $idDenda, $idUser]);
            $denda = $stmt->fetch();
            if (!$denda) {
                json_error('Tagihan denda tidak ditemukan.', [], 404);
            }
            if ($denda['status'] === 'Lunas') {
                json_error('Tagihan denda ini sudah lunas.', [], 409);
            }

            $stmt = $pdo->prepare(
                "UPDATE denda
                 SET token_hash = ?, token_expires_at = ?, token_used_at = NULL, updated_at = NOW()
                 WHERE id_denda = ? AND id_user = ? AND status = 'Belum Dibayar'"
            );
            $stmt->execute([pemesanan_hash_token($tokenBaru), $kedaluwarsa, (int) $idDenda, $idUser]);
            if ($stmt->rowCount() !== 1) {
                json_error('Status denda berubah. Muat ulang halaman.', [], 409);
            }
        } catch (Throwable $e) {
            error_log('[VELORA FINE QRIS] Gagal memulai pembayaran denda: ' . $e->getMessage());
            json_error('Pembayaran denda belum dapat dimulai. Coba lagi.', [], 500);
        }

        $_SESSION['denda_qris_dibuat'] = [...$percobaanDenda, time()];
        json_ok(
            ['redirect' => url('bayar-denda', ['q' => $tokenBaru])],
            'Kode QRIS pembayaran denda siap dipindai.'
        );

    case 'simulasi-bayar-denda':
        $input = json_input();
        $token = is_string($input['token'] ?? null) ? $input['token'] : '';
        if (preg_match('/^[A-Za-z0-9_-]{43}$/', $token) !== 1) {
            json_error('Kode QR simulasi tidak valid.', [], 404);
        }

        $hashToken = pemesanan_hash_token($token);
        try {
            $stmt = $pdo->prepare('SELECT id_denda FROM denda WHERE token_hash = ? LIMIT 1');
            $stmt->execute([$hashToken]);
            $idDendaToken = $stmt->fetchColumn();
            if ($idDendaToken === false) {
                json_error('Kode QR simulasi tidak berlaku.', [], 404);
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'SELECT id_denda, id_user, status, token_expires_at, token_used_at
                 FROM denda WHERE id_denda = ? FOR UPDATE'
            );
            $stmt->execute([(int) $idDendaToken]);
            $dendaToken = $stmt->fetch();
            if (!$dendaToken) {
                $pdo->rollBack();
                json_error('Kode QR simulasi tidak berlaku.', [], 404);
            }
            if ($dendaToken['status'] === 'Lunas') {
                $pdo->rollBack();
                json_error(
                    $dendaToken['token_used_at'] !== null
                        ? 'Kode QR simulasi ini sudah pernah digunakan.'
                        : 'Tagihan denda ini sudah lunas.',
                    [],
                    409
                );
            }
            if (empty($dendaToken['token_expires_at']) || strtotime((string) $dendaToken['token_expires_at']) <= time()) {
                $pdo->rollBack();
                json_error('Kode QR simulasi sudah kedaluwarsa.', [], 410);
            }

            $stmt = $pdo->prepare(
                "UPDATE denda
                 SET status = 'Lunas', lunas_at = NOW(), token_used_at = NOW(), updated_at = NOW()
                 WHERE id_denda = ? AND status = 'Belum Dibayar' AND token_used_at IS NULL"
            );
            $stmt->execute([(int) $dendaToken['id_denda']]);
            if ($stmt->rowCount() !== 1) {
                $pdo->rollBack();
                json_error('Pembayaran denda sudah diproses.', [], 409);
            }

            $stmt = $pdo->prepare(
                "INSERT INTO denda_status_log
                    (id_denda, status_lama, status_baru, id_pelaku, peran_pelaku, catatan, created_at)
                 VALUES (?, 'Belum Dibayar', 'Lunas', ?, 'User', 'Pembayaran denda melalui QRIS simulasi.', NOW())"
            );
            $stmt->execute([(int) $dendaToken['id_denda'], (int) $dendaToken['id_user']]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[VELORA FINE QRIS] Gagal menyelesaikan simulasi denda: ' . $e->getMessage());
            json_error('Simulasi pembayaran denda gagal diproses. Coba lagi.', [], 500);
        }

        json_ok(
            ['redirect' => url('bayar-denda', ['q' => $token])],
            'Pembayaran denda berhasil disimulasikan.'
        );

    default:
        json_error('Aksi pelaporan tidak dikenal.', [], 404);
}
