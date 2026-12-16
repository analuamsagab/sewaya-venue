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
    error_log('[VELORA ROOM] Gagal memverifikasi sesi: ' . $e->getMessage());
    json_error('Akun belum dapat diverifikasi. Coba lagi sebentar.', [], 503);
}

$admin = auth_user();
if (!is_admin_role()) {
    json_error('Aksi ini hanya tersedia untuk Admin.', [], 403);
}
$idAdmin = (int) ($admin['id_user'] ?? 0);
$aksi = is_string($_GET['action'] ?? null) ? (string) $_GET['action'] : '';
$teks = static fn (string $nama): string => is_string($_POST[$nama] ?? null) ? trim((string) $_POST[$nama]) : '';
$pdo = db();

if ($aksi === 'simpan') {
    $idRaw = $_POST['id_room'] ?? null;
    $idRoom = $idRaw === null ? null : pemesanan_integer($idRaw);
    if ($idRoom === false) {
        json_error('Data ruangan tidak valid.', ['id_room' => 'Muat ulang halaman dan coba kembali.']);
    }

    $nama = $teks('nama');
    $deskripsi = $teks('deskripsi');
    $kategori = $teks('kategori');
    $lantai = $teks('lantai');
    $luasRaw = $teks('luas');
    $fasilitasRaw = $teks('fasilitas');
    $ketentuanVendor = $teks('ketentuan_vendor');
    $vendorRaw = $_POST['vendor_luar_diizinkan'] ?? '0';
    $vendorDiizinkan = is_string($vendorRaw) && $vendorRaw === '1';
    $feeRaw = $teks('corkage_fee');
    $status = strtolower($teks('status'));
    $konfirmasiSpesifikasi = $teks('konfirmasi_spesifikasi') === '1';
    $gantiFotoUtama = $teks('foto_ganti_utama') === '1';
    $galat = [];

    if (mb_strlen($nama) < 2 || mb_strlen($nama) > 100 || preg_match('/\p{C}/u', $nama) === 1) {
        $galat['nama'] = 'Nama ruangan wajib diisi, maksimal 100 karakter.';
    }
    if (mb_strlen($deskripsi) < 10 || mb_strlen($deskripsi) > 5000) {
        $galat['deskripsi'] = 'Deskripsi harus 10 sampai 5.000 karakter.';
    } elseif (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $deskripsi) === 1) {
        $galat['deskripsi'] = 'Deskripsi memuat karakter yang tidak diizinkan.';
    }
    if ($kategori === '' || mb_strlen($kategori) > 50 || preg_match('/\p{C}/u', $kategori) === 1) {
        $galat['kategori'] = 'Kategori ruangan wajib diisi, maksimal 50 karakter.';
    }
    if ($lantai === '' || mb_strlen($lantai) > 20 || preg_match('/\p{C}/u', $lantai) === 1) {
        $galat['lantai'] = 'Lantai wajib diisi, maksimal 20 karakter.';
    }
    if (mb_strlen($ketentuanVendor) > 1000) {
        $galat['ketentuan_vendor'] = 'Ketentuan vendor maksimal 1.000 karakter.';
    } elseif (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $ketentuanVendor) === 1) {
        $galat['ketentuan_vendor'] = 'Ketentuan vendor memuat karakter yang tidak diizinkan.';
    }
    if (!is_string($vendorRaw) || !in_array($vendorRaw, ['0', '1'], true)) {
        $galat['vendor_luar_diizinkan'] = 'Pilihan izin vendor tidak valid.';
    }

    $angkaRupiah = static function (string $nilai): ?string {
        if (preg_match('/\A\d{1,10}(?:\.\d{1,2})?\z/', $nilai) !== 1) {
            return null;
        }
        [$bilangan, $pecahan] = array_pad(explode('.', $nilai, 2), 2, '');
        $bilangan = ltrim($bilangan, '0');
        return ($bilangan === '' ? '0' : $bilangan) . '.' . str_pad($pecahan, 2, '0');
    };
    $hargaJam = $angkaRupiah($teks('harga_per_jam'));
    $hargaSesi = $angkaRupiah($teks('harga_per_sesi'));
    $hargaHari = $angkaRupiah($teks('harga_per_hari'));
    foreach (['harga_per_jam' => $hargaJam, 'harga_per_sesi' => $hargaSesi, 'harga_per_hari' => $hargaHari] as $field => $nilai) {
        if ($nilai === null || (float) $nilai <= 0) {
            $galat[$field] = 'Tarif wajib berupa angka lebih besar dari nol.';
        }
    }

    $luas = null;
    if ($luasRaw !== '') {
        $luas = filter_var($luasRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        if ($luas === false) {
            $galat['luas'] = 'Luas harus bilangan bulat positif.';
            $luas = null;
        }
    }

    $fasilitas = [];
    if ($fasilitasRaw !== '') {
        if (mb_strlen($fasilitasRaw) > 2000) {
            $galat['fasilitas'] = 'Informasi fasilitas maksimal 2.000 karakter.';
        }
        $barisFasilitas = preg_split('/\R/u', $fasilitasRaw) ?: [];
        if (count($barisFasilitas) > 20) {
            $galat['fasilitas'] = 'Maksimal 20 fasilitas.';
        }
        foreach ($barisFasilitas as $baris) {
            $fasilitasItem = trim($baris);
            if ($fasilitasItem === '') {
                continue;
            }
            if (mb_strlen($fasilitasItem) > 100 || preg_match('/\p{C}/u', $fasilitasItem) === 1) {
                $galat['fasilitas'] = 'Setiap fasilitas maksimal 100 karakter.';
                break;
            }
            $kunciFasilitas = mb_strtolower($fasilitasItem);
            if (!isset($fasilitas[$kunciFasilitas])) {
                $fasilitas[$kunciFasilitas] = $fasilitasItem;
            }
        }
    }
    $fasilitas = array_values($fasilitas);

    $layoutMasuk = $_POST['tata_letak'] ?? [];
    $kapasitasMasuk = $_POST['kapasitas_layout'] ?? [];
    if (!is_array($layoutMasuk) || !is_array($kapasitasMasuk)) {
        $layoutMasuk = [];
        $kapasitasMasuk = [];
        $galat['tata_letak'] = 'Pilihan tata letak tidak valid.';
    }
    $layoutValid = admin_ruangan_layout_opsi();
    $layout = [];
    foreach ($layoutValid as $kunci => $label) {
        if (!array_key_exists($kunci, $layoutMasuk)) {
            continue;
        }
        if (!is_scalar($layoutMasuk[$kunci]) || (string) $layoutMasuk[$kunci] !== '1') {
            $galat['tata_letak'] = 'Pilihan tata letak tidak valid.';
            continue;
        }
        $kapasitasLayout = filter_var($kapasitasMasuk[$kunci] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        if ($kapasitasLayout === false) {
            $galat['kapasitas_layout[' . $kunci . ']'] = 'Isi kapasitas positif untuk tata letak ' . $label . '.';
            continue;
        }
        $layout[$kunci] = (int) $kapasitasLayout;
    }
    if ($layout === []) {
        $galat['tata_letak'] = 'Pilih minimal satu tata letak dan isi kapasitasnya.';
    }
    $kapasitasUmum = $layout === [] ? 0 : max($layout);

    if ($idRoom === null && !in_array($status, ['tersedia', 'tidak tersedia', 'maintenance'], true)) {
        $galat['status'] = 'Pilih status ketersediaan yang valid.';
    }
    if ($idRoom !== null && $status !== '') {
        $galat['status'] = 'Status ketersediaan diubah melalui menu Edit Status.';
    }

    if ($feeRaw === '') {
        $fee = null;
    } else {
        $fee = $angkaRupiah($feeRaw);
        if ($fee === null) {
            $galat['corkage_fee'] = 'Corkage fee harus berupa angka nol atau lebih.';
        }
    }

    if (isset($_FILES['foto']) && !is_array($_FILES['foto'])) {
        $galat['foto'] = 'Unggahan foto tidak valid.';
        $fotoUploads = [];
    } else {
        $fotoUploads = admin_ruangan_foto_files($_FILES['foto'] ?? []);
    }
    if (count($fotoUploads) > 6) {
        $galat['foto'] = 'Pilih maksimal 6 foto dalam satu kali unggah.';
    }
    foreach ($fotoUploads as $file) {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $galat['foto'] = match ($file['error']) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran setiap foto maksimal 2 MB.',
                default => 'Salah satu foto gagal diunggah. Silakan pilih ulang.',
            };
            break;
        }
        if ($file['size'] <= 0 || $file['size'] > UPLOAD_MAX_BYTES) {
            $galat['foto'] = 'Ukuran setiap foto maksimal 2 MB.';
            break;
        }
    }

    $hapusMasuk = $_POST['hapus_foto'] ?? [];
    if (!is_array($hapusMasuk)) {
        $hapusMasuk = [];
        $galat['hapus_foto'] = 'Pilihan foto yang dihapus tidak valid.';
    }
    $idFotoHapus = [];
    foreach ($hapusMasuk as $nilai) {
        $idFoto = pemesanan_integer($nilai);
        if ($idFoto === false) {
            $galat['hapus_foto'] = 'Pilihan foto yang dihapus tidak valid.';
            continue;
        }
        $idFotoHapus[] = (int) $idFoto;
    }
    $idFotoHapus = array_values(array_unique($idFotoHapus));

    if ($galat !== []) {
        json_error('Periksa kembali informasi ruangan.', $galat);
    }

    $fotoBaru = [];
    $fotoUnggahanSemua = [];
    $fotoLamaHapus = [];
    try {
        $pdo->beginTransaction();
        $roomLama = null;
        $fotoTambahanLama = [];
        if ($idRoom !== null) {
            $stmt = $pdo->prepare('SELECT id_room, nama, foto, status, aktif, vendor_luar_diizinkan, corkage_fee, spesifikasi_terverifikasi FROM room WHERE id_room = ? FOR UPDATE');
            $stmt->execute([(int) $idRoom]);
            $roomLama = $stmt->fetch() ?: null;
            if ($roomLama === null) {
                $pdo->rollBack();
                json_error('Ruangan tidak ditemukan.', [], 404);
            }
            $stmt = $pdo->prepare('SELECT id_room_photo, foto, urutan FROM room_photo WHERE id_room = ? ORDER BY urutan ASC, id_room_photo ASC FOR UPDATE');
            $stmt->execute([(int) $idRoom]);
            $fotoTambahanLama = $stmt->fetchAll();
            $fotoDenganId = array_column($fotoTambahanLama, null, 'id_room_photo');
            foreach ($idFotoHapus as $idHapus) {
                if (!isset($fotoDenganId[$idHapus])) {
                    $pdo->rollBack();
                    json_error('Foto yang akan dihapus tidak lagi tersedia. Muat ulang halaman.', [], 409);
                }
                $fotoLamaHapus[] = (string) $fotoDenganId[$idHapus]['foto'];
            }
            if (!(bool) $roomLama['spesifikasi_terverifikasi'] && !$konfirmasiSpesifikasi) {
                $pdo->rollBack();
                json_error('Konfirmasi bahwa data demo luas dan fasilitas sudah diperiksa.', ['konfirmasi_spesifikasi' => 'Konfirmasi diperlukan.']);
            }
            if ($feeRaw === '') {
                $fee = $roomLama['corkage_fee'] === null ? null : (string) $roomLama['corkage_fee'];
            }
        }

        $stmt = $idRoom === null
            ? $pdo->prepare('SELECT id_room FROM room WHERE nama = ? LIMIT 1')
            : $pdo->prepare('SELECT id_room FROM room WHERE nama = ? AND id_room <> ? LIMIT 1');
        $stmt->execute($idRoom === null ? [$nama] : [$nama, (int) $idRoom]);
        if ($stmt->fetchColumn() !== false) {
            $pdo->rollBack();
            json_error('Nama ruangan sudah digunakan.', ['nama' => 'Gunakan nama ruangan yang berbeda.'], 409);
        }

        $fotoTambahanSetelahHapus = array_values(array_filter(
            $fotoTambahanLama,
            static fn (array $item): bool => !in_array((int) $item['id_room_photo'], $idFotoHapus, true)
        ));
        $fotoUtamaLama = (string) ($roomLama['foto'] ?? '');
        $perluFotoUtama = $roomLama === null || $fotoUtamaLama === '' || $gantiFotoUtama;
        if ($gantiFotoUtama && $fotoUploads === []) {
            $pdo->rollBack();
            json_error('Pilih foto pengganti untuk foto utama.', ['foto' => 'Unggah foto terlebih dahulu.']);
        }
        $jumlahFoto = ($fotoUtamaLama !== '' && !$gantiFotoUtama ? 1 : 0)
            + count($fotoTambahanSetelahHapus)
            + count($fotoUploads);
        if ($jumlahFoto < 1) {
            $pdo->rollBack();
            json_error('Setiap ruangan harus memiliki minimal satu foto.', ['foto' => 'Unggah minimal satu foto ruangan.']);
        }
        if ($jumlahFoto > 6) {
            $pdo->rollBack();
            json_error('Maksimal 6 foto per ruangan.', ['foto' => 'Hapus foto lama atau kurangi jumlah foto baru.']);
        }

        foreach ($fotoUploads as $file) {
            $hasilFoto = simpan_gambar($file, 'uploads/ruangan');
            if (empty($hasilFoto['ok'])) {
                $pdo->rollBack();
                foreach ($fotoUnggahanSemua as $path) {
                    admin_ruangan_foto_hapus_aman($path);
                }
                json_error((string) ($hasilFoto['message'] ?? 'Foto gagal diunggah.'), ['foto' => (string) ($hasilFoto['message'] ?? 'Periksa format dan ukuran foto.')]);
            }
            $fotoBaru[] = (string) $hasilFoto['path'];
            $fotoUnggahanSemua[] = (string) $hasilFoto['path'];
        }

        $fotoUtama = $fotoUtamaLama;
        if ($perluFotoUtama && $fotoBaru !== []) {
            $fotoUtama = $fotoBaru[0];
            $fotoBaru = array_slice($fotoBaru, 1);
            if ($fotoUtamaLama !== '') {
                $fotoLamaHapus[] = $fotoUtamaLama;
            }
        }
        $fasilitasJson = json_encode($fasilitas, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $layoutJson = json_encode($layout, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $terverifikasi = $roomLama === null || (bool) $roomLama['spesifikasi_terverifikasi'] || $konfirmasiSpesifikasi;

        if ($roomLama === null) {
            $stmt = $pdo->prepare(
                'INSERT INTO room
                    (nama, deskripsi, kapasitas, kategori, lantai, harga_per_jam, harga_per_sesi,
                     harga_per_hari, foto, status, luas, fasilitas, tata_letak,
                     vendor_luar_diizinkan, corkage_fee, ketentuan_vendor, aktif, spesifikasi_terverifikasi)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1)'
            );
            $stmt->execute([
                $nama, $deskripsi, $kapasitasUmum, $kategori, $lantai, $hargaJam, $hargaSesi,
                $hargaHari, $fotoUtama, $status, $luas,
                $fasilitasJson, $layoutJson, $vendorDiizinkan ? 1 : 0, $fee, $ketentuanVendor === '' ? null : $ketentuanVendor,
            ]);
            $idRoomTersimpan = (int) $pdo->lastInsertId();
            admin_ruangan_catat($pdo, $idRoomTersimpan, $idAdmin, 'dibuat', null, $status, null, 1, 'Ruangan baru ditambahkan.');
        } else {
            $idRoomTersimpan = (int) $idRoom;
            $stmt = $pdo->prepare(
                'UPDATE room
                 SET nama = ?, deskripsi = ?, kapasitas = ?, kategori = ?, lantai = ?,
                     harga_per_jam = ?, harga_per_sesi = ?, harga_per_hari = ?, foto = ?,
                     luas = ?, fasilitas = ?, tata_letak = ?, vendor_luar_diizinkan = ?,
                     corkage_fee = ?, ketentuan_vendor = ?, spesifikasi_terverifikasi = ?, updated_at = NOW()
                 WHERE id_room = ?'
            );
            $stmt->execute([
                $nama, $deskripsi, $kapasitasUmum, $kategori, $lantai, $hargaJam, $hargaSesi,
                $hargaHari, $fotoUtama === '' ? null : $fotoUtama, $luas,
                $fasilitasJson, $layoutJson, $vendorDiizinkan ? 1 : 0, $fee,
                $ketentuanVendor === '' ? null : $ketentuanVendor, $terverifikasi ? 1 : 0, $idRoomTersimpan,
            ]);
            if ($idFotoHapus !== []) {
                $placeholder = implode(', ', array_fill(0, count($idFotoHapus), '?'));
                $stmt = $pdo->prepare('DELETE FROM room_photo WHERE id_room = ? AND id_room_photo IN (' . $placeholder . ')');
                $stmt->execute(array_merge([$idRoomTersimpan], $idFotoHapus));
            }
            admin_ruangan_catat($pdo, $idRoomTersimpan, $idAdmin, 'diperbarui', (string) $roomLama['status'], (string) $roomLama['status'], (int) $roomLama['aktif'], (int) $roomLama['aktif'], 'Informasi dan tarif diperbarui.');
        }

        $urutanFoto = 1;
        foreach ($fotoTambahanSetelahHapus as $fotoLama) {
            $urutanFoto = max($urutanFoto, (int) $fotoLama['urutan']);
        }
        foreach ($fotoBaru as $pathFoto) {
            $urutanFoto++;
            $stmt = $pdo->prepare('INSERT INTO room_photo (id_room, foto, urutan) VALUES (?, ?, ?)');
            $stmt->execute([$idRoomTersimpan, $pathFoto, $urutanFoto]);
        }

        $pdo->commit();

        if ($fotoLamaHapus !== []) {
            foreach (array_unique($fotoLamaHapus) as $pathLama) {
                try {
                    $cekFoto = $pdo->prepare(
                        'SELECT (SELECT COUNT(*) FROM room WHERE foto = ?) + (SELECT COUNT(*) FROM room_photo WHERE foto = ?)'
                    );
                    $cekFoto->execute([$pathLama, $pathLama]);
                    if ((int) $cekFoto->fetchColumn() === 0) {
                        admin_ruangan_foto_hapus_aman($pathLama);
                    }
                } catch (Throwable $e) {
                    error_log('[VELORA ROOM] Gagal membersihkan foto lama: ' . $e->getMessage());
                }
            }
        }

        $hasil = $roomLama === null ? 'ditambahkan' : 'diperbarui';
        json_ok(['redirect' => url('admin-ruangan-sukses', ['id' => $idRoomTersimpan, 'hasil' => $hasil])], 'Data ruangan berhasil disimpan.');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($fotoUnggahanSemua as $path) {
            admin_ruangan_foto_hapus_aman($path);
        }
        if ($e->getCode() === '23000') {
            json_error('Nama ruangan sudah digunakan.', ['nama' => 'Gunakan nama ruangan yang berbeda.'], 409);
        }
        error_log('[VELORA ROOM] Gagal menyimpan ruangan: ' . $e->getMessage());
        json_error('Data ruangan belum dapat disimpan. Coba lagi.', [], 500);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($fotoUnggahanSemua as $path) {
            admin_ruangan_foto_hapus_aman($path);
        }
        error_log('[VELORA ROOM] Gagal menyimpan ruangan: ' . $e->getMessage());
        json_error('Data ruangan belum dapat disimpan. Coba lagi.', [], 500);
    }
}

if ($aksi === 'status') {
    $idRoom = pemesanan_integer($_POST['id_room'] ?? null);
    $statusBaru = strtolower($teks('status'));
    if ($idRoom === false || !in_array($statusBaru, ['tersedia', 'tidak tersedia', 'maintenance'], true)) {
        json_error('Ruangan atau status tidak valid.');
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT status FROM room WHERE id_room = ? FOR UPDATE');
        $stmt->execute([(int) $idRoom]);
        $statusLama = $stmt->fetchColumn();
        if ($statusLama === false) {
            $pdo->rollBack();
            json_error('Ruangan tidak ditemukan.', [], 404);
        }
        $terdampak = admin_ruangan_jadwal_terdampak($pdo, (int) $idRoom, 1);
        if ($statusBaru !== 'tersedia' && $statusBaru !== strtolower((string) $statusLama)
            && $terdampak !== [] && $teks('konfirmasi_jadwal') !== '1') {
            $pdo->rollBack();
            json_error('Ada pemesanan Disetujui yang akan terdampak. Periksa daftar dan konfirmasi perubahan.', ['konfirmasi_jadwal' => 'Konfirmasi perubahan status setelah memeriksa jadwal.'], 409);
        }
        if ($statusBaru !== strtolower((string) $statusLama)) {
            $stmt = $pdo->prepare('UPDATE room SET status = ?, updated_at = NOW() WHERE id_room = ?');
            $stmt->execute([$statusBaru, (int) $idRoom]);
            admin_ruangan_catat($pdo, (int) $idRoom, $idAdmin, 'status_diubah', (string) $statusLama, $statusBaru, null, null, $teks('catatan'));
        }
        $pdo->commit();
        json_ok(['redirect' => url('admin-ruangan-sukses', ['id' => (int) $idRoom, 'hasil' => 'status'])], 'Status ketersediaan berhasil diperbarui.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[VELORA ROOM] Gagal mengubah status: ' . $e->getMessage());
        json_error('Status ruangan belum dapat diubah. Muat ulang halaman dan coba lagi.', [], 500);
    }
}

if (in_array($aksi, ['aktifkan', 'nonaktifkan'], true)) {
    $idRoom = pemesanan_integer($_POST['id_room'] ?? null);
    $aktifBaru = $aksi === 'aktifkan' ? 1 : 0;
    $catatan = $teks('catatan');
    if ($idRoom === false || mb_strlen($catatan) > 255) {
        json_error('Data aktivasi ruangan tidak valid.', ['catatan' => 'Catatan maksimal 255 karakter.']);
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT aktif, status FROM room WHERE id_room = ? FOR UPDATE');
        $stmt->execute([(int) $idRoom]);
        $room = $stmt->fetch();
        if (!$room) {
            $pdo->rollBack();
            json_error('Ruangan tidak ditemukan.', [], 404);
        }
        if ((int) $room['aktif'] !== $aktifBaru) {
            $stmt = $pdo->prepare('UPDATE room SET aktif = ?, updated_at = NOW() WHERE id_room = ?');
            $stmt->execute([$aktifBaru, (int) $idRoom]);
            admin_ruangan_catat(
                $pdo,
                (int) $idRoom,
                $idAdmin,
                $aktifBaru === 1 ? 'diaktifkan' : 'dinonaktifkan',
                (string) $room['status'],
                (string) $room['status'],
                (int) $room['aktif'],
                $aktifBaru,
                $catatan
            );
        }
        $pdo->commit();
        $hasil = $aktifBaru === 1 ? 'diaktifkan' : 'dinonaktifkan';
        json_ok(['redirect' => url('admin-ruangan-sukses', ['id' => (int) $idRoom, 'hasil' => $hasil])], $aktifBaru === 1 ? 'Ruangan berhasil diaktifkan.' : 'Ruangan berhasil dinonaktifkan.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[VELORA ROOM] Gagal mengubah aktivasi: ' . $e->getMessage());
        json_error('Status aktivasi ruangan belum dapat diubah. Coba lagi.', [], 500);
    }
}

json_error('Aksi pengelolaan ruangan tidak dikenal.', [], 404);
