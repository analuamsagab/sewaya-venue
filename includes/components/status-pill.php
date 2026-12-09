<?php
declare(strict_types=1);

/** @return array{varian: string, pembaruan: string} */
function meta_status_pemesanan(string $status): array
{
    return match ($status) {
        'Disetujui' => [
            'varian' => 'approved',
            'pembaruan' => 'Pemesanan Anda disetujui',
        ],
        'Menunggu' => [
            'varian' => 'pending',
            'pembaruan' => 'Pemesanan sedang ditinjau',
        ],
        'Ditolak' => [
            'varian' => 'rejected',
            'pembaruan' => 'Pemesanan Anda ditolak',
        ],
        'Dibatalkan' => [
            'varian' => 'cancelled',
            'pembaruan' => 'Pemesanan dibatalkan',
        ],
        'Selesai' => [
            'varian' => 'approved',
            'pembaruan' => 'Pemesanan Anda selesai',
        ],
        default => [
            'varian' => 'cancelled',
            'pembaruan' => 'Status pemesanan diperbarui',
        ],
    };
}

function judul_pembaruan_pemesanan(string $status): string
{
    return meta_status_pemesanan($status)['pembaruan'];
}

function pil_status(string $status): string
{
    $variasi = meta_status_pemesanan($status)['varian'];

    return '<span class="pill pill--' . $variasi . '">' . e($status) . '</span>';
}
