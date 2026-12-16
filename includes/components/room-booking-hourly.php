<?php
declare(strict_types=1);

function panel_pemesanan_ruangan_per_jam(array $ruangan, bool $tersedia, array $draf = []): string
{
    $hargaPerJam = max(0, (int) round((float) ($ruangan['harga_per_jam'] ?? 0)));
    $kapasitas = max(1, (int) ($ruangan['kapasitas'] ?? 1));
    $tanggalDefault = date('Y-m-d', strtotime('+1 day'));
    $tanggal = (string) ($draf['tanggal'] ?? $tanggalDefault);
    $mulai = (string) ($draf['mulai'] ?? '09:00');
    $selesai = (string) ($draf['selesai'] ?? '12:00');
    $peserta = (string) ($draf['jumlah_peserta'] ?? '1');
    $tanggalMaks = date('Y-m-d', strtotime('+' . max(1, superadmin_setting_int('batas_pemesanan_hari', 30)) . ' days'));
    $pilihanMulai = array_map(static fn (int $jam): string => sprintf('%02d:00', $jam), range(8, 16));
    $pilihanSelesai = array_map(static fn (int $jam): string => sprintf('%02d:00', $jam), range(9, 17));
    if (!in_array($mulai, $pilihanMulai, true)) {
        $mulai = '09:00';
    }
    if (!in_array($selesai, $pilihanSelesai, true)) {
        $selesai = '12:00';
    }

    ob_start();
    ?>
    <section class="room-booking-card" aria-labelledby="room-booking-title">
        <p class="room-booking-card__eyebrow">Mulai dari</p>
        <div class="room-booking-card__price" aria-live="polite">
            <strong><?= e(rupiah($hargaPerJam)) ?></strong>
            <span>/ jam</span>
        </div>

        <fieldset class="duration-options booking-duration-options">
            <legend id="room-booking-title">Jenis durasi</legend>
            <label class="duration-option duration-option--current duration-option__choice" for="room-duration-hourly">
                <input id="room-duration-hourly" type="radio" checked disabled>
                <span class="duration-option__name">Per Jam</span>
                <small>Sesuai jam sewa</small>
            </label>
            <div class="duration-option duration-option--unavailable duration-option--sessions" role="button" aria-disabled="true"
                 data-tooltip="Belum tersedia" tabindex="0">
                <span class="duration-option__choice">
                    <span class="duration-option__indicator" aria-hidden="true"></span>
                    <span class="duration-option__name">Per Sesi</span>
                </span>
                <span class="duration-option__session-types" aria-hidden="true">
                    <span>Half-Day</span>
                    <span>Full-Day</span>
                </span>
            </div>
            <div class="duration-option duration-option--unavailable" role="button" aria-disabled="true"
                 data-tooltip="Belum tersedia" tabindex="0">
                <span class="duration-option__indicator" aria-hidden="true"></span>
                <span class="duration-option__name">Multi-Hari</span>
                <small>Rentang tanggal</small>
            </div>
        </fieldset>

        <?php if ($tersedia): ?>
            <form class="booking-form" method="post" action="/api/pemesanan.php?action=konfirmasi"
                  data-ajax data-room-booking-form data-hourly-rate="<?= $hargaPerJam ?>">
                <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id_room" value="<?= (int) $ruangan['id_room'] ?>">

                <div class="room-booking-fields">
                    <label class="booking-field" for="booking-date">
                        <span>Tanggal sewa</span>
                        <input id="booking-date" name="tanggal" type="date" required
                               min="<?= e($tanggalDefault) ?>" max="<?= e($tanggalMaks) ?>"
                               value="<?= e($tanggal) ?>" data-booking-date>
                        <small class="booking-field__error" data-pesan hidden></small>
                    </label>

                    <div class="booking-time-fields">
                        <label class="booking-field" for="booking-start-time">
                            <span>Mulai</span>
                            <select id="booking-start-time" name="mulai" required data-booking-start>
                                <?php foreach ($pilihanMulai as $nilaiJam): ?>
                                    <option value="<?= $nilaiJam ?>"<?= $nilaiJam === $mulai ? ' selected' : '' ?>><?= str_replace(':', '.', $nilaiJam) ?> WIB</option>
                                <?php endforeach; ?>
                            </select>
                            <small class="booking-field__error" data-pesan hidden></small>
                        </label>
                        <label class="booking-field" for="booking-end-time">
                            <span>Selesai</span>
                            <select id="booking-end-time" name="selesai" required data-booking-end>
                                <?php foreach ($pilihanSelesai as $nilaiJam): ?>
                                    <option value="<?= $nilaiJam ?>"<?= $nilaiJam === $selesai ? ' selected' : '' ?>><?= str_replace(':', '.', $nilaiJam) ?> WIB</option>
                                <?php endforeach; ?>
                            </select>
                            <small class="booking-field__error" data-pesan hidden></small>
                        </label>
                    </div>

                    <label class="booking-field" for="booking-participants">
                        <span>Jumlah peserta</span>
                        <select id="booking-participants" name="jumlah_peserta" required>
                            <?php for ($jumlah = 1; $jumlah <= $kapasitas; $jumlah++): ?>
                                <option value="<?= $jumlah ?>"<?= (string) $jumlah === $peserta ? ' selected' : '' ?>><?= $jumlah ?> orang</option>
                            <?php endfor; ?>
                        </select>
                        <small class="booking-field__error" data-pesan hidden></small>
                    </label>

                    <p class="booking-availability booking-availability--neutral" role="status">
                        <span aria-hidden="true"></span>
                        Jadwal diperiksa sebelum permintaan dikirim.
                    </p>
                </div>

                <div class="room-booking-extras">
                    <section class="room-booking-extra" aria-labelledby="room-addon-heading">
                        <div class="room-booking-extra__heading">
                            <h3 id="room-addon-heading">Add-on</h3>
                            <span>Opsional</span>
                        </div>
                        <div class="room-option-row">
                            <span class="room-option-trigger" role="button" aria-disabled="true" tabindex="0"
                                  data-tooltip="Belum tersedia">
                                <span class="room-option-trigger__icon" aria-hidden="true"><?= ikon('plus', 'icon icon--sm') ?></span>
                                Tambah Add-on
                            </span>
                        </div>
                    </section>
                    <section class="room-booking-extra" aria-labelledby="room-vendor-heading">
                        <div class="room-booking-extra__heading">
                            <h3 id="room-vendor-heading">Paket Vendor</h3>
                        </div>
                        <div class="room-option-row">
                            <span class="room-option-trigger" role="button" aria-disabled="true" tabindex="0"
                                  data-tooltip="Belum tersedia">
                                <span class="room-option-trigger__icon" aria-hidden="true"><?= ikon('plus', 'icon icon--sm') ?></span>
                                Tambah Vendor
                            </span>
                        </div>
                        <p class="room-booking-extra__hint">Paket vendor belum tersedia untuk pemesanan ini.</p>
                    </section>
                </div>

                <div class="room-booking-totals" aria-live="polite">
                    <div>
                        <span><?= e(rupiah($hargaPerJam)) ?> × <span data-booking-hours>3</span> jam</span>
                        <strong data-booking-base-total><?= e(rupiah($hargaPerJam * 3)) ?></strong>
                    </div>
                    <div class="room-booking-totals__grand">
                        <strong>Total pembayaran</strong>
                        <strong data-booking-total><?= e(rupiah($hargaPerJam * 3)) ?></strong>
                    </div>
                </div>

                <div class="alert booking-form__alert" data-form-alert hidden></div>
                <button class="btn btn--primary btn--block room-booking-submit" type="submit">
                    Pesan ruangan <?= ikon('arrow-right', 'icon icon--sm') ?>
                </button>
                <p class="room-booking-card__notice">
                    Anda belum akan dikenakan biaya.<br>
                    Pembayaran tersedia setelah pemesanan disetujui Admin.
                </p>
            </form>
        <?php else: ?>
            <p class="room-booking-card__notice">Ruangan ini belum tersedia untuk dipesan.</p>
            <span class="btn btn--primary btn--block room-booking-submit is-disabled"
                  aria-disabled="true" data-tooltip="Ruangan belum tersedia untuk dipesan">
                Pesan ruangan
            </span>
        <?php endif; ?>
    </section>
    <?php

    return (string) ob_get_clean();
}
