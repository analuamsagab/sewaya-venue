<?php
declare(strict_types=1);

function panel_pemesanan_ruangan(array $ruangan, bool $tersedia, array $draf = []): string
{
    $hargaPerJam = (int) round((float) ($ruangan['harga_per_jam'] ?? 0));
    $hargaPerSesi = ($ruangan['harga_per_sesi'] ?? null) === null ? null : (int) round((float) $ruangan['harga_per_sesi']);
    $hargaPerHari = ($ruangan['harga_per_hari'] ?? null) === null ? null : (int) round((float) $ruangan['harga_per_hari']);
    $kapasitas = max(1, (int) ($ruangan['kapasitas'] ?? 1));
    $tanggalMin = date('Y-m-d', strtotime('+1 day'));
    $tanggalMaks = date('Y-m-d', strtotime('+' . max(1, superadmin_setting_int('batas_pemesanan_hari', 30)) . ' days'));
    $tanggalMulai = (string) ($draf['tanggal'] ?? $tanggalMin);
    $tanggalSelesai = (string) ($draf['tanggal_akhir'] ?? date('Y-m-d', strtotime($tanggalMulai . ' +1 day')));
    $jenisDurasi = (string) ($draf['jenis_durasi'] ?? 'per_jam');
    $jenisSesi = (string) ($draf['jenis_sesi'] ?? '');
    $periodeSesi = (string) ($draf['periode_sesi'] ?? 'pagi');
    if ($jenisSesi === 'half_day' && $hargaPerSesi === null) {
        $jenisSesi = $hargaPerHari === null ? '' : 'full_day';
    } elseif ($jenisSesi === 'full_day' && $hargaPerHari === null) {
        $jenisSesi = $hargaPerSesi === null ? '' : 'half_day';
    } elseif (!in_array($jenisSesi, ['half_day', 'full_day'], true)) {
        $jenisSesi = $hargaPerSesi !== null ? 'half_day' : ($hargaPerHari !== null ? 'full_day' : '');
    }
    if (($jenisDurasi === 'per_sesi' && $jenisSesi === '')
        || ($jenisDurasi === 'multi_hari' && $hargaPerHari === null)) {
        $jenisDurasi = 'per_jam';
    }
    $jumlahPeserta = max(1, min($kapasitas, (int) ($draf['jumlah_peserta'] ?? 1)));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalMulai) !== 1) {
        $tanggalMulai = $tanggalMin;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalSelesai) !== 1) {
        $tanggalSelesai = date('Y-m-d', strtotime($tanggalMulai . ' +1 day'));
    }
    $hargaLayanan = function_exists('pemesanan_setting_biaya_layanan')
        ? pemesanan_setting_biaya_layanan(db())
        : 0;
    $vendorPolicy = layanan_vendor_kebijakan(db(), $ruangan);
    $vendorLuarDiizinkan = (bool) $vendorPolicy['diizinkan'];
    $corkageFee = $vendorPolicy['corkage_fee'];
    $ketentuanVendor = trim((string) $vendorPolicy['ketentuan']);

    $stmtAddon = db()->query(
        'SELECT id_addon, nama, satuan, harga_satuan, stok_total, satuan_stok, stok_tak_terbatas
         FROM service_addon
         WHERE aktif = 1 AND tersedia = 1 AND perlu_verifikasi = 0
           AND (stok_tak_terbatas = 1 OR stok_total > 0)
         ORDER BY nama, id_addon'
    );
    $tambahan = $stmtAddon->fetchAll();

    $stmtPaket = db()->query(
        'SELECT id_package, nama, kategori, menu, catatan, harga_per_porsi, minimum_porsi
         FROM consumption_package WHERE aktif = 1 ORDER BY id_package'
    );
    $paketKonsumsi = $stmtPaket->fetchAll();

    $drafOpsi = json_decode((string) ($draf['opsi_pemesanan'] ?? ''), true);
    $drafOpsi = is_array($drafOpsi) ? $drafOpsi : [];
    $jsonOpsi = (string) json_encode([
        'addons' => [],
        'permintaan_addon' => '',
        'konsumsi' => ['jenis' => 'none', 'paket' => [], 'vendor_nama' => '', 'vendor_layanan' => ''],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($drafOpsi !== []) {
        $jsonOpsi = (string) json_encode($drafOpsi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    ob_start();
    ?>
    <section class="room-booking-card" aria-labelledby="room-booking-title"
             data-room-booking
             data-hourly-rate="<?= $hargaPerJam ?>"
             data-session-rate="<?= $hargaPerSesi ?? '' ?>"
             data-daily-rate="<?= $hargaPerHari ?? '' ?>"
             data-service-fee="<?= $hargaLayanan ?>"
             data-corkage-fee="<?= $corkageFee === null ? '' : (int) $corkageFee ?>"
             data-vendor-outside-allowed="<?= $vendorLuarDiizinkan ? '1' : '0' ?>">
        <div class="room-booking-card__header">
            <p class="room-booking-card__eyebrow">Mulai dari</p>
            <div class="room-booking-card__price" aria-live="polite">
                <strong data-booking-price-display><?= e(rupiah($hargaPerJam)) ?></strong>
                <span data-booking-price-unit>/ jam</span>
            </div>
        </div>

        <form class="booking-form room-booking-form" method="post" action="/api/pemesanan.php?action=konfirmasi"
              data-ajax data-room-booking-form>
            <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="id_room" value="<?= (int) $ruangan['id_room'] ?>">
            <input type="hidden" name="tanggal_akhir" value="<?= e($tanggalSelesai) ?>" data-booking-end-date-value>
            <input type="hidden" name="mulai" value="<?= e((string) ($draf['mulai'] ?? '09:00')) ?>" data-booking-start-time-value>
            <input type="hidden" name="selesai" value="<?= e((string) ($draf['selesai'] ?? '12:00')) ?>" data-booking-end-time-value>
            <input type="hidden" name="opsi_pemesanan" value="<?= e($jsonOpsi) ?>" data-booking-options-value>

        <fieldset class="duration-options" data-booking-durations>
            <legend id="room-booking-title">Jenis durasi</legend>

            <div class="duration-option" data-duration-row="per_jam">
                <label class="duration-option__choice" for="room-duration-hourly">
                    <input id="room-duration-hourly" type="radio" name="jenis_durasi"
                           value="per_jam"<?= $jenisDurasi === 'per_jam' ? ' checked' : '' ?>>
                    <span class="duration-option__name">Per Jam</span>
                    <small>Sesuai jam sewa</small>
                </label>
            </div>

            <div class="duration-option duration-option--sessions" data-duration-row="per_sesi">
                <label class="duration-option__choice" for="room-duration-session">
                    <input id="room-duration-session" type="radio" name="jenis_durasi"
                           value="per_sesi"<?= $jenisDurasi === 'per_sesi' ? ' checked' : '' ?><?= $hargaPerSesi === null && $hargaPerHari === null ? ' disabled' : '' ?>>
                    <span class="duration-option__name">Per Sesi</span>
                    <?php if ($hargaPerSesi === null && $hargaPerHari === null): ?><small>Tarif belum ditetapkan</small><?php endif; ?>
                </label>

                <fieldset class="duration-option__session-types" aria-label="Pilih jenis sesi">
                    <label>
                        <input type="radio" name="jenis_sesi" value="half_day"<?= $jenisSesi === 'half_day' ? ' checked' : '' ?><?= $hargaPerSesi === null ? ' disabled' : '' ?>>
                        <span>Half-Day</span>
                    </label>
                    <label>
                        <input type="radio" name="jenis_sesi" value="full_day"<?= $jenisSesi === 'full_day' ? ' checked' : '' ?><?= $hargaPerHari === null ? ' disabled' : '' ?>>
                        <span>Full-Day</span>
                    </label>
                </fieldset>

                <fieldset class="session-periods" data-session-periods aria-label="Pilih waktu sesi">
                    <label>
                        <input type="radio" name="periode_sesi" value="pagi"<?= $periodeSesi === 'pagi' ? ' checked' : '' ?>>
                        <span><strong>PAGI</strong><small>08.00 – 12.00 WIB</small></span>
                    </label>
                    <label>
                        <input type="radio" name="periode_sesi" value="siang"<?= $periodeSesi === 'siang' ? ' checked' : '' ?>>
                        <span><strong>SIANG</strong><small>13.00 – 17.00 WIB</small></span>
                    </label>
                </fieldset>

                <div class="session-full-day" data-session-full-day hidden>
                    <span><strong>FULL DAY</strong><small>08.00 – 17.00 WIB</small></span>
                    <?php if ($hargaPerHari === null): ?><small>Tarif belum ditetapkan</small><?php endif; ?>
                </div>
            </div>

            <label class="duration-option duration-option--single" data-duration-row="multi_hari"
                   for="room-duration-multi">
                 <input id="room-duration-multi" type="radio" name="jenis_durasi"
                        value="multi_hari"<?= $jenisDurasi === 'multi_hari' ? ' checked' : '' ?><?= $hargaPerHari === null ? ' disabled' : '' ?>>
                 <span class="duration-option__name">Multi-Hari</span>
                <small>Rentang tanggal</small>
                <?php if ($hargaPerHari === null): ?><small>Tarif belum ditetapkan</small><?php endif; ?>
            </label>
        </fieldset>

        <div class="room-booking-fields">
            <label class="booking-field" for="booking-start-date">
                <span>Tanggal sewa</span>
                <input id="booking-start-date" type="date" name="tanggal" value="<?= e($tanggalMulai) ?>"
                       min="<?= e($tanggalMin) ?>" max="<?= e($tanggalMaks) ?>" data-booking-start-date>
            </label>

            <label class="booking-field" for="booking-end-date" data-multi-day-field hidden>
                <span>Tanggal akhir sewa</span>
                <input id="booking-end-date" type="date" value="<?= e($tanggalSelesai) ?>" data-error-name="tanggal_akhir"
                       min="<?= e($tanggalMin) ?>" max="<?= e($tanggalMaks) ?>" data-booking-end-date>
            </label>

            <div class="booking-time-fields" data-hourly-fields>
                <label class="booking-field" for="booking-start-time">
                    <span>Mulai</span>
                    <input id="booking-start-time" type="time" value="<?= e((string) ($draf['mulai'] ?? '09:00')) ?>" data-error-name="mulai" data-booking-start-time>
                </label>
                <label class="booking-field" for="booking-end-time">
                    <span>Selesai</span>
                    <input id="booking-end-time" type="time" value="<?= e((string) ($draf['selesai'] ?? '12:00')) ?>" data-error-name="selesai" data-booking-end-time>
                </label>
            </div>

            <label class="booking-field" for="booking-participants">
                <span>Jumlah peserta</span>
            <select id="booking-participants" name="jumlah_peserta" data-booking-participants>
                    <?php for ($jumlah = 1; $jumlah <= $kapasitas; $jumlah++): ?>
                        <option value="<?= $jumlah ?>"<?= $jumlah === $jumlahPeserta ? ' selected' : '' ?>>
                            <?= $jumlah ?> orang
                        </option>
                    <?php endfor; ?>
                </select>
            </label>

            <p class="booking-availability" role="status" data-booking-availability>
                <span aria-hidden="true"></span>
                Ketersediaan akan dikonfirmasi saat pemesanan.
            </p>
        </div>

        <div class="room-booking-extras">
            <section class="room-booking-extra" aria-labelledby="room-addon-heading">
                <div class="room-booking-extra__heading">
                    <h3 id="room-addon-heading">Add-on</h3>
                    <span>Opsional</span>
                </div>
                <div class="room-option-row">
                    <button class="room-option-trigger" type="button"
                            aria-haspopup="dialog" aria-controls="room-addon-dialog"
                            data-open-room-dialog="room-addon-dialog" data-addon-trigger>
                        <span class="room-option-trigger__icon" data-addon-trigger-icon>
                            <?= ikon('plus', 'icon icon--sm') ?>
                        </span>
                        <span data-addon-trigger-label>Tambah Add-on</span>
                    </button>
                    <button class="room-option-clear" type="button" aria-label="Hapus pilihan add-on"
                            data-clear-room-option="addon" hidden>
                        <?= ikon('x', 'icon icon--sm') ?>
                    </button>
                </div>
                <p class="room-booking-extra__summary" data-addon-summary hidden></p>
            </section>

            <section class="room-booking-extra" aria-labelledby="room-vendor-heading">
                <div class="room-booking-extra__heading">
                    <h3 id="room-vendor-heading">Paket Vendor</h3>
                    <span data-vendor-heading-optional>Opsional</span>
                </div>
                <div class="room-option-row">
                    <button class="room-option-trigger" type="button"
                            aria-haspopup="dialog" aria-controls="room-vendor-dialog"
                            data-open-room-dialog="room-vendor-dialog" data-vendor-trigger>
                        <span class="room-option-trigger__icon" data-vendor-trigger-icon>
                            <?= ikon('plus', 'icon icon--sm') ?>
                        </span>
                        <span data-vendor-trigger-label>Tambah Vendor</span>
                    </button>
                    <button class="room-option-clear" type="button" aria-label="Hapus pilihan vendor"
                            data-clear-room-option="vendor" hidden>
                        <?= ikon('x', 'icon icon--sm') ?>
                    </button>
                </div>
                <p class="room-booking-extra__summary" data-vendor-summary hidden></p>
                <p class="room-booking-extra__hint">Klik untuk mengatur opsi vendor.</p>
                <?php if ($vendorLuarDiizinkan): ?>
                    <p class="room-booking-extra__hint">
                        <?= $corkageFee === null ? 'Corkage fee ditinjau Admin.' : 'Corkage fee ' . e(rupiah($corkageFee)) . ' per acara.' ?>
                        <?php if ($vendorPolicy['jam_loading'] !== ''): ?> · Loading masuk <?= e($vendorPolicy['jam_loading']) ?><?php endif; ?>
                        <?php if ($vendorPolicy['jam_bongkar'] !== ''): ?> · Bongkar muat <?= e($vendorPolicy['jam_bongkar']) ?><?php endif; ?>
                    </p>
                <?php endif; ?>
                <?php if ($vendorLuarDiizinkan && $ketentuanVendor !== ''): ?>
                    <p class="room-booking-extra__hint"><?= e($ketentuanVendor) ?></p>
                <?php endif; ?>
            </section>
        </div>
        <small class="booking-field__error form-field-error" data-form-error-target="opsi_pemesanan" aria-live="polite" hidden></small>

        <div class="room-booking-totals" aria-live="polite">
            <div>
                <span data-booking-base-label><?= e(rupiah($hargaPerJam)) ?> × 3 jam</span>
                <strong data-booking-base-total><?= e(rupiah($hargaPerJam * 3)) ?></strong>
            </div>
            <div data-booking-addon-row hidden>
                <span>Add-on · harga final</span>
                <strong data-booking-addon-total>Ditentukan Admin</strong>
            </div>
            <div data-booking-discount-row hidden>
                <span data-booking-discount-label>Diskon sewa</span>
                <strong data-booking-discount-total>−Rp0</strong>
            </div>
            <div data-booking-vendor-row hidden>
                <span data-booking-vendor-label>Biaya konsumsi</span>
                <strong data-booking-vendor-total>Menunggu konfirmasi</strong>
            </div>
            <?php if ($hargaLayanan > 0): ?>
            <div data-booking-service-row>
                <span>Biaya layanan</span>
                <strong data-booking-service-total><?= e(rupiah($hargaLayanan)) ?></strong>
            </div>
            <?php endif; ?>
            <div class="room-booking-totals__grand">
                <strong data-booking-grand-label>Estimasi pembayaran</strong>
                <strong data-booking-grand-total><?= e(rupiah(($hargaPerJam * 3) + $hargaLayanan)) ?></strong>
            </div>
        </div>

        <?php if ($tersedia): ?>
            <div class="alert" data-form-alert hidden></div>
            <button class="btn btn--primary btn--block room-booking-submit" type="submit">
                Pesan ruangan <?= ikon('arrow-right', 'icon icon--sm') ?>
            </button>
        <?php else: ?>
            <button class="btn btn--primary btn--block room-booking-submit is-disabled" type="button" disabled
                  aria-disabled="true" data-tooltip="Ruangan belum tersedia untuk dipesan">
                Pesan ruangan
            </button>
        <?php endif; ?>
        <p class="room-booking-card__notice">
            Harga final add-on, permintaan khusus, serta paket konsumsi atau corkage yang belum bertarif ditetapkan Admin. Jasa vendor luar dibayar langsung ke vendor; hanya corkage yang masuk tagihan VELORA. Total final tampil setelah persetujuan, sebelum pembayaran.
        </p>
        </form>
    </section>

    <dialog class="room-dialog room-dialog--addon" id="room-addon-dialog"
            aria-labelledby="room-addon-dialog-title" data-room-dialog>
        <div class="room-dialog__panel">
            <header class="room-dialog__header">
                <div>
                    <h2 id="room-addon-dialog-title">Add-on</h2>
                    <p><?= e((string) ($ruangan['nama'] ?? 'Ruangan')) ?> - pilih tambahan untuk sewa Anda</p>
                </div>
                <button class="room-dialog__close" type="button" aria-label="Tutup popup add-on"
                        data-close-room-dialog>
                    <?= ikon('x') ?>
                </button>
            </header>

            <div class="room-dialog__body">
                <h3 class="room-dialog__section-title">Barang add-on</h3>
                <div class="addon-items">
                    <?php foreach ($tambahan as $index => $item): ?>
                        <article class="addon-item" data-addon-item
                                  data-addon-id="<?= (int) $item['id_addon'] ?>"
                                 data-addon-name="<?= e($item['nama']) ?>"
                                 data-addon-price="<?= (int) $item['harga_satuan'] ?>"
                                 data-addon-unit="<?= e($item['satuan']) ?>">
                            <div class="addon-item__details">
                                <strong><?= e($item['nama']) ?></strong>
                                <span>Referensi <?= e(rupiah((string) $item['harga_satuan'])) ?> / <?= e($item['satuan']) ?> · harga final ditetapkan Admin
                                    <span aria-hidden="true">&middot;</span> Stok global: <?= (bool) $item['stok_tak_terbatas'] ? 'tak terbatas' : (int) $item['stok_total'] . ' ' . e((string) $item['satuan_stok']) ?></span>
                            </div>
                            <div class="addon-quantity">
                                <button type="button" aria-label="Tambah <?= e(strtolower($item['nama'])) ?>"
                                        data-quantity-step="1">
                                    <?= ikon('plus', 'icon icon--sm') ?>
                                </button>
                                <label class="visually-hidden" for="addon-quantity-<?= $index ?>">
                                    Jumlah <?= e(strtolower($item['nama'])) ?>
                                </label>
                                <input id="addon-quantity-<?= $index ?>" type="number" min="0"
                                 max="<?= (bool) $item['stok_tak_terbatas'] ? 500 : (int) $item['stok_total'] ?>" value="0" inputmode="numeric"
                                       data-addon-quantity>
                                <button type="button" aria-label="Kurangi <?= e(strtolower($item['nama'])) ?>"
                                        data-quantity-step="-1">
                                    <span aria-hidden="true">−</span>
                                </button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <label class="addon-request" for="addon-request">
                    <span>Permintaan lain <span aria-hidden="true">[Ketik Sendiri]</span></span>
                    <input id="addon-request" type="text" maxlength="180"
                           placeholder="Contoh: 2 Mikrofon wireless" data-addon-request>
                </label>

                <div class="addon-selection-summary" aria-live="polite">
                    <ul data-addon-selected-list>
                        <li class="addon-selection-summary__empty">Belum ada add-on dipilih.</li>
                    </ul>
                </div>
            </div>

            <footer class="room-dialog__footer">
                <div>
                    <span>Total add-on <small>Harga katalog hanya referensi</small></span>
                    <strong data-addon-dialog-total>Harga final ditetapkan Admin</strong>
                </div>
                <button class="btn btn--primary" type="button" data-save-addon>
                    Simpan Pilihan
                </button>
            </footer>
        </div>
    </dialog>

    <dialog class="room-dialog room-dialog--vendor" id="room-vendor-dialog"
            aria-labelledby="room-vendor-dialog-title" data-room-dialog>
        <div class="room-dialog__panel">
            <header class="room-dialog__header room-dialog__header--uppercase">
                <h2 id="room-vendor-dialog-title">Atur vendor Anda</h2>
                <button class="room-dialog__close" type="button" aria-label="Tutup popup vendor"
                        data-close-room-dialog>
                    <?= ikon('x') ?>
                </button>
            </header>

            <div class="room-dialog__body vendor-dialog-body">
                <fieldset class="vendor-choice">
                    <legend class="room-dialog__section-title">Opsi Vendor</legend>
                    <label>
                        <input type="radio" name="jenis-vendor" value="dalam" checked>
                        <span>Vendor Dalam</span>
                        <small>Vendor <?= e(nama_aplikasi()) ?></small>
                    </label>
                    <label>
                        <input type="radio" name="jenis-vendor" value="luar"<?= $vendorLuarDiizinkan ? '' : ' disabled' ?>>
                        <span>Vendor Luar</span>
                        <small><?= $vendorLuarDiizinkan ? 'Vendor Eksternal' : 'Tidak diizinkan' ?></small>
                    </label>
                </fieldset>

                <fieldset class="vendor-packages" data-vendor-packages>
                    <legend class="room-dialog__section-title">Paket Konsumsi</legend>
                    <?php foreach ($paketKonsumsi as $index => $paket): ?>
                        <article class="vendor-package" data-vendor-package
                                 data-package-id="<?= (int) $paket['id_package'] ?>"
                                 data-vendor-name="<?= e($paket['nama']) ?>"
                                 data-vendor-minimum="<?= (int) $paket['minimum_porsi'] ?>"
                                 data-vendor-price="<?= $paket['harga_per_porsi'] === null ? '' : (int) $paket['harga_per_porsi'] ?>">
                            <div class="vendor-package__details">
                                <strong><?= e($paket['nama']) ?></strong>
                                <?php if (trim((string) ($paket['kategori'] ?? '')) !== ''): ?><small><?= e((string) $paket['kategori']) ?></small><?php endif; ?>
                                <?php if (trim((string) ($paket['menu'] ?? '')) !== ''): ?><small><?= nl2br(e((string) $paket['menu'])) ?></small><?php endif; ?>
                                <?php if (trim((string) ($paket['catatan'] ?? '')) !== ''): ?><small><?= e((string) $paket['catatan']) ?></small><?php endif; ?>
                                <small data-vendor-price-label>
                                    <?= $paket['harga_per_porsi'] === null ? 'Harga ditetapkan Admin / porsi' : e(rupiah((string) $paket['harga_per_porsi'])) . ' / porsi' ?>
                                    · minimum <?= (int) $paket['minimum_porsi'] ?> porsi
                                </small>
                            </div>
                            <div class="addon-quantity vendor-package__quantity">
                                <button type="button" aria-label="Tambah 1 porsi <?= e(strtolower($paket['nama'])) ?>"
                                        data-vendor-quantity-step="1">
                                    <?= ikon('plus', 'icon icon--sm') ?>
                                </button>
                                <label class="visually-hidden" for="vendor-quantity-<?= $index ?>">
                                    Jumlah porsi <?= e(strtolower($paket['nama'])) ?>
                                </label>
                                <input id="vendor-quantity-<?= $index ?>" type="number" min="0" step="1"
                                       max="<?= $kapasitas ?>" value="0" inputmode="numeric"
                                        data-vendor-quantity>
                                <button type="button" aria-label="Kurangi 1 porsi <?= e(strtolower($paket['nama'])) ?>"
                                        data-vendor-quantity-step="-1">
                                    <span aria-hidden="true">−</span>
                                </button>
                            </div>
                            <p class="vendor-package__subtotal" data-vendor-subtotal aria-live="polite"></p>
                        </article>
                    <?php endforeach; ?>
                </fieldset>
                <p class="vendor-selection-error" data-vendor-validation role="alert" hidden>
                    Pilih jumlah minimal satu paket konsumsi, atau tutup dialog jika tidak membutuhkan konsumsi.
                </p>

                <div class="vendor-external-fields" data-vendor-external-fields hidden>
                    <h3 class="room-dialog__section-title">Informasi Vendor</h3>
                    <label class="booking-field" for="vendor-name">
                        <span>Nama Vendor</span>
                        <input id="vendor-name" type="text" maxlength="100"
                               placeholder="PT. XYZ" data-vendor-name>
                    </label>
                    <label class="booking-field" for="vendor-service">
                        <span>Layanan yang ditawarkan</span>
                        <textarea id="vendor-service" rows="3"
                                  placeholder="Masukkan deskripsi layanan yang ditawarkan"
                                  data-vendor-service></textarea>
                    </label>
                    <p class="vendor-validation-note">
                        Admin akan memvalidasi vendor luar. Biaya jasanya dibayar langsung ke vendor.
                    </p>
                </div>
            </div>

            <footer class="room-dialog__footer room-dialog__footer--vendor">
                <div class="vendor-dialog-total" data-vendor-dialog-total-wrap hidden>
                    <span>Total paket</span>
                    <strong data-vendor-dialog-total>—</strong>
                </div>
                <p data-vendor-dialog-note>Harga paket atau corkage yang belum tersedia akan ditetapkan Admin. Vendor luar dibayar langsung; hanya corkage yang ditagihkan VELORA.</p>
                <button class="btn btn--primary" type="button" data-save-vendor>
                    Simpan Opsi
                </button>
            </footer>
        </div>
    </dialog>
    <?php

    return (string) ob_get_clean();
}
