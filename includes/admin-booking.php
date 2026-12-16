<?php
declare(strict_types=1);

function admin_pemesanan_minta_admin(): void
{
    auth_require();
    if (!is_admin_role()) {
        http_response_code(403);
        exit('Halaman ini hanya tersedia untuk Admin.');
    }
}

/** @return list<string> */
function admin_pemesanan_alasan_penolakan(): array
{
    return [
        'Jadwal ruangan bentrok',
        'Stok add-on tidak mencukupi',
        'Ruangan dalam pemeliharaan',
        'Keperluan tidak sesuai ketentuan',
        'Lainnya',
    ];
}

function admin_pemesanan_ambil(PDO $pdo, int $idBooking, bool $kunci = false): ?array
{
    $sql =
        'SELECT b.*, p.id_payment, p.nominal AS nominal_pembayaran,
                p.status AS status_pembayaran, p.batas_bayar, p.lunas_at,
                u.nama_lengkap AS nama_pemesan, u.email AS email_pemesan,
                r.nama AS nama_ruangan, r.kapasitas AS kapasitas_ruangan,
                r.status AS status_ruangan, r.aktif AS aktif_ruangan,
                r.vendor_luar_diizinkan, r.corkage_fee
         FROM booking b
         LEFT JOIN booking_payment p ON p.id_booking = b.id_booking
         JOIN users u ON u.id_user = b.id_user
         JOIN room r ON r.id_room = b.id_room
         WHERE b.id_booking = ? LIMIT 1';
    if ($kunci) {
        $sql .= ' FOR UPDATE';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idBooking]);
    $booking = $stmt->fetch();

    return $booking ?: null;
}

/** @return list<array<string, mixed>> */
function admin_pemesanan_item(PDO $pdo, int $idBooking, bool $kunci = false): array
{
    $sql =
        'SELECT id_booking_item, id_addon, id_room_addon, id_package, jenis, nama_snapshot,
                jumlah, satuan_snapshot, harga_satuan_snapshot,
                subtotal_snapshot, perlu_penawaran, metadata
         FROM booking_item WHERE id_booking = ? ORDER BY id_booking_item';
    if ($kunci) {
        $sql .= ' FOR UPDATE';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idBooking]);

    return $stmt->fetchAll();
}

/** @param list<array<string, mixed>> $items @return list<string> */
function admin_pemesanan_periksa(PDO $pdo, array $booking, array $items, bool $kunci = false): array
{
    $blokir = [];
    $idBooking = (int) $booking['id_booking'];
    $idRoom = (int) $booking['id_room'];
    $idPeserta = max(0, (int) $booking['jumlah_peserta']);

    if (strtolower((string) $booking['status_ruangan']) !== 'tersedia') {
        $blokir[] = 'Ruangan tidak berstatus Tersedia.';
    }
    if (!(bool) ($booking['aktif_ruangan'] ?? true)) {
        $blokir[] = 'Ruangan sudah dinonaktifkan untuk pemesanan baru.';
    }
    if ((int) $booking['kapasitas_ruangan'] < $idPeserta) {
        $blokir[] = 'Jumlah peserta melebihi kapasitas ruangan.';
    }

    $mulai = strtotime((string) $booking['mulai']);
    $selesai = strtotime((string) $booking['selesai']);
    if ($mulai === false || $selesai === false || $mulai <= time() || $selesai <= $mulai) {
        $blokir[] = 'Waktu pemesanan sudah dimulai atau tidak valid.';
    } else {
        $stmt = $pdo->prepare(
            "SELECT kode FROM booking
             WHERE id_room = ? AND id_booking <> ? AND status = 'Disetujui'
               AND mulai < ? AND selesai > ?
             ORDER BY mulai ASC LIMIT 1"
        );
        $stmt->execute([
            $idRoom,
            $idBooking,
            (string) $booking['selesai'],
            (string) $booking['mulai'],
        ]);
        $kodeBentrok = $stmt->fetchColumn();
        if ($kodeBentrok !== false) {
            $blokir[] = 'Jadwal bertabrakan dengan pemesanan #' . (string) $kodeBentrok . '.';
        }
    }

    $vendorLuarDipilih = false;
    $jumlahPerAddon = [];
    $namaAddon = [];
    $policyVendor = layanan_vendor_kebijakan($pdo, $booking, (string) ($booking['created_at'] ?? ''));
    foreach ($items as $item) {
        $jenis = (string) $item['jenis'];
        $jumlah = max(0, (int) $item['jumlah']);

        if ($jenis === 'vendor_luar') {
            $vendorLuarDipilih = true;
        }
        if ($jenis === 'konsumsi' && $jumlah > $idPeserta) {
            $blokir[] = 'Jumlah porsi ' . (string) $item['nama_snapshot'] . ' melebihi jumlah peserta.';
        }
        if ($jenis === 'konsumsi') {
            $idPaket = filter_var($item['id_package'] ?? null, FILTER_VALIDATE_INT);
            if ($idPaket === false || $idPaket === null) {
                $blokir[] = 'Data paket konsumsi ' . (string) $item['nama_snapshot'] . ' tidak valid.';
            } else {
                // Paket yang dinonaktifkan tetap dapat ditinjau untuk booking yang sudah dibuat.
                $sqlPaket = 'SELECT id_package FROM consumption_package WHERE id_package = ? LIMIT 1';
                if ($kunci) {
                    $sqlPaket .= ' FOR UPDATE';
                }
                $stmt = $pdo->prepare($sqlPaket);
                $stmt->execute([(int) $idPaket]);
                if ($stmt->fetchColumn() === false) {
                    $blokir[] = 'Paket konsumsi ' . (string) $item['nama_snapshot'] . ' tidak lagi tersedia.';
                }
            }
        }
        if ($jenis === 'addon') {
            $idAddon = filter_var($item['id_addon'] ?? null, FILTER_VALIDATE_INT);
            if ($idAddon !== false && $idAddon !== null) {
                $kunciAddon = 'global:' . (int) $idAddon;
                $jumlahPerAddon[$kunciAddon] = ($jumlahPerAddon[$kunciAddon] ?? 0) + $jumlah;
                $namaAddon[$kunciAddon] = (string) $item['nama_snapshot'];
                continue;
            }

            $idAddonLama = filter_var($item['id_room_addon'] ?? null, FILTER_VALIDATE_INT);
            if ($idAddonLama === false || $idAddonLama === null) {
                $blokir[] = 'Data add-on ' . (string) $item['nama_snapshot'] . ' tidak lagi tersedia.';
                continue;
            }
            $kunciAddon = 'ruang:' . (int) $idAddonLama . ':' . $idRoom;
            $jumlahPerAddon[$kunciAddon] = ($jumlahPerAddon[$kunciAddon] ?? 0) + $jumlah;
            $namaAddon[$kunciAddon] = (string) $item['nama_snapshot'];
        }
    }

    if ($vendorLuarDipilih) {
        $vendorDiizinkanSnapshot = null;
        foreach ($items as $item) {
            if ((string) $item['jenis'] !== 'vendor_luar') {
                continue;
            }
            $metadata = is_array($item['metadata'] ?? null)
                ? $item['metadata']
                : json_decode((string) ($item['metadata'] ?? ''), true);
            if (is_array($metadata) && array_key_exists('vendor_allowed_snapshot', $metadata)) {
                $vendorDiizinkanSnapshot = (bool) $metadata['vendor_allowed_snapshot'];
            }
            break;
        }
        if ($vendorDiizinkanSnapshot === false
            || ($vendorDiizinkanSnapshot === null && !(bool) $policyVendor['diizinkan'])) {
            $blokir[] = 'Vendor luar tidak diizinkan berdasarkan kebijakan saat pemesanan dibuat.';
        }
    }

    if ($mulai !== false && $selesai !== false && $selesai > $mulai) {
        foreach ($jumlahPerAddon as $kunciAddon => $jumlahDiminta) {
            if (str_starts_with($kunciAddon, 'global:')) {
                $idAddon = (int) substr($kunciAddon, strlen('global:'));
                $sqlAddon = 'SELECT stok_total, stok_tak_terbatas FROM service_addon WHERE id_addon = ? LIMIT 1';
                if ($kunci) {
                    $sqlAddon .= ' FOR UPDATE';
                }
                $stmt = $pdo->prepare($sqlAddon);
                $stmt->execute([$idAddon]);
                $addon = $stmt->fetch();
                if (!$addon) {
                    $blokir[] = 'Add-on ' . ($namaAddon[$kunciAddon] ?? 'pilihan') . ' tidak lagi tersedia.';
                    continue;
                }
                if ((bool) $addon['stok_tak_terbatas']) {
                    continue;
                }
                $sqlStok =
                    "SELECT COALESCE(SUM(bi.jumlah), 0)
                     FROM booking_item bi
                     JOIN booking b ON b.id_booking = bi.id_booking
                     WHERE bi.id_addon = ? AND b.id_booking <> ? AND b.status = 'Disetujui'
                       AND b.mulai < ? AND b.selesai > ?";
                if ($kunci) {
                    // Approval uses a current read after locking the shared inventory row.
                    $sqlStok .= ' FOR UPDATE';
                }
                $stmt = $pdo->prepare($sqlStok);
                $stmt->execute([$idAddon, $idBooking, (string) $booking['selesai'], (string) $booking['mulai']]);
                $stokTotal = (int) $addon['stok_total'];
            } else {
                [, $idAddonLama, $idRoomLama] = explode(':', $kunciAddon);
                $sqlAddon = 'SELECT stok_total, aktif FROM room_addon WHERE id_room_addon = ? AND id_room = ? LIMIT 1';
                if ($kunci) {
                    $sqlAddon .= ' FOR UPDATE';
                }
                $stmt = $pdo->prepare($sqlAddon);
                $stmt->execute([(int) $idAddonLama, (int) $idRoomLama]);
                $addon = $stmt->fetch();
                if (!$addon) {
                    $blokir[] = 'Add-on ' . ($namaAddon[$kunciAddon] ?? 'pilihan') . ' tidak lagi tersedia.';
                    continue;
                }
                $sqlStok =
                    "SELECT COALESCE(SUM(bi.jumlah), 0)
                     FROM booking_item bi
                     JOIN booking b ON b.id_booking = bi.id_booking
                     WHERE bi.id_room_addon = ? AND b.id_booking <> ? AND b.status = 'Disetujui'
                       AND b.mulai < ? AND b.selesai > ?";
                if ($kunci) {
                    $sqlStok .= ' FOR UPDATE';
                }
                $stmt = $pdo->prepare($sqlStok);
                $stmt->execute([(int) $idAddonLama, $idBooking, (string) $booking['selesai'], (string) $booking['mulai']]);
                $stokTotal = (int) $addon['stok_total'];
            }
            $stokTersedia = max(0, $stokTotal - (int) $stmt->fetchColumn());
            if ($jumlahDiminta > $stokTersedia) {
                $blokir[] = 'Stok ' . ($namaAddon[$kunciAddon] ?? 'add-on')
                    . ' lintas ruangan untuk periode ini hanya tersisa ' . $stokTersedia . '.';
            }
        }
    }

    return array_values(array_unique($blokir));
}

/**
 * Item yang harus mendapat harga final dari Admin. Vendor luar sengaja tidak
 * billable; biaya vendor dibayar langsung, sedangkan corkage adalah item terpisah.
 *
 * @param list<array<string, mixed>> $items
 * @return list<array<string, mixed>>
 */
function admin_pemesanan_item_perlu_harga(array $items): array
{
    return array_values(array_filter($items, static function (array $item): bool {
        $jenis = (string) $item['jenis'];
        if (in_array($jenis, ['addon', 'custom_addon'], true)) {
            return true;
        }

        return in_array($jenis, ['konsumsi', 'corkage'], true)
            && $item['harga_satuan_snapshot'] === null;
    }));
}
