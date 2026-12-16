<?php
declare(strict_types=1);

/**
 * Kerangka HTML. Setiap halaman memanggil halaman_mulai() lalu halaman_selesai().
 */
function halaman_mulai(string $judul, string $kelasBody = '', array $stylesheet = []): void
{
    $stylesheet = array_merge(
        ['/assets/css/tokens.css', '/assets/css/base.css', '/assets/css/layout.css'],
        $stylesheet
    );
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($judul) ?> &middot; <?= e(nama_aplikasi()) ?></title>
    <?php foreach ($stylesheet as $berkas): ?>
    <link rel="stylesheet" href="<?= e(asset($berkas)) ?>">
    <?php endforeach; ?>
</head>
<body<?= $kelasBody !== '' ? ' class="' . e($kelasBody) . '"' : '' ?>>
    <?php
}

function halaman_selesai(): void
{
    ?>
    <div class="toast-region" data-toast-region aria-live="polite" aria-atomic="false">
        <?= toast_render() ?>
    </div>
    <script src="<?= e(asset('/assets/js/app.js')) ?>"></script>
</body>
</html>
    <?php
}

function toast_queue(string $varian, string $pesan): void
{
    $GLOBALS['velora_toast_queue'][] = [
        'variant' => in_array($varian, ['success', 'error', 'info'], true) ? $varian : 'info',
        'message' => $pesan,
    ];
}

function toast_render(): string
{
    foreach (['success', 'error', 'info'] as $kunci) {
        $pesan = flash_get($kunci);
        if ($pesan !== null) {
            toast_queue($kunci, $pesan);
        }
    }

    $antrean = $GLOBALS['velora_toast_queue'] ?? [];
    $GLOBALS['velora_toast_queue'] = [];
    $html = '';

    foreach ($antrean as $toast) {
        $varian = (string) ($toast['variant'] ?? 'info');
        $ikon = match ($varian) {
            'success' => 'check',
            'error' => 'circle-alert',
            default => 'info',
        };
        $html .= '<div class="toast toast--' . e($varian) . '" role="status" data-toast>';
        $html .= '<span class="toast__icon">' . ikon($ikon, 'icon icon--sm') . '</span>';
        $html .= '<p class="toast__message">' . e((string) ($toast['message'] ?? '')) . '</p>';
        $html .= '<button class="toast__close" type="button" aria-label="Tutup notifikasi" data-toast-close>'
            . ikon('x', 'icon icon--sm') . '</button>';
        $html .= '</div>';
    }

    return $html;
}

function flash_render(): string
{
    foreach (['success', 'error', 'info'] as $kunci) {
        $pesan = flash_get($kunci);
        if ($pesan !== null) {
            toast_queue($kunci, $pesan);
        }
    }

    return '';
}
