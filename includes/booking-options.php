<?php
declare(strict_types=1);

/**
 * Sanitasi draf booking dengan pilihan sesi, multi-hari, add-on, dan konsumsi.
 * Nilai harga dari browser sengaja diabaikan; semua harga dibaca ulang dari DB.
 *
 * @return array<string, string>
 */
function pemesanan_varian_bersihkan_draf(array $input): array
{
    $ambil = static function (string $key, int $limit) use ($input): string {
        $value = $input[$key] ?? '';
        if (!is_scalar($value)) {
            return '';
        }

        return mb_substr(trim((string) $value), 0, $limit);
    };

    $idRoom = pemesanan_integer($input['id_room'] ?? null);
    $rawOptions = $input['opsi_pemesanan'] ?? '';
    $options = is_array($rawOptions)
        ? $rawOptions
        : (is_string($rawOptions) ? json_decode($rawOptions, true) : null);
    $options = is_array($options) ? $options : [];

    $normalizeList = static function (mixed $items, string $idKey): array {
        if (!is_array($items)) {
            return [];
        }

        $normalized = [];
        foreach (array_slice($items, 0, 30) as $item) {
            if (!is_array($item)) {
                continue;
            }
            // Old per-room add-on IDs are ambiguous; package IDs are stable across catalogs.
            $idValue = $item[$idKey] ?? ($idKey === 'id_package' ? ($item['id'] ?? null) : null);
            $id = pemesanan_integer($idValue);
            $quantity = pemesanan_integer($item['jumlah'] ?? null);
            if ($id === false || $quantity === false || $quantity > 500) {
                continue;
            }
            $normalized[$id] = [$idKey => $id, 'jumlah' => $quantity];
        }

        ksort($normalized);
        return array_values($normalized);
    };

    $konsumsiRaw = is_array($options['konsumsi'] ?? null) ? $options['konsumsi'] : [];
    $jenisKonsumsi = in_array(($konsumsiRaw['jenis'] ?? 'none'), ['none', 'dalam', 'luar'], true)
        ? (string) ($konsumsiRaw['jenis'] ?? 'none')
        : 'none';

    $cleanOptions = [
        'addons' => $normalizeList($options['addons'] ?? [], 'id_addon'),
        'permintaan_addon' => is_scalar($options['permintaan_addon'] ?? null)
            ? mb_substr(trim((string) $options['permintaan_addon']), 0, 180)
            : '',
        'konsumsi' => [
            'jenis' => $jenisKonsumsi,
            'paket' => $jenisKonsumsi === 'dalam'
                ? $normalizeList($konsumsiRaw['paket'] ?? [], 'id_package')
                : [],
            'vendor_nama' => is_scalar($konsumsiRaw['vendor_nama'] ?? null)
                ? mb_substr(trim((string) $konsumsiRaw['vendor_nama']), 0, 100)
                : '',
            'vendor_layanan' => is_scalar($konsumsiRaw['vendor_layanan'] ?? null)
                ? mb_substr(trim((string) $konsumsiRaw['vendor_layanan']), 0, 500)
                : '',
        ],
    ];

    return [
        'id_room' => $idRoom === false ? '' : (string) $idRoom,
        'jenis_durasi' => in_array(($input['jenis_durasi'] ?? 'per_jam'), ['per_jam', 'per_sesi', 'multi_hari'], true)
            ? (string) ($input['jenis_durasi'] ?? 'per_jam')
            : 'per_jam',
        'jenis_sesi' => in_array(($input['jenis_sesi'] ?? ''), ['half_day', 'full_day'], true)
            ? (string) $input['jenis_sesi']
            : '',
        'periode_sesi' => in_array(($input['periode_sesi'] ?? ''), ['pagi', 'siang'], true)
            ? (string) $input['periode_sesi']
            : '',
        'tanggal' => $ambil('tanggal', 10),
        'tanggal_akhir' => $ambil('tanggal_akhir', 10),
        'mulai' => $ambil('mulai', 5),
        'selesai' => $ambil('selesai', 5),
        'jumlah_peserta' => $ambil('jumlah_peserta', 4),
        'keperluan' => $ambil('keperluan', 500),
        'opsi_pemesanan' => (string) json_encode($cleanOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ];
}

function pemesanan_setting_biaya_layanan(PDO $pdo): int
{
    try {
        $stmt = $pdo->prepare("SELECT nilai FROM app_setting WHERE kunci = 'biaya_layanan' LIMIT 1");
        $stmt->execute();
        $nilai = $stmt->fetchColumn();
        if ($nilai === false || !is_numeric($nilai)) {
            return 0;
        }

        return max(0, (int) round((float) $nilai));
    } catch (Throwable $e) {
        // Migrasi belum diterapkan atau konfigurasi belum tersedia: jangan mengenakan biaya.
        return 0;
    }
}

/** @return array<string, mixed> */
function pemesanan_varian_pratinjau(PDO $pdo, array $input, bool $validasiKeperluan = true): array
{
    $draft = pemesanan_varian_bersihkan_draf($input);
    $errors = [];
    $idRoom = pemesanan_integer($draft['id_room']);
    $participants = filter_var($draft['jumlah_peserta'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $zone = new DateTimeZone('Asia/Jakarta');
    $today = new DateTimeImmutable('today', $zone);
    $batasHari = max(1, superadmin_setting_int('batas_pemesanan_hari', 30));
    $batasDurasi = max(1, superadmin_setting_int('batas_durasi_jam', 8));
    $dateMin = $today->modify('+1 day');
    $dateMax = $today->modify('+' . $batasHari . ' days');
    $startDate = pemesanan_datetime($draft['tanggal'], '08:00');
    $endDateValue = $draft['jenis_durasi'] === 'multi_hari' ? $draft['tanggal_akhir'] : $draft['tanggal'];
    $endDate = pemesanan_datetime($endDateValue, '08:00');
    $type = $draft['jenis_durasi'];
    $sessionType = $draft['jenis_sesi'];
    $sessionPeriod = $draft['periode_sesi'];
    $start = null;
    $end = null;
    $days = 1;
    $hours = 0;

    if ($idRoom === false) {
        $errors['id_room'] = 'Ruangan tidak valid.';
    }
    if ($participants === false) {
        $errors['jumlah_peserta'] = 'Jumlah peserta minimal 1 orang.';
    }
    if (!$startDate || !$endDate) {
        $errors['tanggal'] = 'Tanggal pemesanan tidak valid.';
    } elseif ($startDate < $dateMin || $startDate > $dateMax || $endDate < $dateMin || $endDate > $dateMax) {
        $errors['tanggal'] = 'Tanggal mulai dan akhir harus berada antara H-1 dan ' . $batasHari . ' hari ke depan.';
    }

    if ($startDate && $endDate) {
        if ($type === 'per_jam') {
            $start = pemesanan_datetime($draft['tanggal'], $draft['mulai']);
            $end = pemesanan_datetime($draft['tanggal'], $draft['selesai']);
            if (!$start || !$end) {
                $errors['mulai'] = 'Jam pemesanan tidak valid.';
            } else {
                $minutes = (int) (($end->getTimestamp() - $start->getTimestamp()) / 60);
                if ($start->format('i') !== '00' || $end->format('i') !== '00'
                    || (int) $start->format('H') < 8 || (int) $end->format('H') > 17
                    || $minutes < 60 || $minutes > $batasDurasi * 60 || $end <= $start) {
                    $errors['mulai'] = 'Pemesanan per jam harus berada pada 08.00–17.00 dengan durasi 1–' . $batasDurasi . ' jam.';
                } else {
                    $hours = intdiv($minutes, 60);
                }
            }
        } elseif ($type === 'per_sesi') {
            if ($sessionType === 'half_day' && in_array($sessionPeriod, ['pagi', 'siang'], true)) {
                [$jamMulai, $jamSelesai] = $sessionPeriod === 'pagi' ? ['08:00', '12:00'] : ['13:00', '17:00'];
                $start = pemesanan_datetime($draft['tanggal'], $jamMulai);
                $end = pemesanan_datetime($draft['tanggal'], $jamSelesai);
                $hours = 4;
            } elseif ($sessionType === 'full_day') {
                $start = pemesanan_datetime($draft['tanggal'], '08:00');
                $end = pemesanan_datetime($draft['tanggal'], '17:00');
                $hours = 8;
            } else {
                $errors['jenis_sesi'] = 'Pilih Half-Day pagi/siang atau Full-Day.';
            }
        } else {
            $days = (int) $startDate->diff($endDate)->format('%a') + 1;
            if ($endDate < $startDate || $days < 2 || $days > 7) {
                $errors['tanggal_akhir'] = 'Multi-Hari harus mencakup 2–7 hari kalender, termasuk tanggal awal dan akhir.';
            }
            $start = pemesanan_datetime($draft['tanggal'], '08:00');
            $end = pemesanan_datetime($endDateValue, '17:00');
            $hours = 8 * $days;
        }
    }

    $keperluan = trim($draft['keperluan']);
    if ($validasiKeperluan && (mb_strlen($keperluan) < 3 || mb_strlen($keperluan) > 500)) {
        $errors['keperluan'] = 'Keperluan harus diisi, maksimal 500 karakter.';
    }

    $room = null;
    $vendorPolicy = ['diizinkan' => false, 'corkage_fee' => null];
    if ($idRoom !== false) {
        $stmt = $pdo->prepare(
             'SELECT id_room, nama, kategori, lantai, kapasitas, harga_per_jam,
                     harga_per_sesi, harga_per_hari, vendor_luar_diizinkan, corkage_fee,
                     ketentuan_vendor, status, aktif
              FROM room WHERE id_room = ? LIMIT 1'
        );
        $stmt->execute([$idRoom]);
        $room = $stmt->fetch();
        if (!$room) {
            $errors['id_room'] = 'Ruangan tidak ditemukan.';
        } elseif (!(bool) $room['aktif']) {
            $errors['id_room'] = 'Ruangan sedang tidak menerima pemesanan baru.';
        } elseif (strtolower((string) $room['status']) !== 'tersedia') {
            $errors['id_room'] = 'Ruangan sedang tidak tersedia untuk dipesan.';
        } elseif ($participants !== false && $participants > (int) $room['kapasitas']) {
            $errors['jumlah_peserta'] = 'Jumlah peserta melebihi kapasitas ruangan.';
        }
        if ($room) {
            $vendorPolicy = layanan_vendor_kebijakan($pdo, $room);
        }
    }

    if ($room) {
        if ($type === 'per_jam' && (float) $room['harga_per_jam'] <= 0) {
            $errors['jenis_durasi'] = 'Tarif per jam ruangan belum ditetapkan.';
        } elseif ($type === 'per_sesi' && $sessionType === 'half_day' && (float) ($room['harga_per_sesi'] ?? 0) <= 0) {
            $errors['jenis_sesi'] = 'Tarif Half-Day per sesi belum ditetapkan untuk ruangan ini.';
        } elseif (($type === 'multi_hari' || ($type === 'per_sesi' && $sessionType === 'full_day'))
            && (float) ($room['harga_per_hari'] ?? 0) <= 0) {
            $errors['jenis_durasi'] = 'Tarif per hari belum ditetapkan untuk ruangan ini.';
        }
    }

    if ($start && $end && $room) {
        $stmt = $pdo->prepare(
            "SELECT id_booking FROM booking
             WHERE id_room = ? AND status = 'Disetujui' AND mulai < ? AND selesai > ? LIMIT 1"
        );
        $stmt->execute([$idRoom, $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')]);
        if ($stmt->fetchColumn()) {
            $errors['tanggal'] = 'Jadwal ruangan bertabrakan dengan pemesanan yang sudah disetujui.';
        }
    }

    $options = json_decode($draft['opsi_pemesanan'], true);
    $options = is_array($options) ? $options : [];
    $items = [];
    $addonTotal = 0;
    $consumptionTotal = 0;
    $corkageFee = 0;
    $corkageFeeSnapshot = null;
    $needsQuote = false;

    if ($room && $start && $end) {
        foreach (($options['addons'] ?? []) as $selected) {
            $addonId = pemesanan_integer($selected['id_addon'] ?? null);
            $quantity = pemesanan_integer($selected['jumlah'] ?? null);
            if ($addonId === false || $quantity === false) {
                continue;
            }
            $stmt = $pdo->prepare(
                'SELECT id_addon, nama, satuan, harga_satuan, stok_total, stok_tak_terbatas,
                        tersedia, aktif, perlu_verifikasi
                 FROM service_addon WHERE id_addon = ? LIMIT 1'
            );
            $stmt->execute([$addonId]);
            $addon = $stmt->fetch();
            if (!$addon || !(bool) $addon['aktif'] || !(bool) $addon['tersedia'] || (bool) $addon['perlu_verifikasi']) {
                $errors['opsi_pemesanan'] = 'Salah satu add-on tidak tersedia untuk pemesanan baru.';
                continue;
            }

            if (!(bool) $addon['stok_tak_terbatas']) {
                $stmt = $pdo->prepare(
                    "SELECT COALESCE(SUM(bi.jumlah), 0)
                     FROM booking_item bi JOIN booking b ON b.id_booking = bi.id_booking
                     WHERE bi.id_addon = ? AND b.status = 'Disetujui'
                       AND b.mulai < ? AND b.selesai > ?"
                );
                $stmt->execute([$addonId, $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')]);
                $tersedia = max(0, (int) $addon['stok_total'] - (int) $stmt->fetchColumn());
                if ($quantity > $tersedia) {
                    $errors['opsi_pemesanan'] = 'Stok ' . (string) $addon['nama'] . ' lintas ruangan untuk periode ini hanya tersisa ' . $tersedia . '.';
                    continue;
                }
            }

            $price = (int) round((float) $addon['harga_satuan']);
            $subtotal = $price * $quantity;
            // Harga katalog add-on saat ini masih data referensi; Admin menetapkan
            // harga final pada saat persetujuan untuk setiap pemesanan.
            $needsQuote = true;
            $items[] = [
                'id_addon' => (int) $addon['id_addon'], 'id_room_addon' => null, 'id_package' => null,
                'jenis' => 'addon', 'nama' => (string) $addon['nama'], 'jumlah' => $quantity,
                'satuan' => (string) $addon['satuan'], 'harga_satuan' => $price,
                'subtotal' => $subtotal, 'perlu_penawaran' => true, 'metadata' => null,
            ];
        }

        $customAddon = (string) ($options['permintaan_addon'] ?? '');
        if ($customAddon !== '') {
            $needsQuote = true;
            $items[] = [
                'id_room_addon' => null, 'id_package' => null, 'jenis' => 'custom_addon',
                'nama' => 'Permintaan add-on khusus', 'jumlah' => 1, 'satuan' => null,
                'harga_satuan' => null, 'subtotal' => null, 'perlu_penawaran' => true,
                'metadata' => ['permintaan' => $customAddon],
            ];
        }

        $consumption = is_array($options['konsumsi'] ?? null) ? $options['konsumsi'] : [];
        $consumptionType = (string) ($consumption['jenis'] ?? 'none');
        if ($consumptionType === 'dalam') {
            $packages = $consumption['paket'] ?? [];
            if (!is_array($packages) || $packages === []) {
                $errors['opsi_pemesanan'] = 'Pilih minimal satu paket konsumsi atau hapus pilihan vendor.';
            }
            foreach (is_array($packages) ? $packages : [] as $selected) {
                $packageId = pemesanan_integer($selected['id_package'] ?? null);
                $quantity = pemesanan_integer($selected['jumlah'] ?? null);
                if ($packageId === false || $quantity === false) {
                    continue;
                }
                if ($participants !== false && $quantity > $participants) {
                    $errors['opsi_pemesanan'] = 'Jumlah porsi konsumsi tidak boleh melebihi jumlah peserta.';
                    continue;
                }
                $stmt = $pdo->prepare('SELECT id_package, nama, harga_per_porsi, minimum_porsi FROM consumption_package WHERE id_package = ? AND aktif = 1 LIMIT 1');
                $stmt->execute([$packageId]);
                $package = $stmt->fetch();
                if (!$package) {
                    $errors['opsi_pemesanan'] = 'Paket konsumsi yang dipilih tidak tersedia.';
                    continue;
                }
                if ($quantity < (int) $package['minimum_porsi']) {
                    $errors['opsi_pemesanan'] = 'Paket ' . (string) $package['nama']
                        . ' memiliki minimum pemesanan ' . (int) $package['minimum_porsi'] . ' porsi.';
                    continue;
                }
                $price = $package['harga_per_porsi'] === null ? null : (int) round((float) $package['harga_per_porsi']);
                $subtotal = $price === null ? null : $price * $quantity;
                if ($price === null) {
                    $needsQuote = true;
                } else {
                    $consumptionTotal += $subtotal;
                }
                $items[] = [
                    'id_room_addon' => null, 'id_package' => (int) $package['id_package'],
                    'jenis' => 'konsumsi', 'nama' => (string) $package['nama'], 'jumlah' => $quantity,
                    'satuan' => 'porsi', 'harga_satuan' => $price, 'subtotal' => $subtotal,
                    'perlu_penawaran' => $price === null,
                    'metadata' => ['jenis_vendor' => 'dalam'],
                ];
            }
        } elseif ($consumptionType === 'luar') {
            $vendorName = trim((string) ($consumption['vendor_nama'] ?? ''));
            $vendorService = trim((string) ($consumption['vendor_layanan'] ?? ''));
            if (!(bool) $vendorPolicy['diizinkan']) {
                $errors['opsi_pemesanan'] = 'Vendor luar belum diizinkan berdasarkan kebijakan yang berlaku.';
            }
            if (mb_strlen($vendorName) < 2 || mb_strlen($vendorName) > 100) {
                $errors['opsi_pemesanan'] = 'Nama vendor luar wajib diisi (2–100 karakter).';
            }
            if (mb_strlen($vendorService) < 3 || mb_strlen($vendorService) > 500) {
                $errors['opsi_pemesanan'] = 'Deskripsi layanan vendor wajib diisi (3–500 karakter).';
            }

            $items[] = [
                'id_room_addon' => null, 'id_package' => null, 'jenis' => 'vendor_luar',
                'nama' => 'Vendor Luar', 'jumlah' => 1, 'satuan' => null, 'harga_satuan' => 0,
                'subtotal' => 0, 'perlu_penawaran' => false,
                'metadata' => [
                    'vendor_nama' => $vendorName,
                    'layanan' => $vendorService,
                    'vendor_allowed_snapshot' => true,
                    'vendor_policy_global' => (bool) ($vendorPolicy['global'] ?? false),
                    'vendor_policy_snapshot' => [
                        'diizinkan' => true,
                        'jam_loading' => (string) ($vendorPolicy['jam_loading'] ?? ''),
                        'jam_bongkar' => (string) ($vendorPolicy['jam_bongkar'] ?? ''),
                        'ketentuan' => (string) ($vendorPolicy['ketentuan'] ?? ''),
                        'corkage_fee' => $vendorPolicy['corkage_fee'],
                    ],
                ],
            ];
            // Persetujuan vendor tetap memerlukan tinjauan Admin, meski biaya
            // jasanya tidak masuk ke tagihan VELORA.
            $needsQuote = true;
            if ($vendorPolicy['corkage_fee'] === null) {
                $needsQuote = true;
                $items[] = [
                    'id_room_addon' => null, 'id_package' => null, 'jenis' => 'corkage',
                    'nama' => 'Corkage fee', 'jumlah' => 1, 'satuan' => 'pemesanan',
                    'harga_satuan' => null, 'subtotal' => null, 'perlu_penawaran' => true,
                    'metadata' => null,
                ];
            } else {
                $corkageFee = (int) $vendorPolicy['corkage_fee'];
                $corkageFeeSnapshot = $corkageFee;
                if ($corkageFee > 0) {
                    $items[] = [
                        'id_room_addon' => null, 'id_package' => null, 'jenis' => 'corkage',
                        'nama' => 'Corkage fee', 'jumlah' => 1, 'satuan' => 'pemesanan',
                        'harga_satuan' => $corkageFee, 'subtotal' => $corkageFee,
                        'perlu_penawaran' => false, 'metadata' => null,
                    ];
                }
            }
        }
    }

    if ($errors !== []) {
        throw new ValidasiPemesananException($errors);
    }

    $hourlyRate = (int) round((float) $room['harga_per_jam']);
    $sessionRate = $room['harga_per_sesi'] === null ? null : (int) round((float) $room['harga_per_sesi']);
    $dailyRate = $room['harga_per_hari'] === null ? null : (int) round((float) $room['harga_per_hari']);
    if ($type === 'per_jam') {
        $rental = $hourlyRate * $hours;
        $rentalLabel = 'Sewa ruangan · ' . $hours . ' jam';
        $rateSnapshot = $hourlyRate;
        $rateUnit = '/ jam';
    } elseif ($type === 'per_sesi' && $sessionType === 'half_day') {
        $rental = $sessionRate ?? 0;
        $rentalLabel = 'Half-Day · 1 sesi';
        $rateSnapshot = $sessionRate;
        $rateUnit = '/ sesi';
    } elseif ($type === 'per_sesi') {
        $rental = $dailyRate ?? 0;
        $rentalLabel = 'Full-Day · 1 hari';
        $rateSnapshot = $dailyRate;
        $rateUnit = '/ hari';
    } else {
        $rental = ($dailyRate ?? 0) * $days;
        $rentalLabel = 'Multi-Hari · ' . $days . ' hari';
        $rateSnapshot = $dailyRate;
        $rateUnit = '/ hari';
    }

    $diskonAktif = superadmin_setting_bool('diskon_aktif', true);
    $diskonMinimalJam = max(1, superadmin_setting_int('diskon_minimal_jam', 4));
    $diskonHarian = $diskonAktif ? max(0, min(100, superadmin_setting_int('diskon_persen_harian', 5))) : 0;
    $diskonFullDay = $diskonAktif ? max(0, min(100, superadmin_setting_int('diskon_persen_full_day', 10))) : 0;
    $diskonMultihari = $diskonAktif ? max(0, min(100, superadmin_setting_int('diskon_persen_multihari', 10))) : 0;
    $diskonMingguan = $diskonAktif ? max(0, min(100, superadmin_setting_int('diskon_persen_mingguan', 15))) : 0;
    $discountPercent = match (true) {
        $type === 'per_jam' && $hours >= $diskonMinimalJam => $diskonHarian,
        $type === 'per_sesi' && $sessionType === 'full_day' => $diskonFullDay,
        $type === 'multi_hari' && $days === 7 => $diskonMingguan,
        $type === 'multi_hari' && $days >= 3 => $diskonMultihari,
        default => 0,
    };
    $discountAmount = (int) round($rental * $discountPercent / 100);
    $serviceFee = pemesanan_setting_biaya_layanan($pdo);
    // Harga katalog add-on belum final, sehingga tidak dimasukkan ke subtotal
    // sementara maupun snapshot biaya booking sampai Admin menyetujuinya.
    $knownTotal = max(0, $rental - $discountAmount) + $consumptionTotal + $corkageFee + $serviceFee;

    return [
        'ruangan' => $room,
        'draft' => $draft,
        'mulai' => $start,
        'selesai' => $end,
        'jumlah_peserta' => (int) $participants,
        'keperluan' => $keperluan,
        'jenis_durasi' => $type,
        'jenis_sesi' => $sessionType,
        'periode_sesi' => $sessionPeriod,
        'jam' => $hours,
        'jumlah_hari' => $days,
        'tarif' => $rateSnapshot,
        'tarif_unit' => $rateUnit,
        'rental' => $rental,
        'rental_label' => $rentalLabel,
        'diskon_persen' => $discountPercent,
        'nilai_diskon' => $discountAmount,
        'biaya_addon' => $addonTotal,
        'biaya_konsumsi' => $consumptionTotal,
        'corkage_fee' => $corkageFee,
        'corkage_fee_snapshot' => $corkageFeeSnapshot,
        'vendor_policy' => $vendorPolicy,
        'biaya_layanan' => $serviceFee,
        'items' => $items,
        'perlu_penawaran' => $needsQuote,
        'total' => $knownTotal,
    ];
}

/** @return array{id_booking:int,kode:string,total_biaya:int,jam:int,perlu_penawaran:bool} */
function pemesanan_varian_buat(PDO $pdo, int $idUser, array $input): array
{
    $draft = pemesanan_varian_bersihkan_draf($input);
    $idRoom = pemesanan_integer($draft['id_room']);
    if ($idRoom === false) {
        throw new ValidasiPemesananException(['id_room' => 'Ruangan tidak valid.']);
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id_room FROM room WHERE id_room = ? FOR UPDATE');
        $stmt->execute([$idRoom]);
        if (!$stmt->fetchColumn()) {
            throw new ValidasiPemesananException(['id_room' => 'Ruangan tidak ditemukan.']);
        }

        $preview = pemesanan_varian_pratinjau($pdo, $input, true);
        $start = $preview['mulai'];
        $end = $preview['selesai'];
        $type = $preview['jenis_durasi'];
        $hours = $preview['jam'];
        $room = $preview['ruangan'];
        $kode = 'VL-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $stmt = $pdo->prepare(
            'INSERT INTO booking
                (kode, id_user, id_room, jenis_durasi, jenis_sesi, periode_sesi,
                 mulai, selesai, jumlah_peserta, total_biaya, status, alasan_penolakan,
                 keperluan, jumlah_jam, jumlah_hari, harga_per_jam_snapshot,
                 harga_per_sesi_snapshot, harga_per_hari_snapshot, nilai_sewa_snapshot,
                 diskon_persen_snapshot, nilai_diskon_snapshot, biaya_layanan_snapshot,
                 biaya_addon_snapshot, biaya_konsumsi_snapshot, corkage_fee_snapshot,
                 perlu_penawaran, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'Menunggu\', NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([
            $kode,
            $idUser,
            (int) $room['id_room'],
            $type,
            $preview['jenis_sesi'] !== '' ? $preview['jenis_sesi'] : null,
            $preview['periode_sesi'] !== '' ? $preview['periode_sesi'] : null,
            $start->format('Y-m-d H:i:s'),
            $end->format('Y-m-d H:i:s'),
            $preview['jumlah_peserta'],
            $preview['total'],
            $preview['keperluan'],
            $hours,
            $preview['jumlah_hari'],
            $type === 'per_jam' ? number_format((float) $room['harga_per_jam'], 2, '.', '') : null,
            $type === 'per_sesi' && $preview['jenis_sesi'] === 'half_day' ? number_format((float) $room['harga_per_sesi'], 2, '.', '') : null,
            $type === 'multi_hari' || ($type === 'per_sesi' && $preview['jenis_sesi'] === 'full_day')
                ? number_format((float) $room['harga_per_hari'], 2, '.', '') : null,
            number_format((float) $preview['rental'], 2, '.', ''),
            $preview['diskon_persen'],
            number_format((float) $preview['nilai_diskon'], 2, '.', ''),
            number_format((float) $preview['biaya_layanan'], 2, '.', ''),
            number_format((float) $preview['biaya_addon'], 2, '.', ''),
            number_format((float) $preview['biaya_konsumsi'], 2, '.', ''),
            $preview['corkage_fee_snapshot'] === null ? null : number_format((float) $preview['corkage_fee_snapshot'], 2, '.', ''),
            $preview['perlu_penawaran'] ? 1 : 0,
        ]);
        $idBooking = (int) $pdo->lastInsertId();

        $itemStmt = $pdo->prepare(
            'INSERT INTO booking_item
                (id_booking, id_addon, id_room_addon, id_package, jenis, nama_snapshot, jumlah,
                 satuan_snapshot, harga_satuan_snapshot, subtotal_snapshot, perlu_penawaran, metadata)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($preview['items'] as $item) {
            $itemStmt->execute([
                $idBooking,
                $item['id_addon'] ?? null,
                $item['id_room_addon'],
                $item['id_package'],
                $item['jenis'],
                $item['nama'],
                $item['jumlah'],
                $item['satuan'],
                $item['harga_satuan'] === null ? null : number_format((float) $item['harga_satuan'], 2, '.', ''),
                $item['subtotal'] === null ? null : number_format((float) $item['subtotal'], 2, '.', ''),
                $item['perlu_penawaran'] ? 1 : 0,
                $item['metadata'] === null ? null : json_encode($item['metadata'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        }

        $catatan = $preview['perlu_penawaran']
            ? 'Permintaan pemesanan dibuat; harga opsi dan validasi pilihan ditinjau Admin.'
            : 'Permintaan pemesanan dibuat.';
        $stmt = $pdo->prepare(
            "INSERT INTO booking_status_log
                (id_booking, status_lama, status_baru, id_pelaku, pelaku, catatan, dibaca, created_at)
             VALUES (?, NULL, 'Menunggu', ?, 'Pengguna', ?, 1, NOW())"
        );
        $stmt->execute([$idBooking, $idUser, $catatan]);
        $pdo->commit();

        unset($_SESSION['draf_pemesanan'], $_SESSION['tujuan_setelah_masuk'], $_SESSION['pemesanan_konfirmasi']);
        return [
            'id_booking' => $idBooking,
            'kode' => $kode,
            'total_biaya' => $preview['total'],
            'jam' => $hours,
            'perlu_penawaran' => (bool) $preview['perlu_penawaran'],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
