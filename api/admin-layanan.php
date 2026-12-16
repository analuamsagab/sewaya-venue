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
    error_log('[VELORA SERVICE] Gagal memverifikasi sesi: ' . $e->getMessage());
    json_error('Akun belum dapat diverifikasi. Coba lagi sebentar.', [], 503);
}

if (!is_admin_role()) {
    json_error('Aksi ini hanya tersedia untuk Admin.', [], 403);
}

$aksi = is_string($_GET['action'] ?? null) ? (string) $_GET['action'] : '';
$input = json_input();
$teks = static fn (string $kunci): string => is_string($input[$kunci] ?? null)
    ? trim((string) $input[$kunci])
    : '';
$uang = static function (string $nilai): ?string {
    if (preg_match('/\A\d{1,10}(?:\.\d{1,2})?\z/', $nilai) !== 1) {
        return null;
    }
    [$bilangan, $pecahan] = array_pad(explode('.', $nilai, 2), 2, '');
    $bilangan = ltrim($bilangan, '0');
    return ($bilangan === '' ? '0' : $bilangan) . '.' . str_pad($pecahan, 2, '0');
};
$integer = static fn (string $nilai, int $min, int $max): int|false => filter_var(
    $nilai,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => $min, 'max_range' => $max]]
);

if ($aksi === 'addon-simpan') {
    $idAddon = array_key_exists('id_addon', $input) ? pemesanan_integer($input['id_addon']) : null;
    $nama = $teks('nama');
    $kategori = $teks('kategori');
    $deskripsi = $teks('deskripsi');
    $satuan = $teks('satuan');
    $satuanStok = $teks('satuan_stok');
    $harga = $uang($teks('harga_satuan'));
    $stokTakTerbatasRaw = $input['stok_tak_terbatas'] ?? '0';
    $stokTakTerbatas = is_string($stokTakTerbatasRaw) && $stokTakTerbatasRaw === '1';
    $stok = $stokTakTerbatas ? 0 : $integer($teks('stok_total'), 0, 1000000);
    $tersediaRaw = $input['tersedia'] ?? null;
    $tersedia = is_string($tersediaRaw) && $tersediaRaw === '1';
    $errors = [];

    if ($idAddon === false) {
        json_error('Data add-on tidak valid.', ['id_addon' => 'Muat ulang halaman dan coba kembali.']);
    }
    if (mb_strlen($nama) < 2 || mb_strlen($nama) > 100 || preg_match('/\p{C}/u', $nama) === 1) {
        $errors['nama'] = 'Nama add-on wajib diisi, maksimal 100 karakter.';
    }
    if ($kategori === '' || mb_strlen($kategori) > 60 || preg_match('/\p{C}/u', $kategori) === 1) {
        $errors['kategori'] = 'Kategori wajib diisi, maksimal 60 karakter.';
    }
    if (mb_strlen($deskripsi) > 3000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $deskripsi) === 1) {
        $errors['deskripsi'] = 'Deskripsi maksimal 3.000 karakter.';
    }
    if ($harga === null) {
        $errors['harga_satuan'] = 'Harga referensi harus berupa angka nol atau lebih.';
    }
    if ($satuan === '' || mb_strlen($satuan) > 30 || preg_match('/\p{C}/u', $satuan) === 1) {
        $errors['satuan'] = 'Satuan penagihan wajib diisi, maksimal 30 karakter.';
    }
    if ($satuanStok === '' || mb_strlen($satuanStok) > 30 || preg_match('/\p{C}/u', $satuanStok) === 1) {
        $errors['satuan_stok'] = 'Satuan stok wajib diisi, maksimal 30 karakter.';
    }
    if ($stok === false) {
        $errors['stok_total'] = 'Stok harus bilangan bulat antara 0 dan 1.000.000.';
    }
    if (!is_string($tersediaRaw) || !in_array($tersediaRaw, ['0', '1'], true)) {
        $errors['tersedia'] = 'Pilih status ketersediaan yang valid.';
    }
    $verifikasi = $teks('konfirmasi_data') === '1';
    if ($errors !== []) {
        json_error('Periksa kembali informasi add-on.', $errors);
    }

    try {
        $pdo->beginTransaction();
        $dataLama = null;
        if ($idAddon !== null) {
            $stmt = $pdo->prepare('SELECT * FROM service_addon WHERE id_addon = ? FOR UPDATE');
            $stmt->execute([(int) $idAddon]);
            $dataLama = $stmt->fetch();
            if (!$dataLama) {
                $pdo->rollBack();
                json_error('Add-on tidak ditemukan.', [], 404);
            }
            if ((bool) $dataLama['perlu_verifikasi'] && !$verifikasi) {
                $pdo->rollBack();
                json_error('Periksa data impor sebelum mengaktifkannya.', ['konfirmasi_data' => 'Konfirmasi pemeriksaan data diperlukan.']);
            }
        }

        $tersediaFinal = $tersedia && ($dataLama === null || !(bool) $dataLama['perlu_verifikasi'] || $verifikasi);
        if ($idAddon === null) {
            $stmt = $pdo->prepare(
                'INSERT INTO service_addon
                    (nama, kategori, deskripsi, harga_satuan, satuan, satuan_stok, stok_total,
                     stok_tak_terbatas, tersedia, aktif, perlu_verifikasi)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 0)'
            );
            $stmt->execute([$nama, $kategori, $deskripsi, $harga, $satuan, $satuanStok, $stok, $stokTakTerbatas ? 1 : 0, $tersediaFinal ? 1 : 0]);
            $idSimpan = (int) $pdo->lastInsertId();
            $hasil = 'ditambahkan';
            layanan_catat($pdo, 'layanan.addon.ditambahkan', [
                'id_addon' => $idSimpan,
                'nama' => $nama,
                'kategori' => $kategori,
                'harga_satuan' => $harga,
                'satuan' => $satuan,
                'stok_total' => $stokTakTerbatas ? null : $stok,
                'stok_tak_terbatas' => $stokTakTerbatas,
                'tersedia' => $tersediaFinal,
            ]);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE service_addon
                 SET nama = ?, kategori = ?, deskripsi = ?, harga_satuan = ?, satuan = ?, satuan_stok = ?,
                     stok_total = ?, stok_tak_terbatas = ?, tersedia = ?, perlu_verifikasi = 0, updated_at = NOW()
                 WHERE id_addon = ?'
            );
            $stmt->execute([$nama, $kategori, $deskripsi, $harga, $satuan, $satuanStok, $stok, $stokTakTerbatas ? 1 : 0, $tersediaFinal ? 1 : 0, (int) $idAddon]);
            $idSimpan = (int) $idAddon;
            $hasil = 'diperbarui';
            layanan_catat($pdo, 'layanan.addon.diperbarui', [
                'id_addon' => $idSimpan,
                'sebelum' => [
                    'nama' => (string) $dataLama['nama'],
                    'kategori' => (string) $dataLama['kategori'],
                    'harga_satuan' => (string) $dataLama['harga_satuan'],
                    'satuan' => (string) $dataLama['satuan'],
                    'satuan_stok' => (string) $dataLama['satuan_stok'],
                    'stok_total' => (int) $dataLama['stok_total'],
                    'aktif' => (bool) $dataLama['aktif'],
                    'tersedia' => (bool) $dataLama['tersedia'],
                    'perlu_verifikasi' => (bool) $dataLama['perlu_verifikasi'],
                ],
                'sesudah' => [
                    'nama' => $nama,
                    'kategori' => $kategori,
                    'harga_satuan' => $harga,
                    'satuan' => $satuan,
                    'satuan_stok' => $satuanStok,
                    'stok_total' => $stokTakTerbatas ? null : $stok,
                    'stok_tak_terbatas' => $stokTakTerbatas,
                    'tersedia' => $tersediaFinal,
                    'perlu_verifikasi' => false,
                ],
            ]);
        }
        $pdo->commit();
        json_ok(['redirect' => url('admin-layanan-sukses', ['jenis' => 'addon', 'id' => $idSimpan, 'hasil' => $hasil])], 'Data add-on berhasil disimpan.');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e->getCode() === '23000') {
            json_error('Nama add-on sudah digunakan.', ['nama' => 'Gunakan nama add-on yang berbeda.'], 409);
        }
        error_log('[VELORA SERVICE] Gagal menyimpan add-on: ' . $e->getMessage());
        json_error('Data add-on belum dapat disimpan. Coba lagi.', [], 500);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[VELORA SERVICE] Gagal menyimpan add-on: ' . $e->getMessage());
        json_error('Data add-on belum dapat disimpan. Coba lagi.', [], 500);
    }
}

if ($aksi === 'paket-simpan') {
    $idPaket = array_key_exists('id_package', $input) ? pemesanan_integer($input['id_package']) : null;
    $nama = $teks('nama');
    $kategori = $teks('kategori');
    $menu = $teks('menu');
    $catatan = $teks('catatan');
    $hargaRaw = $teks('harga_per_porsi');
    $harga = $hargaRaw === '' ? null : $uang($hargaRaw);
    $minimum = $integer($teks('minimum_porsi'), 1, 100000);
    $aktifRaw = $input['aktif'] ?? null;
    $aktif = is_string($aktifRaw) && $aktifRaw === '1';
    $errors = [];

    if ($idPaket === false) {
        json_error('Data paket konsumsi tidak valid.', ['id_package' => 'Muat ulang halaman dan coba kembali.']);
    }
    if (mb_strlen($nama) < 2 || mb_strlen($nama) > 100 || preg_match('/\p{C}/u', $nama) === 1) {
        $errors['nama'] = 'Nama paket wajib diisi, maksimal 100 karakter.';
    }
    if ($kategori === '' || mb_strlen($kategori) > 60 || preg_match('/\p{C}/u', $kategori) === 1) {
        $errors['kategori'] = 'Kategori wajib diisi, maksimal 60 karakter.';
    }
    if (mb_strlen($menu) > 5000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $menu) === 1) {
        $errors['menu'] = 'Daftar menu maksimal 5.000 karakter.';
    }
    if (mb_strlen($catatan) > 1000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $catatan) === 1) {
        $errors['catatan'] = 'Catatan penyajian maksimal 1.000 karakter.';
    }
    if ($hargaRaw !== '' && $harga === null) {
        $errors['harga_per_porsi'] = 'Harga harus berupa angka nol atau lebih.';
    }
    if ($minimum === false) {
        $errors['minimum_porsi'] = 'Minimum pemesanan harus 1–100.000 porsi.';
    }
    if (!is_string($aktifRaw) || !in_array($aktifRaw, ['0', '1'], true)) {
        $errors['aktif'] = 'Pilih status paket yang valid.';
    }
    if ($errors !== []) {
        json_error('Periksa kembali informasi paket konsumsi.', $errors);
    }

    try {
        $pdo->beginTransaction();
        if ($idPaket === null) {
            $stmt = $pdo->prepare(
                'INSERT INTO consumption_package (nama, kategori, menu, catatan, harga_per_porsi, minimum_porsi, aktif)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$nama, $kategori, $menu, $catatan === '' ? null : $catatan, $harga, $minimum, $aktif ? 1 : 0]);
            $idSimpan = (int) $pdo->lastInsertId();
            $hasil = 'ditambahkan';
            layanan_catat($pdo, 'layanan.konsumsi.ditambahkan', [
                'id_package' => $idSimpan,
                'nama' => $nama,
                'kategori' => $kategori,
                'menu' => $menu,
                'harga_per_porsi' => $harga,
                'minimum_porsi' => $minimum,
                'aktif' => $aktif,
            ]);
        } else {
            $stmt = $pdo->prepare('SELECT * FROM consumption_package WHERE id_package = ? FOR UPDATE');
            $stmt->execute([(int) $idPaket]);
            $dataLama = $stmt->fetch();
            if (!$dataLama) {
                $pdo->rollBack();
                json_error('Paket konsumsi tidak ditemukan.', [], 404);
            }
            $stmt = $pdo->prepare(
                'UPDATE consumption_package
                 SET nama = ?, kategori = ?, menu = ?, catatan = ?, harga_per_porsi = ?, minimum_porsi = ?, aktif = ?, updated_at = NOW()
                 WHERE id_package = ?'
            );
            $stmt->execute([$nama, $kategori, $menu, $catatan === '' ? null : $catatan, $harga, $minimum, $aktif ? 1 : 0, (int) $idPaket]);
            if ($stmt->rowCount() === 0) {
                $cek = $pdo->prepare('SELECT id_package FROM consumption_package WHERE id_package = ?');
                $cek->execute([(int) $idPaket]);
                if ($cek->fetchColumn() === false) {
                    $pdo->rollBack();
                    json_error('Paket konsumsi tidak ditemukan.', [], 404);
                }
            }
            $idSimpan = (int) $idPaket;
            $hasil = 'diperbarui';
            layanan_catat($pdo, 'layanan.konsumsi.diperbarui', [
                'id_package' => $idSimpan,
                'sebelum' => [
                    'nama' => (string) $dataLama['nama'],
                    'kategori' => $dataLama['kategori'] === null ? null : (string) $dataLama['kategori'],
                    'menu' => $dataLama['menu'] === null ? null : (string) $dataLama['menu'],
                    'harga_per_porsi' => $dataLama['harga_per_porsi'] === null ? null : (string) $dataLama['harga_per_porsi'],
                    'minimum_porsi' => (int) $dataLama['minimum_porsi'],
                    'aktif' => (bool) $dataLama['aktif'],
                ],
                'sesudah' => [
                    'nama' => $nama,
                    'kategori' => $kategori,
                    'menu' => $menu,
                    'harga_per_porsi' => $harga,
                    'minimum_porsi' => $minimum,
                    'aktif' => $aktif,
                ],
            ]);
        }
        $pdo->commit();
        json_ok(['redirect' => url('admin-layanan-sukses', ['jenis' => 'konsumsi', 'id' => $idSimpan, 'hasil' => $hasil])], 'Paket konsumsi berhasil disimpan.');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e->getCode() === '23000') {
            json_error('Nama paket konsumsi sudah digunakan.', ['nama' => 'Gunakan nama paket yang berbeda.'], 409);
        }
        error_log('[VELORA SERVICE] Gagal menyimpan paket: ' . $e->getMessage());
        json_error('Paket konsumsi belum dapat disimpan. Coba lagi.', [], 500);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[VELORA SERVICE] Gagal menyimpan paket: ' . $e->getMessage());
        json_error('Paket konsumsi belum dapat disimpan. Coba lagi.', [], 500);
    }
}

if (in_array($aksi, ['addon-aktifkan', 'addon-nonaktifkan'], true)) {
    $idAddon = pemesanan_integer($input['id_addon'] ?? null);
    $catatan = $teks('catatan');
    if ($idAddon === false || mb_strlen($catatan) > 255) {
        json_error('Data aktivasi add-on tidak valid.', ['catatan' => 'Catatan maksimal 255 karakter.']);
    }
    if ($aksi === 'addon-aktifkan') {
        $takTerbatasRaw = $input['stok_tak_terbatas'] ?? '0';
        $takTerbatas = is_string($takTerbatasRaw) && $takTerbatasRaw === '1';
        $stok = $takTerbatas ? 0 : $integer($teks('stok_total'), 0, 1000000);
        if ($stok === false) {
            json_error('Stok add-on tidak valid.', ['stok_total' => 'Masukkan jumlah stok antara 0 dan 1.000.000.']);
        }
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT nama, perlu_verifikasi FROM service_addon WHERE id_addon = ? FOR UPDATE');
        $stmt->execute([(int) $idAddon]);
        $verifikasi = $stmt->fetch();
        if (!$verifikasi) {
            $pdo->rollBack();
            json_error('Add-on tidak ditemukan.', [], 404);
        }
        if ($aksi === 'addon-aktifkan' && (bool) $verifikasi['perlu_verifikasi']) {
            $pdo->rollBack();
            json_error('Tinjau data impor terlebih dahulu.', ['data' => 'Buka Ubah Data dan konfirmasi pemeriksaan sebelum mengaktifkan.'], 409);
        }
        if ($aksi === 'addon-aktifkan') {
            $stmt = $pdo->prepare('UPDATE service_addon SET aktif = 1, stok_total = ?, stok_tak_terbatas = ?, updated_at = NOW() WHERE id_addon = ?');
            $stmt->execute([$stok, $takTerbatas ? 1 : 0, (int) $idAddon]);
            layanan_catat($pdo, 'layanan.addon.diaktifkan', [
                'id_addon' => (int) $idAddon,
                'stok_total' => $takTerbatas ? null : $stok,
                'stok_tak_terbatas' => $takTerbatas,
                'catatan' => $catatan,
            ]);
        } else {
            $stmt = $pdo->prepare('UPDATE service_addon SET aktif = 0, updated_at = NOW() WHERE id_addon = ?');
            $stmt->execute([(int) $idAddon]);
            layanan_catat($pdo, 'layanan.addon.dinonaktifkan', [
                'id_addon' => (int) $idAddon,
                'catatan' => $catatan,
            ]);
        }
        $hasil = $aksi === 'addon-aktifkan' ? 'diaktifkan' : 'dinonaktifkan';
        $pdo->commit();
        json_ok(['redirect' => url('admin-layanan-sukses', ['jenis' => 'addon', 'id' => (int) $idAddon, 'hasil' => $hasil])], 'Status add-on berhasil diperbarui.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[VELORA SERVICE] Gagal mengubah status add-on: ' . $e->getMessage());
        json_error('Status add-on belum dapat diperbarui. Coba lagi.', [], 500);
    }
}

if (in_array($aksi, ['paket-aktifkan', 'paket-nonaktifkan'], true)) {
    $idPaket = pemesanan_integer($input['id_package'] ?? null);
    $catatan = $teks('catatan');
    if ($idPaket === false || mb_strlen($catatan) > 255) {
        json_error('Data status paket tidak valid.', ['catatan' => 'Catatan maksimal 255 karakter.']);
    }
    $aktif = $aksi === 'paket-aktifkan' ? 1 : 0;
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT nama, aktif FROM consumption_package WHERE id_package = ? FOR UPDATE');
        $stmt->execute([(int) $idPaket]);
        $paketLama = $stmt->fetch();
        if (!$paketLama) {
            $pdo->rollBack();
            json_error('Paket konsumsi tidak ditemukan.', [], 404);
        }
        $stmt = $pdo->prepare('UPDATE consumption_package SET aktif = ?, updated_at = NOW() WHERE id_package = ?');
        $stmt->execute([$aktif, (int) $idPaket]);
        layanan_catat($pdo, $aktif === 1 ? 'layanan.konsumsi.diaktifkan' : 'layanan.konsumsi.dinonaktifkan', [
            'id_package' => (int) $idPaket,
            'nama' => (string) $paketLama['nama'],
            'sebelum' => (bool) $paketLama['aktif'],
            'sesudah' => (bool) $aktif,
            'catatan' => $catatan,
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[VELORA SERVICE] Gagal mengubah status paket: ' . $e->getMessage());
        json_error('Status paket belum dapat diperbarui. Coba lagi.', [], 500);
    }
    $hasil = $aktif === 1 ? 'diaktifkan' : 'dinonaktifkan';
    json_ok(['redirect' => url('admin-layanan-sukses', ['jenis' => 'konsumsi', 'id' => (int) $idPaket, 'hasil' => $hasil])], 'Status paket konsumsi berhasil diperbarui.');
}

if ($aksi === 'vendor-simpan') {
    $diizinkanRaw = $input['diizinkan'] ?? null;
    $diizinkan = is_string($diizinkanRaw) && $diizinkanRaw === '1';
    $loading = $teks('jam_loading');
    $bongkar = $teks('jam_bongkar');
    $ketentuan = $teks('ketentuan');
    $feeRaw = $teks('corkage_fee');
    $fee = $feeRaw === '' ? null : $uang($feeRaw);
    $errors = [];
    if (!is_string($diizinkanRaw) || !in_array($diizinkanRaw, ['0', '1'], true)) {
        $errors['diizinkan'] = 'Pilih kebijakan izin vendor.';
    }
    foreach (['jam_loading' => $loading, 'jam_bongkar' => $bongkar] as $nama => $nilai) {
        if (mb_strlen($nilai) > 80 || preg_match('/[\x00-\x1F\x7F]/u', $nilai) === 1) {
            $errors[$nama] = 'Jadwal maksimal 80 karakter.';
        }
    }
    if (mb_strlen($ketentuan) > 3000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $ketentuan) === 1) {
        $errors['ketentuan'] = 'Ketentuan maksimal 3.000 karakter.';
    }
    if ($feeRaw !== '' && $fee === null) {
        $errors['corkage_fee'] = 'Corkage fee harus angka nol atau lebih.';
    }
    if ($errors !== []) {
        json_error('Periksa kembali kebijakan vendor.', $errors);
    }

    try {
        $pdo->beginTransaction();
        $stmtLama = $pdo->query(
            "SELECT kunci, nilai FROM app_setting
             WHERE kunci IN ('vendor_policy_configured', 'vendor_allowed', 'vendor_loading_hours',
                             'vendor_unloading_hours', 'vendor_terms', 'vendor_corkage_fee',
                             'vendor_policy_configured_at')"
        );
        $sebelum = [];
        foreach ($stmtLama->fetchAll() as $baris) {
            $sebelum[(string) $baris['kunci']] = (string) $baris['nilai'];
        }
        $stmt = $pdo->prepare('INSERT INTO app_setting (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)');
        $sesudah = [
            'vendor_allowed' => $diizinkan ? '1' : '0',
            'vendor_loading_hours' => $loading,
            'vendor_unloading_hours' => $bongkar,
            'vendor_terms' => $ketentuan,
            'vendor_corkage_fee' => $fee ?? '',
            'vendor_policy_configured' => '1',
            'vendor_policy_configured_at' => ($sebelum['vendor_policy_configured'] ?? '0') === '1'
                ? ($sebelum['vendor_policy_configured_at'] ?? date('Y-m-d H:i:s'))
                : date('Y-m-d H:i:s'),
        ];
        foreach ($sesudah as $kunci => $nilai) {
            $stmt->execute([$kunci, $nilai]);
        }
        layanan_catat($pdo, 'layanan.vendor.diperbarui', [
            'sebelum' => $sebelum,
            'sesudah' => [
                'diizinkan' => $diizinkan,
                'jam_loading' => $loading,
                'jam_bongkar' => $bongkar,
                'ketentuan' => $ketentuan,
                'corkage_fee' => $fee,
            ],
        ]);
        $pdo->commit();
        json_ok(['redirect' => url('admin-layanan', ['jenis' => 'konsumsi', 'vendor' => 'disimpan'])], 'Kebijakan vendor berhasil disimpan.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[VELORA SERVICE] Gagal menyimpan kebijakan vendor: ' . $e->getMessage());
        json_error('Kebijakan vendor belum dapat disimpan. Coba lagi.', [], 500);
    }
}

json_error('Aksi pengelolaan layanan tidak dikenal.', [], 404);
