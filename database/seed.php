<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Seeder hanya boleh dijalankan dari CLI.\n");
}

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/includes/bootstrap.php';

$pdo = db();

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'denda_status_log', 'denda', 'laporan_status_log', 'laporan', 'rating', 'activity_log',
    'booking_payment_status_log', 'booking_payment', 'booking_item', 'booking_status_log',
    'booking', 'room_addon', 'service_addon', 'room_photo', 'room_log', 'consumption_package',
    'password_reset', 'users', 'room', 'role',
] as $tabel) {
    $pdo->exec("TRUNCATE TABLE `{$tabel}`");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$hash = password_hash('password', PASSWORD_DEFAULT);

$roles = [
    [1, 'User', ['dashboard.view', 'booking.create', 'booking.cancel', 'report.create', 'rating.create']],
    [2, 'Admin', ['dashboard.view', 'booking.approve', 'booking.reject', 'room.manage', 'report.manage', 'rating.view', 'activity.view']],
    [3, 'Superadmin', ['*']],
];
$stmt = $pdo->prepare('INSERT INTO role (id_role, nama_role, permission) VALUES (?, ?, ?)');
foreach ($roles as [$id, $nama, $permission]) {
    $stmt->execute([$id, $nama, json_encode($permission, JSON_UNESCAPED_UNICODE)]);
}

$users = [
    [1, 1, 'Aditya Pratama', 'aditya@velora.test', '081234567890', 'aktif'],
    [2, 2, 'Admin Velora', 'admin@velora.test', '081234567891', 'aktif'],
    [3, 3, 'Superadmin Velora', 'superadmin@velora.test', '081234567892', 'aktif'],
];
$stmt = $pdo->prepare(
    'INSERT INTO users (id_user, id_role, nama_lengkap, email, no_telp, password, status)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
);
foreach ($users as [$id, $role, $nama, $email, $telp, $status]) {
    $stmt->execute([$id, $role, $nama, $email, $telp, $hash, $status]);
}

$rooms = [
    [1, 'Arunika', 'Ruang rapat hangat dengan pencahayaan alami, cocok untuk rapat strategi dan presentasi tim.', 12, 'Ruang rapat', '2', 350000, 'room-arunika.jpg', 48, ['Wi-Fi', 'AC', 'Proyektor', 'Papan tulis'], 'tersedia'],
    [2, 'Nawasena', 'Aula serbaguna dengan proyektor besar dan tata letak fleksibel untuk workshop serta seminar.', 30, 'Workshop', '1', 600000, 'room-nawasena.jpg', 180, ['Wi-Fi', 'AC', 'Proyektor', 'Sound system', 'Panggung'], 'tersedia'],
    [3, 'Aksara', 'Ruang diskusi intim dengan meja bundar, ideal untuk sesi ide dan pertemuan kecil.', 8, 'Diskusi', '3', 250000, 'room-aksara.jpg', 24, ['Wi-Fi', 'AC', 'TV', 'Papan tulis'], 'tersedia'],
];
$stmt = $pdo->prepare(
    'INSERT INTO room
        (id_room, nama, deskripsi, kapasitas, kategori, lantai, harga_per_jam, foto, luas, fasilitas, status)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
foreach ($rooms as [$idRoom, $namaRoom, $deskripsi, $kapasitas, $kategori, $lantai, $harga, $foto, $luas, $fasilitas, $statusRoom]) {
    $stmt->execute([
        $idRoom, $namaRoom, $deskripsi, $kapasitas, $kategori, $lantai, $harga, $foto,
        $luas, json_encode($fasilitas, JSON_UNESCAPED_UNICODE), $statusRoom,
    ]);
}

$addonSeed = [
    ['Proyektor Tambahan', 'sesi', 150000, 3],
    ['Sound System', 'sesi', 200000, 2],
    ['Kursi Tambahan', 'kursi', 150000, 24],
];
$addonStmt = $pdo->prepare(
    'INSERT INTO room_addon (id_room, nama, satuan, harga_satuan, stok_total, aktif)
     VALUES (?, ?, ?, ?, ?, 1)'
);
foreach ($rooms as [$idRoom]) {
    foreach ($addonSeed as [$namaAddon, $satuan, $harga, $stok]) {
        $addonStmt->execute([$idRoom, $namaAddon, $satuan, $harga, $stok]);
    }
}

$globalAddonStmt = $pdo->prepare(
    'INSERT INTO service_addon
        (nama, kategori, deskripsi, harga_satuan, satuan, satuan_stok, stok_total,
         stok_tak_terbatas, tersedia, aktif, konflik_data, perlu_verifikasi)
     VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 1, 0, 1)'
);
foreach ($addonSeed as [$namaAddon, $satuan, $harga, $stok]) {
    $globalAddonStmt->execute([
        $namaAddon,
        'Belum dikategorikan',
        '',
        $harga,
        $satuan,
        $satuan,
        $stok * count($rooms),
    ]);
}

$packageStmt = $pdo->prepare('INSERT INTO consumption_package (nama, harga_per_porsi, aktif) VALUES (?, NULL, 1)');
foreach (['Makan Siang', 'Snack', 'Buah-Buahan', 'Air Mineral'] as $namaPaket) {
    $packageStmt->execute([$namaPaket]);
}

$pdo->exec(
    "DELETE FROM app_setting
     WHERE kunci IN ('vendor_allowed', 'vendor_loading_hours', 'vendor_unloading_hours',
                     'vendor_terms', 'vendor_corkage_fee', 'vendor_policy_configured_at')"
);
$pdo->prepare('INSERT INTO app_setting (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)')
    ->execute(['vendor_policy_configured', '0']);

/** Tanggal relatif supaya dashboard tetap relevan kapan pun demo dijalankan. */
$hari = static fn (int $offset): string => date('Y-m-d', strtotime(($offset >= 0 ? '+' : '') . $offset . ' day'));

$booking = [
    // kode, id_user, id_room, mulai, selesai, peserta, biaya, status, dibuat_detik_lalu
    ['VL-0257', 1, 1, $hari(-3) . ' 09:00:00', $hari(-3) . ' 12:00:00', 10, 1050000, 'Selesai', 432000],
    ['VL-0258', 1, 2, $hari(-6) . ' 13:00:00', $hari(-6) . ' 17:00:00', 25, 2400000, 'Selesai', 691200],
    ['VL-0259', 1, 3, $hari(-9) . ' 10:00:00', $hari(-9) . ' 12:00:00', 7, 500000, 'Selesai', 950400],
    ['VL-0261', 1, 1, $hari(1) . ' 09:00:00', $hari(1) . ' 12:00:00', 12, 1050000, 'Disetujui', 600],
    ['VL-0262', 1, 2, $hari(3) . ' 13:00:00', $hari(3) . ' 17:00:00', 30, 2400000, 'Menunggu', 3600],
    ['VL-0263', 1, 3, $hari(2) . ' 10:00:00', $hari(2) . ' 12:00:00', 8, 500000, 'Disetujui', 7200],
    ['VL-0264', 1, 1, $hari(5) . ' 08:00:00', $hari(5) . ' 16:00:00', 10, 2800000, 'Disetujui', 10800],
    ['VL-0265', 1, 2, $hari(7) . ' 09:00:00', $hari(7) . ' 15:00:00', 24, 3600000, 'Menunggu', 14400],
    ['VL-0266', 1, 3, $hari(8) . ' 13:00:00', $hari(8) . ' 16:00:00', 6, 750000, 'Disetujui', 18000],
    ['VL-0267', 1, 1, $hari(10) . ' 09:00:00', $hari(10) . ' 12:00:00', 9, 1050000, 'Disetujui', 21600],
    ['VL-0268', 1, 2, $hari(13) . ' 08:00:00', $hari(13) . ' 12:00:00', 20, 2400000, 'Ditolak', 25200],
    ['VL-0269', 1, 3, $hari(15) . ' 10:00:00', $hari(15) . ' 12:00:00', 5, 500000, 'Dibatalkan', 28800],
    ['VL-0270', 1, 1, $hari(17) . ' 13:00:00', $hari(17) . ' 17:00:00', 11, 1400000, 'Disetujui', 32400],
    ['VL-0271', 1, 2, $hari(20) . ' 09:00:00', $hari(20) . ' 16:00:00', 28, 4200000, 'Menunggu', 36000],
    ['VL-0272', 1, 3, $hari(23) . ' 08:00:00', $hari(23) . ' 11:00:00', 7, 750000, 'Disetujui', 39600],
];

$stmt = $pdo->prepare(
    'INSERT INTO booking
        (kode, id_user, id_room, jenis_durasi, mulai, selesai, jumlah_peserta,
         total_biaya, status, alasan_penolakan, keperluan, jumlah_jam,
         harga_per_jam_snapshot, disetujui_at, created_at, updated_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$tarifStmt = $pdo->prepare('SELECT harga_per_jam FROM room WHERE id_room = ?');
foreach ($booking as [$kode, $user, $room, $mulai, $selesai, $peserta, $biaya, $status, $detik]) {
    $dibuat = date('Y-m-d H:i:s', time() - $detik);
    $alasan = $status === 'Ditolak' ? 'Jadwal bertabrakan dengan pemesanan lain yang sudah disetujui.' : null;
    $tarifStmt->execute([$room]);
    $tarif = (float) $tarifStmt->fetchColumn();
    $jam = (int) ((strtotime($selesai) - strtotime($mulai)) / 3600);
    $biayaTerhitung = (int) round($tarif * $jam);
    if ($biaya !== $biayaTerhitung) {
        throw new RuntimeException("Biaya demo untuk {$kode} tidak sesuai dengan tarif per jam.");
    }
    $disetujuiAt = in_array($status, ['Disetujui', 'Selesai'], true) ? $dibuat : null;
    $stmt->execute([
        $kode, $user, $room, 'per_jam', $mulai, $selesai, $peserta,
        $biaya, $status, $alasan, 'Pemesanan demo', $jam,
        number_format($tarif, 2, '.', ''), $disetujuiAt, $dibuat, $dibuat,
    ]);
}

$stmt = $pdo->prepare('SELECT id_booking, kode, status FROM booking ORDER BY id_booking');
$stmt->execute();
$id = [];
foreach ($stmt->fetchAll() as $row) {
    $id[$row['kode']] = ['id' => (int) $row['id_booking'], 'status' => $row['status']];
}

$logs = [
    // id_booking, status_lama, status_baru, id_pelaku, pelaku, catatan, dibaca, detik_lalu
    [$id['VL-0257']['id'], null, 'Menunggu', 1, 'Pengguna', 'Permintaan pemesanan dibuat.', 1, 432000],
    [$id['VL-0257']['id'], 'Menunggu', 'Disetujui', 2, 'Admin', 'Pemesanan disetujui admin.', 1, 428400],
    [$id['VL-0257']['id'], 'Disetujui', 'Selesai', 2, 'Admin', 'Pemesanan ditandai selesai setelah penggunaan.', 1, 248400],
    [$id['VL-0258']['id'], null, 'Menunggu', 1, 'Pengguna', 'Permintaan pemesanan dibuat.', 1, 691200],
    [$id['VL-0258']['id'], 'Menunggu', 'Disetujui', 2, 'Admin', 'Pemesanan disetujui admin.', 1, 687600],
    [$id['VL-0258']['id'], 'Disetujui', 'Selesai', 2, 'Admin', 'Pemesanan ditandai selesai setelah penggunaan.', 1, 453600],
    [$id['VL-0259']['id'], null, 'Menunggu', 1, 'Pengguna', 'Permintaan pemesanan dibuat.', 1, 950400],
    [$id['VL-0259']['id'], 'Menunggu', 'Disetujui', 2, 'Admin', 'Pemesanan disetujui admin.', 1, 946800],
    [$id['VL-0259']['id'], 'Disetujui', 'Selesai', 2, 'Admin', 'Pemesanan ditandai selesai setelah penggunaan.', 1, 730800],
    [$id['VL-0261']['id'], 'Menunggu', 'Disetujui', 2, 'Admin', 'Pemesanan disetujui admin.', 0, 600],
    [$id['VL-0262']['id'], null, 'Menunggu', 1, 'Pengguna', 'Pemesanan sedang ditinjau.', 0, 3600],
    [$id['VL-0263']['id'], 'Menunggu', 'Disetujui', 2, 'Admin', 'Pemesanan disetujui admin.', 0, 7200],
    [$id['VL-0268']['id'], 'Menunggu', 'Ditolak', 2, 'Admin', 'Jadwal bertabrakan dengan pemesanan lain.', 1, 25200],
    [$id['VL-0269']['id'], 'Menunggu', 'Dibatalkan', 1, 'Pengguna', 'Dibatalkan oleh pengguna.', 1, 28800],
];

$stmt = $pdo->prepare(
    'INSERT INTO booking_status_log
        (id_booking, status_lama, status_baru, id_pelaku, pelaku, catatan, dibaca, created_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);
foreach ($logs as [$booking, $lama, $baru, $pelakuId, $pelaku, $catatan, $dibaca, $detik]) {
    $stmt->execute([
        $booking, $lama, $baru, $pelakuId, $pelaku, $catatan, $dibaca,
        date('Y-m-d H:i:s', time() - $detik),
    ]);
}

// Tagihan demo agar halaman Pembayaran Admin memiliki campuran status.
$pembayaranDemo = [
    ['VL-0257', 'Lunas'],
    ['VL-0258', 'Lunas'],
    ['VL-0259', 'Lunas'],
    ['VL-0261', 'Lunas'],
    ['VL-0263', 'Menunggu Pembayaran'],
    ['VL-0264', 'Belum Dibayar'],
    ['VL-0266', 'Lunas'],
    ['VL-0270', 'Belum Dibayar'],
    ['VL-0272', 'Belum Dibayar'],
];
$ambilBooking = $pdo->prepare('SELECT id_booking, id_room, total_biaya, mulai, selesai, created_at FROM booking WHERE kode = ?');
$simpanPembayaran = $pdo->prepare(
    'INSERT INTO booking_payment
        (id_booking, nominal, status, nama_merchant, batas_bayar, lunas_at, created_at, updated_at)
     VALUES (?, ?, ?, \'VELORA Demo\', ?, ?, ?, ?)'
);
$simpanLogPembayaran = $pdo->prepare(
    'INSERT INTO booking_payment_status_log
        (id_payment, status_lama, status_baru, id_pelaku, pelaku, catatan, dibaca, created_at)
     VALUES (?, ?, ?, ?, ?, ?, 1, ?)'
);
foreach ($pembayaranDemo as [$kode, $statusBayar]) {
    $ambilBooking->execute([$kode]);
    $barisBooking = $ambilBooking->fetch();
    if (!$barisBooking) {
        continue;
    }
    $dibuat = (string) $barisBooking['created_at'];
    $batas = date(
        'Y-m-d H:i:s',
        min(strtotime($dibuat) + 86400, strtotime((string) $barisBooking['mulai']))
    );
    $menunggu = date('Y-m-d H:i:s', min(strtotime($dibuat) + 600, time()));
    $lunas = $statusBayar === 'Lunas'
        ? date('Y-m-d H:i:s', min(strtotime($dibuat) + 7200, time()))
        : null;
    $simpanPembayaran->execute([
        (int) $barisBooking['id_booking'],
        number_format((float) $barisBooking['total_biaya'], 2, '.', ''),
        $statusBayar,
        $batas,
        $lunas,
        $dibuat,
        $lunas ?? $menunggu,
    ]);
    $idPayment = (int) $pdo->lastInsertId();
    $simpanLogPembayaran->execute([
        $idPayment, null, 'Belum Dibayar', null, 'Sistem',
        'Tagihan dibuat setelah pemesanan disetujui.', $dibuat,
    ]);
    if ($statusBayar !== 'Belum Dibayar') {
        $simpanLogPembayaran->execute([
            $idPayment, 'Belum Dibayar', 'Menunggu Pembayaran', 1, 'Pengguna',
            'Kode QRIS simulasi dibuat.', $menunggu,
        ]);
    }
    if ($statusBayar === 'Lunas') {
        $simpanLogPembayaran->execute([
            $idPayment, 'Menunggu Pembayaran', 'Lunas', 1, 'Pengguna',
            'Pembayaran simulasi berhasil.', $lunas,
        ]);
    }
}

// Rating demo hanya untuk pemesanan yang sudah Selesai.
$ratingDemo = [
    ['VL-0257', 5, ['Ruangan bersih', 'AC sejuk', 'Petugas ramah'], 'Ruangan nyaman dan bersih. Proses check-in cepat.'],
    ['VL-0258', 4, ['Wi-Fi stabil', 'Proyektor lancar', 'Proses check-in lancar'], 'Aula luas dan proyektor berfungsi baik. Wi-Fi sempat lambat.'],
    ['VL-0259', 3, ['Ruangan bersih', 'AC sejuk'], 'Ruangan rapi, tetapi kursi kurang untuk peserta tambahan.'],
];
$simpanRating = $pdo->prepare(
    'INSERT INTO rating (id_booking, id_user, id_room, nilai, aspek, ulasan, created_at)
     VALUES (?, 1, ?, ?, ?, ?, ?)'
);
foreach ($ratingDemo as [$kode, $nilai, $aspek, $ulasan]) {
    $ambilBooking->execute([$kode]);
    $barisBooking = $ambilBooking->fetch();
    if (!$barisBooking) {
        continue;
    }
    $simpanRating->execute([
        (int) $barisBooking['id_booking'],
        (int) $barisBooking['id_room'],
        $nilai,
        json_encode($aspek, JSON_UNESCAPED_UNICODE),
        $ulasan,
        date('Y-m-d H:i:s', strtotime((string) $barisBooking['selesai']) + 7200),
    ]);
}

profil_catat_aktivitas($pdo, [
    'id_user' => 2,
    'role' => 'Admin',
    'nama_lengkap' => 'Admin Velora',
], 'Pengaturan QRIS diperbarui', [
    'nama_merchant_sebelum' => 'VELORA Demo',
    'nama_merchant_sesudah' => 'VELORA Demo',
    'gambar_qris' => 'Tidak berubah',
]);

$jumlah = static fn (string $tabel): int => (int) $pdo->query("SELECT COUNT(*) FROM `{$tabel}`")->fetchColumn();

printf(
    "Seed selesai: %d role, %d user, %d ruangan, %d booking, %d log.\n",
    $jumlah('role'),
    $jumlah('users'),
    $jumlah('room'),
    $jumlah('booking'),
    $jumlah('booking_status_log')
);
