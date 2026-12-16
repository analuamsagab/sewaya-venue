<?php
declare(strict_types=1);

function admin_ruangan_layout_opsi(): array
{
    return [
        'teater' => 'Teater',
        'u_shape' => 'U-Shape',
        'kelas' => 'Kelas / Classroom',
        'banquet' => 'Banquet',
        'boardroom' => 'Boardroom',
        'cocktail' => 'Cocktail / Standing',
    ];
}

function admin_ruangan_layout_decode(mixed $json): array
{
    $data = is_array($json) ? $json : json_decode((string) $json, true);
    if (!is_array($data)) {
        return [];
    }

    $hasil = [];
    foreach (admin_ruangan_layout_opsi() as $kunci => $label) {
        $kapasitas = filter_var($data[$kunci] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($kapasitas !== false) {
            $hasil[$kunci] = (int) $kapasitas;
        }
    }

    return $hasil;
}

function admin_ruangan_foto_files(array $input): array
{
    if (!isset($input['name']) || !is_array($input['name'])) {
        return [];
    }

    $hasil = [];
    foreach ($input['name'] as $i => $nama) {
        $file = [
            'name' => is_string($nama) ? $nama : '',
            'type' => is_string($input['type'][$i] ?? null) ? $input['type'][$i] : '',
            'tmp_name' => is_string($input['tmp_name'][$i] ?? null) ? $input['tmp_name'][$i] : '',
            'error' => (int) ($input['error'][$i] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int) ($input['size'][$i] ?? 0),
        ];
        if ($file['error'] !== UPLOAD_ERR_NO_FILE) {
            $hasil[] = $file;
        }
    }

    return $hasil;
}

function admin_ruangan_foto_hapus_aman(string $path): bool
{
    if (preg_match('#\Auploads/ruangan/[a-f0-9]{32}\.(?:jpg|png|webp)\z#D', $path) !== 1) {
        return false;
    }

    $direktori = APP_ROOT . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'ruangan';
    $berkas = APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    if (is_link($direktori) || is_link($berkas)) {
        return false;
    }

    $direktoriAsli = realpath($direktori);
    $berkasAsli = realpath($berkas);
    if ($direktoriAsli === false || $berkasAsli === false || !is_file($berkasAsli)) {
        return false;
    }

    $awalan = rtrim($direktoriAsli, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    return str_starts_with($berkasAsli, $awalan) && unlink($berkasAsli);
}

/** @return list<array<string, mixed>> */
function admin_ruangan_jadwal_terdampak(PDO $pdo, int $idRoom, ?int $limit = 12, int $offset = 0): array
{
    $sql = "SELECT b.id_booking, b.kode, b.keperluan, b.mulai, b.selesai,
                u.nama_lengkap AS nama_pemesan
         FROM booking b
         JOIN users u ON u.id_user = b.id_user
         WHERE b.id_room = ? AND b.status = 'Disetujui' AND b.selesai > NOW()
         ORDER BY b.mulai ASC";
    if ($limit !== null) {
        $sql .= ' LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset);
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idRoom]);

    return $stmt->fetchAll();
}

function admin_ruangan_catat(
    PDO $pdo,
    int $idRoom,
    ?int $idAdmin,
    string $aksi,
    ?string $statusLama = null,
    ?string $statusBaru = null,
    ?int $aktifLama = null,
    ?int $aktifBaru = null,
    ?string $catatan = null
): void {
    $stmt = $pdo->prepare(
        'INSERT INTO room_log
            (id_room, id_admin, aksi, status_lama, status_baru, aktif_lama, aktif_baru, catatan)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $idRoom,
        $idAdmin,
        $aksi,
        $statusLama,
        $statusBaru,
        $aktifLama,
        $aktifBaru,
        $catatan === null ? null : mb_substr(trim($catatan), 0, 255),
    ]);
}
