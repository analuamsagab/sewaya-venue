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
            'varian' => 'completed',
            'pembaruan' => 'Pemesanan selesai digunakan',
        ],
        'Berlangsung' => [
            'varian' => 'in-progress',
            'pembaruan' => 'Pemesanan sedang berlangsung',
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

function pil_status_pembayaran(?string $status): string
{
    if ($status === null || $status === '') {
        return '<span class="pill pill--muted">—</span>';
    }

    $varian = match ($status) {
        'Lunas' => 'approved',
        'Belum Dibayar', 'Menunggu Pembayaran' => 'pending',
        default => 'cancelled',
    };

    return '<span class="pill pill--' . $varian . '">' . e($status) . '</span>';
}
