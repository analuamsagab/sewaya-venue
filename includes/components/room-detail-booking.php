<?php
declare(strict_types=1);

function panel_pemesanan_ruangan(array $ruangan, bool $tersedia): string
{
    $hargaPerJam = (int) round((float) ($ruangan['harga_per_jam'] ?? 0));
    $kapasitas = max(1, (int) ($ruangan['kapasitas'] ?? 1));
    $tanggalMulai = date('Y-m-d');
    $tanggalSelesai = date('Y-m-d', strtotime('+1 day'));
    $tambahan = [
        [
            'nama' => 'Proyektor Tambahan',
            'harga' => 150000,
            'satuan' => 'sesi',
            'stok' => 3,
        ],
        [
            'nama' => 'Sound System',
            'harga' => 200000,
            'satuan' => 'sesi',
            'stok' => 2,
        ],
        [
            'nama' => 'Kursi Tambahan',
            'harga' => 150000,
            'satuan' => 'kursi',
            'stok' => 24,
        ],
    ];
    $paketKonsumsi = [
        ['nama' => 'Makan Siang', 'harga' => null],
        ['nama' => 'Snack', 'harga' => null],
        ['nama' => 'Buah-Buahan', 'harga' => null],
        ['nama' => 'Air Mineral', 'harga' => null],
    ];

    ob_start();
    ?>
    <section class="room-booking-card" aria-labelledby="room-booking-title"
             data-room-booking
             data-hourly-rate="<?= $hargaPerJam ?>"
             data-service-fee="25000">
        <div class="room-booking-card__header">
            <p class="room-booking-card__eyebrow">Mulai dari</p>
            <div class="room-booking-card__price" aria-live="polite">
                <strong data-booking-price-display><?= e(rupiah($hargaPerJam)) ?></strong>
                <span data-booking-price-unit>/ jam</span>
            </div>
        </div>

        <fieldset class="duration-options" data-booking-durations>
            <legend id="room-booking-title">Jenis durasi</legend>

            <div class="duration-option" data-duration-row="per_jam">
                <label class="duration-option__choice" for="room-duration-hourly">
                    <input id="room-duration-hourly" type="radio" name="jenis-durasi"
                           value="per_jam" checked>
                    <span class="duration-option__name">Per Jam</span>
                    <small>Sesuai jam sewa</small>
                </label>
            </div>

            <div class="duration-option duration-option--sessions" data-duration-row="per_sesi">
                <label class="duration-option__choice" for="room-duration-session">
                    <input id="room-duration-session" type="radio" name="jenis-durasi"
                           value="per_sesi">
                    <span class="duration-option__name">Per Sesi</span>
                </label>

                <fieldset class="duration-option__session-types" aria-label="Pilih jenis sesi">
                    <label>
                        <input type="radio" name="jenis-sesi" value="half_day" checked>
                        <span>Half-Day</span>
                    </label>
                    <label>
                        <input type="radio" name="jenis-sesi" value="full_day">
                        <span>Full-Day</span>
                    </label>
                </fieldset>

                <fieldset class="session-periods" data-session-periods aria-label="Pilih waktu sesi">
                    <label>
                        <input type="radio" name="waktu-sesi" value="pagi" checked>
                        <span><strong>PAGI</strong><small>08.00 – 12.00 WIB</small></span>
                    </label>
                    <label>
                        <input type="radio" name="waktu-sesi" value="siang">
                        <span><strong>SIANG</strong><small>13.00 – 17.00 WIB</small></span>
                    </label>
                </fieldset>

                <div class="session-full-day" data-session-full-day hidden>
                    <span><strong>FULL DAY</strong><small>08.00 – 17.00 WIB</small></span>
                    <?= ikon('lock', 'icon icon--sm') ?>
                </div>
            </div>

            <label class="duration-option duration-option--single" data-duration-row="multi_hari"
                   for="room-duration-multi">
                <input id="room-duration-multi" type="radio" name="jenis-durasi"
                       value="multi_hari">
                <span class="duration-option__name">Multi-Hari</span>
                <small>Rentang tanggal</small>
            </label>
        </fieldset>

        <div class="room-booking-fields">
            <label class="booking-field" for="booking-start-date">
                <span>Tanggal sewa</span>
                <input id="booking-start-date" type="date" value="<?= e($tanggalMulai) ?>"
                       min="<?= e($tanggalMulai) ?>" data-booking-start-date>
            </label>

            <label class="booking-field" for="booking-end-date" data-multi-day-field hidden>
                <span>Tanggal akhir sewa</span>
                <input id="booking-end-date" type="date" value="<?= e($tanggalSelesai) ?>"
                       min="<?= e($tanggalMulai) ?>" data-booking-end-date>
            </label>

            <div class="booking-time-fields" data-hourly-fields>
                <label class="booking-field" for="booking-start-time">
                    <span>Mulai</span>
                    <input id="booking-start-time" type="time" value="09:00" data-booking-start-time>
                </label>
                <label class="booking-field" for="booking-end-time">
                    <span>Selesai</span>
                    <input id="booking-end-time" type="time" value="12:00" data-booking-end-time>
                </label>
            </div>

            <label class="booking-field" for="booking-participants">
                <span>Jumlah peserta</span>
                <select id="booking-participants" data-booking-participants>
                    <?php for ($jumlah = 1; $jumlah <= $kapasitas; $jumlah++): ?>
                        <option value="<?= $jumlah ?>"<?= $jumlah === $kapasitas ? ' selected' : '' ?>>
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
            </section>
        </div>

        <div class="room-booking-totals" aria-live="polite">
            <div>
                <span data-booking-base-label><?= e(rupiah($hargaPerJam)) ?> × 3 jam</span>
                <strong data-booking-base-total><?= e(rupiah($hargaPerJam * 3)) ?></strong>
            </div>
            <div data-booking-addon-row hidden>
                <span>Biaya Add-on</span>
                <strong data-booking-addon-total>Rp0</strong>
            </div>
            <div data-booking-vendor-row hidden>
                <span data-booking-vendor-label>Biaya konsumsi</span>
                <strong data-booking-vendor-total>Menunggu konfirmasi</strong>
            </div>
            <div>
                <span>Biaya layanan</span>
                <strong data-booking-service-total><?= e(rupiah(25000)) ?></strong>
            </div>
            <div class="room-booking-totals__grand">
                <strong>Total pembayaran</strong>
                <strong data-booking-grand-total><?= e(rupiah(($hargaPerJam * 3) + 25000)) ?></strong>
            </div>
        </div>

        <?php if ($tersedia): ?>
            <a class="btn btn--primary btn--block room-booking-submit" href="<?= e(url('dashboard')) ?>">
                Pesan ruangan <?= ikon('arrow-right', 'icon icon--sm') ?>
            </a>
        <?php else: ?>
            <span class="btn btn--primary btn--block room-booking-submit is-disabled"
                  aria-disabled="true" data-tooltip="Ruangan belum tersedia untuk dipesan">
                Pesan ruangan
            </span>
        <?php endif; ?>
        <p class="room-booking-card__notice">
            Ini simulasi tampilan. Jam sesi, tarif tambahan, dan ketersediaan perlu dikonfirmasi pengelola.
        </p>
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
                                 data-addon-name="<?= e($item['nama']) ?>"
                                 data-addon-price="<?= $item['harga'] ?>"
                                 data-addon-unit="<?= e($item['satuan']) ?>">
                            <div class="addon-item__details">
                                <strong><?= e($item['nama']) ?></strong>
                                <span><?= e(rupiah($item['harga'])) ?> / <?= e($item['satuan']) ?>
                                    <span aria-hidden="true">&middot;</span> Sisa stok: <?= $item['stok'] ?></span>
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
                                       max="<?= $item['stok'] ?>" value="0" inputmode="numeric"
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
                    <span>Total add-on <small>Simulasi desain</small></span>
                    <strong data-addon-dialog-total><?= e(rupiah(0)) ?></strong>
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
                        <input type="radio" name="jenis-vendor" value="luar">
                        <span>Vendor Luar</span>
                        <small>Vendor Eksternal</small>
                    </label>
                </fieldset>

                <fieldset class="vendor-packages" data-vendor-packages>
                    <legend class="room-dialog__section-title">Paket Konsumsi</legend>
                    <?php foreach ($paketKonsumsi as $index => $paket): ?>
                        <article class="vendor-package" data-vendor-package
                                 data-vendor-name="<?= e($paket['nama']) ?>"
                                 data-vendor-price="<?= $paket['harga'] === null ? '' : (int) $paket['harga'] ?>">
                            <div class="vendor-package__details">
                                <strong><?= e($paket['nama']) ?></strong>
                                <small data-vendor-price-label>
                                    <?= $paket['harga'] === null ? 'Harga belum diatur / porsi' : e(rupiah($paket['harga'])) . ' / porsi' ?>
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
                        Vendor luar akan divalidasi terlebih dahulu oleh admin.
                    </p>
                </div>
            </div>

            <footer class="room-dialog__footer room-dialog__footer--vendor">
                <div class="vendor-dialog-total" data-vendor-dialog-total-wrap hidden>
                    <span>Total paket</span>
                    <strong data-vendor-dialog-total>—</strong>
                </div>
                <p data-vendor-dialog-note>Harga paket belum diatur; biaya vendor luar dan corkage fee dikonfirmasi pengelola.</p>
                <button class="btn btn--primary" type="button" data-save-vendor>
                    Simpan Opsi
                </button>
            </footer>
        </div>
    </dialog>
    <?php

    return (string) ob_get_clean();
}
