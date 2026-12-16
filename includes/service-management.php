<?php
declare(strict_types=1);

/** Kebijakan global mengambil alih aturan ruangan untuk pemesanan baru. */
function layanan_vendor_kebijakan(PDO $pdo, ?array $ruangan = null, ?string $dibuatAt = null): array
{
    $pengaturan = [];
    try {
        $stmt = $pdo->query(
            "SELECT kunci, nilai FROM app_setting
             WHERE kunci IN ('vendor_policy_configured', 'vendor_allowed', 'vendor_loading_hours',
                             'vendor_unloading_hours', 'vendor_terms', 'vendor_corkage_fee',
                             'vendor_policy_configured_at')"
        );
        foreach ($stmt->fetchAll() as $baris) {
            $pengaturan[(string) $baris['kunci']] = (string) $baris['nilai'];
        }
    } catch (Throwable) {
        // Pengaturan lama per ruangan tetap berlaku sebelum migrasi atau konfigurasi global tersedia.
    }

    $global = ($pengaturan['vendor_policy_configured'] ?? '0') === '1';
    $configuredAt = $pengaturan['vendor_policy_configured_at'] ?? '';
    if ($global && $dibuatAt !== null && $configuredAt !== '' && $dibuatAt < $configuredAt) {
        // Booking yang sudah ada tetap dinilai berdasarkan aturan ruangan saat dibuat.
        $global = false;
    }
    $feeRaw = $global
        ? ($pengaturan['vendor_corkage_fee'] ?? '')
        : ($ruangan['corkage_fee'] ?? '');

    return [
        'global' => $global,
        'diizinkan' => $global
            ? ($pengaturan['vendor_allowed'] ?? '0') === '1'
            : (bool) ($ruangan['vendor_luar_diizinkan'] ?? false),
        'jam_loading' => $global ? ($pengaturan['vendor_loading_hours'] ?? '') : '',
        'jam_bongkar' => $global ? ($pengaturan['vendor_unloading_hours'] ?? '') : '',
        'ketentuan' => $global
            ? ($pengaturan['vendor_terms'] ?? '')
            : (string) ($ruangan['ketentuan_vendor'] ?? ''),
        'corkage_fee' => $feeRaw === '' || $feeRaw === null
            ? null
            : max(0, (int) round((float) $feeRaw)),
    ];
}

/** Catat perubahan layanan ke activity log Admin yang sudah dipakai aplikasi. */
function layanan_catat(PDO $pdo, string $aksi, array $detail): void
{
    $aktor = auth_user();
    if ($aktor !== null) {
        profil_catat_aktivitas($pdo, $aktor, $aksi, $detail);
    }
}
