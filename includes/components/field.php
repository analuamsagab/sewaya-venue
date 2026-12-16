<?php
declare(strict_types=1);

/**
 * Satu baris isian: label, input, hint. Semua teks di-escape di sini.
 */
function kolom_input(array $o): string
{
    $id          = (string) ($o['id'] ?? $o['name'] ?? '');
    $nama        = (string) ($o['name'] ?? $id);
    $tipe        = (string) ($o['tipe'] ?? 'text');
    $label       = (string) ($o['label'] ?? '');
    $nilai       = (string) ($o['nilai'] ?? '');
    $placeholder = (string) ($o['placeholder'] ?? '');
    $hint        = (string) ($o['hint'] ?? '');
    $autocomplete = (string) ($o['autocomplete'] ?? '');
    $wajib       = !empty($o['wajib']);
    $kelas       = 'field' . (!empty($o['kelas']) ? ' ' . $o['kelas'] : '');
    $validasi    = (string) ($o['validasi'] ?? '');
    $toggleSandi = !empty($o['toggle_sandi']) && $tipe === 'password';

    $atribut = ' id="' . e($id) . '" name="' . e($nama) . '" type="' . e($tipe) . '"';
    $atribut .= ' value="' . e($nilai) . '"';

    if ($placeholder !== '') {
        $atribut .= ' placeholder="' . e($placeholder) . '"';
    }
    if ($autocomplete !== '') {
        $atribut .= ' autocomplete="' . e($autocomplete) . '"';
    }
    if ($wajib) {
        $atribut .= ' required';
    }
    if (isset($o['min'])) {
        $atribut .= ' minlength="' . (int) $o['min'] . '"';
    }
    if (isset($o['maks'])) {
        $atribut .= ' maxlength="' . (int) $o['maks'] . '"';
    }
    if (isset($o['inputmode'])) {
        $atribut .= ' inputmode="' . e((string) $o['inputmode']) . '"';
    }
    if ($validasi !== '') {
        $atribut .= ' data-validasi="' . e($validasi) . '"';
        $atribut .= ' aria-describedby="' . e($id) . '-pesan"';
    }

    $html = '<div class="' . e($kelas) . '">';
    if ($label !== '') {
        $html .= '<label class="field__label" for="' . e($id) . '">' . e($label) . '</label>';
    }
    $input = '<input class="input"' . $atribut . '>';
    if ($toggleSandi) {
        $html .= '<div class="input-wrap">' . $input
            . '<button class="input-wrap__toggle" type="button" data-toggle-password'
            . ' aria-label="Tampilkan kata sandi" aria-controls="' . e($id) . '" aria-pressed="false">'
            . ikon('eye') . '</button></div>';
    } else {
        $html .= $input;
    }
    if ($hint !== '') {
        $html .= '<p class="field__hint">' . e($hint) . '</p>';
    }
    if ($validasi !== '') {
        $html .= '<p class="field__pesan" id="' . e($id) . '-pesan" data-pesan'
            . ' aria-live="polite" hidden></p>';
    }

    return $html . '</div>';
}
