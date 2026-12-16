<?php
declare(strict_types=1);

/** @return list<string> */
function rating_aspek_tersedia(): array
{
    return [
        'Ruangan bersih',
        'AC sejuk',
        'Proyektor lancar',
        'Wi-Fi stabil',
        'Pencahayaan nyaman',
        'Petugas ramah',
        'Proses check-in lancar',
    ];
}

/** @return list<string> */
function rating_aspek_validasi(mixed $aspek): array
{
    if (!is_array($aspek)) {
        return [];
    }

    $valid = rating_aspek_tersedia();
    $hasil = [];
    foreach ($aspek as $item) {
        if (is_string($item) && in_array($item, $valid, true) && !in_array($item, $hasil, true)) {
            $hasil[] = $item;
        }
    }

    return $hasil;
}

function rating_label(int $nilai): string
{
    return match ($nilai) {
        1 => 'Kurang memuaskan',
        2 => 'Perlu ditingkatkan',
        3 => 'Cukup memuaskan',
        4 => 'Memuaskan',
        5 => 'Sangat memuaskan',
        default => 'Belum dinilai',
    };
}

/** Mengubah nilai rating menjadi elemen presentasi yang konsisten. */
function rating_bintang(int $nilai, string $kelas = ''): string
{
    $nilai = max(0, min(5, $nilai));
    $kelasAman = $kelas === '' ? '' : ' ' . e($kelas);

    return '<span class="rating-stars-display' . $kelasAman . '" aria-label="Rating ' . $nilai . ' dari 5">'
        . str_repeat('★', $nilai) . str_repeat('☆', 5 - $nilai)
        . '</span>';
}
