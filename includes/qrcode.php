<?php
declare(strict_types=1);

/**
 * QR Code Model 2, version 5-L, byte mode. Batas payload 106 byte.
 * Dibuat lokal agar token simulasi tidak dikirim ke layanan QR pihak ketiga.
 */
/** @return array<int, array<int, bool|null>> */
function velora_qr_matrix(string $teks): array
{
    $panjang = strlen($teks);
    if ($panjang < 1 || $panjang > 106 || preg_match('/^[\x20-\x7E]+$/D', $teks) !== 1) {
        throw new InvalidArgumentException('Tautan QR harus berupa ASCII dan maksimal 106 byte.');
    }

    $data = [];
    velora_qr_tambah_bit($data, 0b0100, 4);
    velora_qr_tambah_bit($data, $panjang, 8);
    for ($i = 0; $i < $panjang; $i++) {
        velora_qr_tambah_bit($data, ord($teks[$i]), 8);
    }

    $kapasitasBit = 108 * 8;
    for ($i = 0, $akhir = min(4, $kapasitasBit - count($data)); $i < $akhir; $i++) {
        $data[] = 0;
    }
    while (count($data) % 8 !== 0) {
        $data[] = 0;
    }

    $byteData = [];
    for ($i = 0; $i < count($data); $i += 8) {
        $byte = 0;
        for ($j = 0; $j < 8; $j++) {
            $byte = ($byte << 1) | $data[$i + $j];
        }
        $byteData[] = $byte;
    }
    for ($pad = 0xEC; count($byteData) < 108; $pad = $pad === 0xEC ? 0x11 : 0xEC) {
        $byteData[] = $pad;
    }

    $codewords = array_merge($byteData, velora_qr_reed_solomon($byteData, 26));
    $bitstream = [];
    foreach ($codewords as $byte) {
        velora_qr_tambah_bit($bitstream, $byte, 8);
    }

    $ukuran = 37;
    $matrix = array_fill(0, $ukuran, array_fill(0, $ukuran, null));
    velora_qr_gambar_pola($matrix);
    velora_qr_cadangkan_format($matrix);

    $koordinatData = [];
    $indeksBit = 0;
    $arahNaik = true;
    for ($kolom = $ukuran - 1; $kolom > 0; $kolom -= 2) {
        if ($kolom === 6) {
            $kolom--;
        }
        for ($langkah = 0; $langkah < $ukuran; $langkah++) {
            $baris = $arahNaik ? $ukuran - 1 - $langkah : $langkah;
            for ($sisi = 0; $sisi < 2; $sisi++) {
                $x = $kolom - $sisi;
                if ($matrix[$baris][$x] !== null) {
                    continue;
                }
                // Version 5 memiliki 7 modul remainder setelah 134 codeword.
                // Modul remainder itu wajib bernilai 0 dan bukan ECC/data byte.
                $matrix[$baris][$x] = ($bitstream[$indeksBit] ?? 0) === 1;
                $koordinatData[] = [$baris, $x];
                $indeksBit++;
            }
        }
        $arahNaik = !$arahNaik;
    }

    $terbaik = null;
    $nilaiTerbaik = PHP_INT_MAX;
    for ($mask = 0; $mask < 8; $mask++) {
        $kandidat = $matrix;
        foreach ($koordinatData as [$baris, $kolom]) {
            if (velora_qr_mask($mask, $baris, $kolom)) {
                $kandidat[$baris][$kolom] = !$kandidat[$baris][$kolom];
            }
        }
        velora_qr_tulis_format($kandidat, $mask);
        $nilai = velora_qr_penalti($kandidat);
        if ($nilai < $nilaiTerbaik) {
            $nilaiTerbaik = $nilai;
            $terbaik = $kandidat;
        }
    }

    if (!is_array($terbaik) || $indeksBit < count($bitstream)) {
        throw new RuntimeException('Gagal membentuk matriks QR.');
    }

    return $terbaik;
}

function velora_qr_svg(string $teks, string $label = 'Kode QR simulasi VELORA'): string
{
    $terbaik = velora_qr_matrix($teks);
    $ukuran = count($terbaik);
    $quietZone = 4;
    $ukuranSvg = $ukuran + ($quietZone * 2);
    $jalur = [];
    foreach ($terbaik as $baris => $kolomData) {
        foreach ($kolomData as $kolom => $gelap) {
            if ($gelap) {
                $x = $kolom + $quietZone;
                $y = $baris + $quietZone;
                $jalur[] = 'M' . $x . ' ' . $y . 'h1v1h-1z';
            }
        }
    }

    return '<svg class="qris-code__svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '
        . $ukuranSvg . ' ' . $ukuranSvg . '" role="img" aria-label="' . e($label) . '" shape-rendering="crispEdges">'
        . '<path fill="currentColor" d="' . implode('', $jalur) . '"/></svg>';
}

/** Membuat PNG QR lokal tanpa ekstensi GD atau layanan pihak ketiga. */
function velora_qr_png(string $teks, int $skala = 6): string
{
    if (!function_exists('gzcompress')) {
        throw new RuntimeException('Ekstensi zlib diperlukan untuk membuat PNG QR.');
    }
    $skala = max(3, min(12, $skala));
    $matrix = velora_qr_matrix($teks);
    $quietZone = 4;
    $ukuranModul = count($matrix) + ($quietZone * 2);
    $ukuranGambar = $ukuranModul * $skala;
    $piksel = '';

    for ($y = 0; $y < $ukuranGambar; $y++) {
        $barisModul = intdiv($y, $skala) - $quietZone;
        $baris = "\0"; // filter PNG: None
        for ($x = 0; $x < $ukuranGambar; $x++) {
            $kolomModul = intdiv($x, $skala) - $quietZone;
            $gelap = $barisModul >= 0
                && $barisModul < count($matrix)
                && $kolomModul >= 0
                && $kolomModul < count($matrix)
                && $matrix[$barisModul][$kolomModul];
            $baris .= $gelap ? "\0\0\0" : "\xff\xff\xff";
        }
        $piksel .= $baris;
    }

    $dataTerkompresi = gzcompress($piksel, 9);
    if (!is_string($dataTerkompresi)) {
        throw new RuntimeException('PNG QR tidak dapat dikompresi.');
    }

    $chunk = static function (string $jenis, string $data): string {
        $isi = $jenis . $data;

        return pack('N', strlen($data)) . $isi . pack('N', crc32($isi));
    };

    return "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', pack('NNCCCCC', $ukuranGambar, $ukuranGambar, 8, 2, 0, 0, 0))
        . $chunk('IDAT', $dataTerkompresi)
        . $chunk('IEND', '');
}

/** @param list<int> $bit */
function velora_qr_tambah_bit(array &$bit, int $nilai, int $jumlah): void
{
    for ($i = $jumlah - 1; $i >= 0; $i--) {
        $bit[] = ($nilai >> $i) & 1;
    }
}

function velora_qr_kali_gf(int $a, int $b): int
{
    $hasil = 0;
    while ($b > 0) {
        if (($b & 1) !== 0) {
            $hasil ^= $a;
        }
        $a <<= 1;
        if (($a & 0x100) !== 0) {
            $a ^= 0x11D;
        }
        $b >>= 1;
    }

    return $hasil;
}

/** @param list<int> $data @return list<int> */
function velora_qr_reed_solomon(array $data, int $jumlahEcc): array
{
    $generator = [1];
    $akar = 1;
    for ($i = 0; $i < $jumlahEcc; $i++) {
        $berikut = array_fill(0, count($generator) + 1, 0);
        foreach ($generator as $indeks => $koefisien) {
            $berikut[$indeks] ^= $koefisien;
            $berikut[$indeks + 1] ^= velora_qr_kali_gf($koefisien, $akar);
        }
        $generator = $berikut;
        $akar = velora_qr_kali_gf($akar, 2);
    }

    $sisa = array_merge($data, array_fill(0, $jumlahEcc, 0));
    for ($i = 0; $i < count($data); $i++) {
        $faktor = $sisa[$i];
        if ($faktor === 0) {
            continue;
        }
        foreach ($generator as $j => $koefisien) {
            $sisa[$i + $j] ^= velora_qr_kali_gf($koefisien, $faktor);
        }
    }

    return array_slice($sisa, count($data));
}

/** @param array<int, array<int, bool|null>> $matrix */
function velora_qr_gambar_pola(array &$matrix): void
{
    $ukuran = count($matrix);
    foreach ([[0, 0], [$ukuran - 7, 0], [0, $ukuran - 7]] as [$kiri, $atas]) {
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $x = $kiri + $dx;
                $y = $atas + $dy;
                if ($x < 0 || $x >= $ukuran || $y < 0 || $y >= $ukuran) {
                    continue;
                }
                $jarak = max(abs($dx - 3), abs($dy - 3));
                $matrix[$y][$x] = $jarak !== 2 && $jarak !== 4;
            }
        }
    }

    // Version 5 melewatkan pusat (6, 6), (30, 6), dan (6, 30)
    // karena bertumpuk dengan finder; pola yang tersisa berpusat di (30, 30).
    for ($dy = -2; $dy <= 2; $dy++) {
        for ($dx = -2; $dx <= 2; $dx++) {
            $matrix[30 + $dy][30 + $dx] = max(abs($dx), abs($dy)) !== 1;
        }
    }

    for ($i = 8; $i < $ukuran - 8; $i++) {
        if ($matrix[6][$i] === null) {
            $matrix[6][$i] = ($i % 2) === 0;
        }
        if ($matrix[$i][6] === null) {
            $matrix[$i][6] = ($i % 2) === 0;
        }
    }
}

/** @param array<int, array<int, bool|null>> $matrix */
function velora_qr_cadangkan_format(array &$matrix): void
{
    $ukuran = count($matrix);
    for ($i = 0; $i <= 5; $i++) {
        $matrix[$i][8] = false;
    }
    $matrix[7][8] = false;
    $matrix[8][8] = false;
    $matrix[8][7] = false;
    for ($i = 9; $i < 15; $i++) {
        $matrix[8][14 - $i] = false;
    }
    for ($i = 0; $i < 8; $i++) {
        $matrix[8][$ukuran - 1 - $i] = false;
    }
    for ($i = 8; $i < 15; $i++) {
        $matrix[$ukuran - 15 + $i][8] = false;
    }
    $matrix[$ukuran - 8][8] = false;
}

function velora_qr_mask(int $mask, int $baris, int $kolom): bool
{
    return match ($mask) {
        0 => (($baris + $kolom) % 2) === 0,
        1 => ($baris % 2) === 0,
        2 => ($kolom % 3) === 0,
        3 => (($baris + $kolom) % 3) === 0,
        4 => ((int) floor($baris / 2) + (int) floor($kolom / 3)) % 2 === 0,
        5 => (($baris * $kolom) % 2) + (($baris * $kolom) % 3) === 0,
        6 => (((($baris * $kolom) % 2) + (($baris * $kolom) % 3)) % 2) === 0,
        default => (((($baris + $kolom) % 2) + (($baris * $kolom) % 3)) % 2) === 0,
    };
}

/** @param array<int, array<int, bool|null>> $matrix */
function velora_qr_tulis_format(array &$matrix, int $mask): void
{
    $ukuran = count($matrix);
    $data = (0b01 << 3) | $mask;
    $sisa = $data << 10;
    for ($i = 14; $i >= 10; $i--) {
        if ((($sisa >> $i) & 1) !== 0) {
            $sisa ^= 0x537 << ($i - 10);
        }
    }
    $format = (($data << 10) | $sisa) ^ 0x5412;

    for ($i = 0; $i <= 5; $i++) {
        $matrix[$i][8] = (($format >> $i) & 1) !== 0;
    }
    $matrix[7][8] = (($format >> 6) & 1) !== 0;
    $matrix[8][8] = (($format >> 7) & 1) !== 0;
    $matrix[8][7] = (($format >> 8) & 1) !== 0;
    for ($i = 9; $i < 15; $i++) {
        $matrix[8][14 - $i] = (($format >> $i) & 1) !== 0;
    }
    for ($i = 0; $i < 8; $i++) {
        $matrix[8][$ukuran - 1 - $i] = (($format >> $i) & 1) !== 0;
    }
    for ($i = 8; $i < 15; $i++) {
        $matrix[$ukuran - 15 + $i][8] = (($format >> $i) & 1) !== 0;
    }
    $matrix[$ukuran - 8][8] = true;
}

/** @param array<int, array<int, bool|null>> $matrix */
function velora_qr_penalti(array $matrix): int
{
    $ukuran = count($matrix);
    $penalti = 0;

    for ($arah = 0; $arah < 2; $arah++) {
        for ($tetap = 0; $tetap < $ukuran; $tetap++) {
            $run = 0;
            $warnaSebelumnya = null;
            $garis = [];
            for ($jalan = 0; $jalan < $ukuran; $jalan++) {
                $gelap = $arah === 0 ? $matrix[$tetap][$jalan] : $matrix[$jalan][$tetap];
                $garis[] = $gelap ? 1 : 0;
                if ($gelap === $warnaSebelumnya) {
                    $run++;
                    if ($run === 5) {
                        $penalti += 3;
                    } elseif ($run > 5) {
                        $penalti++;
                    }
                } else {
                    $warnaSebelumnya = $gelap;
                    $run = 1;
                }
            }
            $pola = implode('', $garis);
            $penalti += 40 * (substr_count($pola, '00001011101') + substr_count($pola, '10111010000'));
        }
    }

    for ($baris = 0; $baris < $ukuran - 1; $baris++) {
        for ($kolom = 0; $kolom < $ukuran - 1; $kolom++) {
            $warna = $matrix[$baris][$kolom];
            if ($warna === $matrix[$baris][$kolom + 1]
                && $warna === $matrix[$baris + 1][$kolom]
                && $warna === $matrix[$baris + 1][$kolom + 1]) {
                $penalti += 3;
            }
        }
    }

    $gelap = 0;
    foreach ($matrix as $baris) {
        foreach ($baris as $modul) {
            $gelap += $modul ? 1 : 0;
        }
    }
    $persentase = ($gelap * 100) / ($ukuran * $ukuran);
    $penalti += (int) floor(abs($persentase - 50) / 5) * 10;

    return $penalti;
}
