<?php
declare(strict_types=1);

function avatar_profil(?array $user, string $kelas = ''): string
{
    $nama = (string) ($user['nama_lengkap'] ?? 'Pengguna');
    $foto = profil_foto_url($user['foto_profil'] ?? null);
    $kelasAman = trim('account-avatar ' . $kelas);
    $isi = $foto !== null
        ? '<img src="' . e($foto) . '" alt="" loading="lazy">'
        : '<span>' . e(profil_inisial($nama)) . '</span>';

    return '<span class="' . e($kelasAman) . '" aria-hidden="true">' . $isi . '</span>';
}
