<?php
declare(strict_types=1);

auth_require();
header('Cache-Control: no-store, private');
if (!has_role('User')) {
    redirect('dashboard');
}
if (superadmin_maintenance_aktif()) {
    flash_set('info', 'VELORA sedang dalam mode pemeliharaan. Pemesanan baru belum dapat dibuat.');
    redirect('katalog');
}

$draf = $_SESSION['draf_pemesanan'] ?? null;
if (!is_array($draf)
    || pemesanan_integer($draf['id_room'] ?? null) === false
    || empty($_SESSION['pemesanan_konfirmasi'])) {
    unset($_SESSION['draf_pemesanan'], $_SESSION['pemesanan_konfirmasi']);
    flash_set('info', 'Silakan pilih jadwal ruangan terlebih dahulu.');
    redirect('katalog');
}
$draf = pemesanan_varian_bersihkan_draf($draf);
$idRoomDraf = (int) pemesanan_integer($draf['id_room']);

$errors = [];
$pratinjau = null;
try {
    $pratinjau = pemesanan_varian_pratinjau(db(), $draf, false);
} catch (ValidasiPemesananException $e) {
    $errors = $e->errors;
} catch (Throwable $e) {
    error_log('[VELORA BOOKING] Gagal memuat konfirmasi pemesanan: ' . $e->getMessage());
    $errors['umum'] = 'Ringkasan pemesanan belum dapat dimuat. Coba muat ulang halaman.';
}

$notifikasi = 0;

halaman_mulai('Konfirmasi pemesanan', 'page-dashboard page-booking-confirmation', ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css']);
?>
<div class="app">
    <?= sidebar('katalog', $notifikasi) ?>
    <div class="app__main">
        <?= topbar('Konfirmasi pemesanan') ?>
        <main class="content">
            <nav class="booking-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('ruangan', ['id' => $idRoomDraf])) ?>">Detail ruangan</a>
                <?= ikon('chevron-right', 'icon icon--sm') ?>
                <span aria-current="page">Konfirmasi pemesanan</span>
            </nav>

            <div class="content__head">
                <div>
                    <p class="content__date">LANGKAH TERAKHIR</p>
                    <h1 class="content__greeting">Konfirmasi pemesanan</h1>
                    <p class="content__lead">Pastikan jadwal dan total biaya sudah sesuai sebelum mengirim permintaan.</p>
                </div>
            </div>

            <?php if ($errors !== []): ?>
                <aside class="booking-alert booking-alert--error" role="alert">
                    <strong>Jadwal belum bisa dikonfirmasi</strong>
                    <?php foreach ($errors as $pesan): ?><p><?= e($pesan) ?></p><?php endforeach; ?>
                    <a class="btn btn--quiet" href="<?= e(url('ruangan', ['id' => $idRoomDraf])) ?>">Ubah jadwal</a>
                </aside>
            <?php elseif ($pratinjau !== null): ?>
                <div class="booking-confirmation-grid">
                    <section class="booking-panel">
                        <p class="booking-panel__eyebrow">JADWAL &amp; RUANGAN</p>
                        <h2>Ruang <?= e((string) $pratinjau['ruangan']['nama']) ?></h2>
                        <dl class="booking-facts">
                            <div><dt>Kategori</dt><dd><?= e((string) $pratinjau['ruangan']['kategori']) ?> · Lantai <?= e((string) $pratinjau['ruangan']['lantai']) ?></dd></div>
                            <div><dt>Tanggal</dt><dd><?= e(rentang_tanggal($pratinjau['mulai']->format('Y-m-d H:i:s'), $pratinjau['selesai']->format('Y-m-d H:i:s'))) ?></dd></div>
                            <div><dt>Waktu</dt><dd><?= e($pratinjau['mulai']->format('H.i')) ?>–<?= e($pratinjau['selesai']->format('H.i')) ?> WIB</dd></div>
                            <div><dt>Jenis durasi</dt><dd>
                                <?php if ($pratinjau['jenis_durasi'] === 'per_jam'): ?>Per Jam · <?= (int) $pratinjau['jam'] ?> jam
                                <?php elseif ($pratinjau['jenis_durasi'] === 'per_sesi' && $pratinjau['jenis_sesi'] === 'half_day'): ?>Half-Day <?= e(ucfirst($pratinjau['periode_sesi'])) ?>
                                <?php elseif ($pratinjau['jenis_durasi'] === 'per_sesi'): ?>Full-Day
                                <?php else: ?>Multi-Hari · <?= (int) $pratinjau['jumlah_hari'] ?> hari<?php endif; ?>
                            </dd></div>
                            <div><dt>Peserta</dt><dd><?= (int) $pratinjau['jumlah_peserta'] ?> orang</dd></div>
                        </dl>
                    </section>

                    <section class="booking-panel booking-confirmation-summary">
                        <p class="booking-panel__eyebrow">RINCIAN BIAYA</p>
                        <h2>Ringkasan tagihan</h2>
                        <div class="invoice-lines">
                            <div><dt><?= e($pratinjau['rental_label']) ?></dt><dd><?= e(rupiah($pratinjau['rental'])) ?></dd></div>
                            <div><dt>Tarif snapshot</dt><dd><?= e(rupiah((string) $pratinjau['tarif'])) ?> <?= e($pratinjau['tarif_unit']) ?></dd></div>
                            <?php if ($pratinjau['nilai_diskon'] > 0): ?>
                                <div><dt>Diskon sewa (<?= (int) $pratinjau['diskon_persen'] ?>%)</dt><dd>−<?= e(rupiah($pratinjau['nilai_diskon'])) ?></dd></div>
                            <?php endif; ?>
                            <?php foreach ($pratinjau['items'] as $item): ?>
                                <?php
                                $jenisItem = (string) $item['jenis'];
                                $hargaAddonReferensi = in_array($jenisItem, ['addon', 'custom_addon'], true)
                                    && $item['harga_satuan'] !== null;
                                ?>
                                <div>
                                    <dt>
                                        <?= e((string) $item['nama']) ?><?= $item['jumlah'] > 1 ? ' × ' . (int) $item['jumlah'] : '' ?>
                                        <?php if ($hargaAddonReferensi): ?><small class="booking-item-reference">Referensi katalog: <?= e(rupiah($item['harga_satuan'])) ?> / <?= e((string) ($item['satuan'] ?? 'unit')) ?> · belum final</small><?php endif; ?>
                                    </dt>
                                    <dd>
                                        <?php if ($jenisItem === 'vendor_luar'): ?>Jasa dibayar langsung ke vendor
                                        <?php elseif (in_array($jenisItem, ['addon', 'custom_addon'], true)): ?>Harga final ditetapkan Admin
                                        <?php elseif ($item['subtotal'] === null): ?>Menunggu penetapan Admin
                                        <?php else: ?><?= e(rupiah($item['subtotal'])) ?><?php endif; ?>
                                    </dd>
                                </div>
                            <?php endforeach; ?>
                            <?php if ($pratinjau['biaya_layanan'] > 0): ?>
                                <div><dt>Biaya layanan</dt><dd><?= e(rupiah($pratinjau['biaya_layanan'])) ?></dd></div>
                            <?php endif; ?>
                            <?php if ($pratinjau['perlu_penawaran']): ?>
                                <div class="invoice-lines__total"><dt>Subtotal sementara</dt><dd><?= e(rupiah($pratinjau['total'])) ?></dd></div>
                            <?php else: ?>
                                <div class="invoice-lines__total"><dt>Total tagihan</dt><dd><?= e(rupiah($pratinjau['total'])) ?></dd></div>
                            <?php endif; ?>
                        </div>
                        <p class="booking-card__notice">
                            <?php if ($pratinjau['perlu_penawaran']): ?>
                                Harga final add-on dan opsi yang belum bertarif akan ditetapkan Admin. Vendor luar divalidasi Admin, tetapi jasa vendornya dibayar langsung; hanya corkage yang masuk tagihan VELORA. Total final dan tagihan akan tampil setelah persetujuan, sebelum pembayaran.
                            <?php else: ?>
                                Harga sewa dan diskon memakai snapshot saat permintaan dibuat. Tagihan final tersedia setelah persetujuan, sebelum pembayaran.
                            <?php endif; ?>
                        </p>
                        <aside class="booking-confirmation-notice">
                            <strong>Menunggu persetujuan Admin</strong>
                            <p>Pemesanan belum dikonfirmasi dan belum dapat dibayar. Harga opsi ditinjau Admin; total final dan tagihan QRIS tersedia setelah disetujui, sebelum pembayaran.</p>
                        </aside>
                        <p class="booking-card__notice">Pembayaran yang sudah Lunas tidak dapat dikembalikan. Pemesanan Lunas tidak dapat dibatalkan.</p>
                        <form class="booking-confirmation-actions" method="post" action="/api/pemesanan.php?action=buat" data-ajax>
                            <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                            <label class="booking-field" for="booking-purpose">
                                <span>Keperluan pemesanan</span>
                                <textarea id="booking-purpose" name="keperluan" rows="3" minlength="3"
                                          maxlength="500" required placeholder="Contoh: rapat koordinasi tim"><?= e((string) ($draf['keperluan'] ?? '')) ?></textarea>
                                <small class="booking-field__error" data-pesan hidden></small>
                            </label>
                            <?php foreach ($draf as $nama => $nilai): ?>
                                <?php if ($nama === 'keperluan') continue; ?>
                                <input type="hidden" name="<?= e((string) $nama) ?>" value="<?= e((string) $nilai) ?>">
                            <?php endforeach; ?>
                            <div class="alert" data-form-alert hidden></div>
                            <button class="btn btn--primary btn--block" type="submit">Kirim permintaan pemesanan <?= ikon('arrow-right', 'icon icon--sm') ?></button>
                            <a class="btn btn--quiet btn--block" href="<?= e(url('ruangan', ['id' => $idRoomDraf])) ?>">Kembali dan ubah pilihan</a>
                        </form>
                    </section>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
