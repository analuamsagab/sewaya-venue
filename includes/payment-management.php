<?php
declare(strict_types=1);

/** @return array{nama_merchant: string, gambar: string, diperbarui: ?string} */
function pembayaran_qris_pengaturan(PDO $pdo): array
{
    $stmt = $pdo->query(
        "SELECT kunci, nilai, updated_at FROM app_setting
         WHERE kunci IN ('qris_nama_merchant', 'qris_gambar')"
    );
    $pengaturan = [];
    $diperbarui = null;
    foreach ($stmt->fetchAll() as $baris) {
        $kunci = (string) $baris['kunci'];
        $pengaturan[$kunci] = (string) $baris['nilai'];
        $waktu = (string) ($baris['updated_at'] ?? '');
        if ($waktu !== '' && ($diperbarui === null || $waktu > $diperbarui)) {
            $diperbarui = $waktu;
        }
    }

    return [
        'nama_merchant' => $pengaturan['qris_nama_merchant'] ?? 'VELORA Demo',
        'gambar' => $pengaturan['qris_gambar'] ?? '',
        'diperbarui' => $diperbarui,
    ];
}

function pembayaran_qris_gambar_url(mixed $path): ?string
{
    if (!is_string($path)
        || preg_match('#\Auploads/qris/[a-f0-9]{32}\.(?:jpg|png|webp)\z#D', $path) !== 1) {
        return null;
    }

    return '/' . $path;
}

/** @return array{tarif: int, jam: int, nominal: int}|null */
function pembayaran_denda_keterlambatan(array $booking, int $toleransiMenit = 15, ?float $tarifFallback = null): ?array
{
    if (!is_string($booking['selesai'] ?? null)
        || !is_string($booking['jam_keluar_aktual'] ?? null)) {
        return null;
    }

    $tarif = is_numeric($booking['harga_per_jam_snapshot'] ?? null)
        ? (float) $booking['harga_per_jam_snapshot']
        : (float) ($tarifFallback ?? 0);
    $akhirJadwal = strtotime((string) $booking['selesai']);
    $keluarAktual = strtotime((string) $booking['jam_keluar_aktual']);
    if (!is_finite($tarif) || $tarif <= 0 || $akhirJadwal === false || $keluarAktual === false) {
        return null;
    }

    $durasiTagih = $keluarAktual - $akhirJadwal - ($toleransiMenit * 60);
    if ($durasiTagih <= 0) {
        return null;
    }

    $jam = (int) ceil($durasiTagih / 3600);
    $nominal = (int) ceil($tarif * $jam);
    if ($jam < 1 || $nominal < 1 || $nominal > 9999999999) {
        return null;
    }

    return ['tarif' => (int) round($tarif), 'jam' => $jam, 'nominal' => $nominal];
}
