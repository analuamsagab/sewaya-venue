<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

halaman_mulai(
    'Scan tiket masuk',
    'page-dashboard page-ticket-scanner',
    ['/assets/css/pages/dashboard.css', '/assets/css/pages/pemesanan.css', '/assets/css/pages/ticket.css']
);
?>
<div class="app">
    <?= sidebar('dashboard-admin') ?>
    <div class="app__main">
        <?= topbar('Scan tiket masuk') ?>
        <main class="content ticket-content">
            <div class="ticket-page-head">
                <div>
                    <p class="content__date">OPERASIONAL RUANGAN</p>
                    <h1 class="content__greeting">Validasi tiket masuk</h1>
                    <p class="content__lead">Scan QR tiket dari pemesan untuk mencatat check-in. Tiket hanya dapat divalidasi di VELORA oleh Admin.</p>
                </div>
                <a class="btn btn--quiet" href="<?= e(url('dashboard')) ?>">
                    <?= ikon('chevron-left', 'icon icon--sm') ?> Kembali ke dashboard
                </a>
            </div>

            <div class="ticket-scanner-grid">
                <section class="booking-panel ticket-scanner-panel" aria-labelledby="ticket-scan-title">
                    <div class="ticket-scanner-panel__heading">
                        <span class="ticket-scanner-panel__icon"><?= ikon('scan-line', 'icon') ?></span>
                        <div>
                            <p class="booking-panel__eyebrow">SCAN TIKET VELORA</p>
                            <h2 id="ticket-scan-title">Arahkan kamera ke QR</h2>
                        </div>
                    </div>

                    <div class="ticket-scanner-camera" data-ticket-camera hidden>
                        <video data-ticket-video autoplay muted playsinline aria-label="Pratinjau kamera untuk scan QR tiket"></video>
                        <p data-ticket-camera-note>Tempatkan QR di dalam bidang kamera.</p>
                    </div>
                    <div class="alert" data-ticket-scan-alert role="status" hidden></div>

                    <div class="ticket-scanner-controls">
                        <button class="btn btn--quiet" type="button" data-ticket-camera-start>
                            <?= ikon('scan-line', 'icon icon--sm') ?> Buka kamera
                        </button>
                        <button class="btn btn--quiet" type="button" data-ticket-camera-stop hidden>Matikan kamera</button>
                    </div>

                    <form class="ticket-manual-form" data-ticket-scan-form action="/api/tiket.php?action=scan" method="post">
                        <label class="booking-field" for="ticket-token">
                            <span>Atau masukkan kode tiket</span>
                            <input id="ticket-token" name="token" type="text" autocomplete="off" autocapitalize="off" spellcheck="false" required maxlength="57" pattern="(?:VELORA:TICKET:)?[A-Za-z0-9_-]{43}" data-required-error="Masukkan atau scan kode QR tiket terlebih dahulu." data-pattern-error="Format kode tidak sesuai. Scan QR tiket atau masukkan token 43 karakter." placeholder="VELORA:TICKET:…">
                        </label>
                        <button class="btn btn--primary" type="submit">Validasi tiket</button>
                    </form>
                    <ul class="ticket-scan-rules">
                        <li><?= ikon('clock', 'icon icon--sm') ?> Pemindaian tidak dibatasi waktu jadwal; tiket tetap hanya dapat dipakai satu kali.</li>
                        <li><?= ikon('circle-check', 'icon icon--sm') ?> Pemesanan harus Disetujui dan pembayaran Lunas.</li>
                        <li><?= ikon('lock', 'icon icon--sm') ?> Satu tiket hanya dapat digunakan satu kali.</li>
                    </ul>
                </section>

                <section class="booking-panel ticket-result-panel" data-ticket-result aria-labelledby="ticket-result-title" hidden>
                    <div class="ticket-result-panel__heading">
                        <span class="ticket-result-panel__icon"><?= ikon('circle-check', 'icon') ?></span>
                        <div>
                            <p class="booking-panel__eyebrow">CHECK-IN TERCATAT</p>
                            <h2 id="ticket-result-title">Tiket valid</h2>
                        </div>
                    </div>
                    <dl class="ticket-result-facts">
                        <div><dt>Kode pemesanan</dt><dd data-ticket-code></dd></div>
                        <div><dt>Pemesan</dt><dd data-ticket-user></dd></div>
                        <div><dt>Ruangan</dt><dd data-ticket-room></dd></div>
                        <div><dt>Jadwal</dt><dd data-ticket-schedule></dd></div>
                        <div><dt>Check-in</dt><dd data-ticket-checkin></dd></div>
                    </dl>
                    <div class="alert" data-ticket-finish-alert role="status" hidden></div>
                    <form class="ticket-finish-form" data-ticket-finish-form action="/api/tiket.php?action=selesai" method="post" hidden>
                        <input type="hidden" name="id_booking">
                        <label class="booking-field" for="ticket-checkout-time">
                            <span>Jam keluar aktual</span>
                            <input id="ticket-checkout-time" name="jam_keluar_aktual" type="datetime-local" required>
                            <small>Waktu saat ini terisi otomatis; sesuaikan jika perlu. Toleransi keterlambatan: 15 menit.</small>
                        </label>
                        <button class="btn btn--primary" type="submit">Tandai pemesanan Selesai</button>
                    </form>
                    <a class="ticket-admin-detail-link" data-ticket-detail-link href="#" hidden>Lihat detail pemesanan <?= ikon('arrow-up-right', 'icon icon--sm') ?></a>
                </section>
            </div>
        </main>
    </div>
</div>
<script src="<?= e(asset('/assets/vendor/jsQR-1.4.0.js')) ?>"></script>
<script src="<?= e(asset('/assets/js/ticket-scanner.js')) ?>"></script>
<?php halaman_selesai(); ?>
