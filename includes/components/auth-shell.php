<?php
declare(strict_types=1);

/**
 * Kerangka halaman auth dengan foto dan pesan brand di kiri, form di kanan.
 */
function auth_buka(
    string $kelas = '',
    string $judulVisual = 'Ruang untuk setiap cerita.',
    string $deskripsiVisual = 'Pesan ruang pilihan Anda dengan nyaman bersama VELORA.'
): void
{
    ?>
<div class="auth<?= $kelas !== '' ? ' ' . e($kelas) : '' ?>">
    <aside class="auth__media">
        <a class="brand auth__brand" href="<?= e(url('beranda')) ?>"><?= e(nama_aplikasi()) ?></a>
        <div class="auth__visual-copy">
            <h2><?= e($judulVisual) ?></h2>
            <span aria-hidden="true"></span>
            <p><?= e($deskripsiVisual) ?></p>
        </div>
    </aside>
    <main class="auth__panel">
        <div class="auth__inner">
            <div class="auth__content">
    <?php
}

function auth_tutup(): void
{
    ?>
            </div>
        </div>
    </main>
</div>
    <?php
}

function auth_judul(string $eyebrow, string $judul, string $lead = '', bool $garis = true): string
{
    $html = $eyebrow !== '' ? '<p class="auth__eyebrow">' . e($eyebrow) . '</p>' : '';
    $html .= '<h1 class="auth__title">' . e($judul) . '</h1>';

    if ($garis) {
        $html .= '<span class="auth__rule" aria-hidden="true"></span>';
    }
    if ($lead !== '') {
        $html .= '<p class="auth__lead">' . e($lead) . '</p>';
    }

    return $html;
}

function auth_alert(): string
{
    return '<div class="auth__flash">' . flash_render() . '</div>'
        . '<div class="alert alert--error" data-form-alert hidden></div>';
}
