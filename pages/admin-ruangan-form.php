<?php
declare(strict_types=1);

admin_pemesanan_minta_admin();
header('Cache-Control: no-store, private');

$pdo = db();
$id = array_key_exists('id', $_GET) ? pemesanan_integer($_GET['id']) : null;
if ($id === false) {
    http_response_code(404);
    require APP_ROOT . '/pages/404.php';
    exit;
}
$ruangan = null;
$fotoTambahan = [];
if ($id !== null) {
    $stmt = $pdo->prepare('SELECT * FROM room WHERE id_room = ? LIMIT 1');
    $stmt->execute([(int) $id]);
    $ruangan = $stmt->fetch() ?: null;
    if ($ruangan === null) {
        http_response_code(404);
        require APP_ROOT . '/pages/404.php';
        exit;
    }
    $stmt = $pdo->prepare('SELECT id_room_photo, foto, urutan FROM room_photo WHERE id_room = ? ORDER BY urutan ASC, id_room_photo ASC LIMIT 5');
    $stmt->execute([(int) $id]);
    $fotoTambahan = $stmt->fetchAll();
}

$layoutDisimpan = admin_ruangan_layout_decode($ruangan['tata_letak'] ?? null);
$fasilitasDisimpan = json_decode((string) ($ruangan['fasilitas'] ?? ''), true);
$fasilitasDisimpan = is_array($fasilitasDisimpan)
    ? array_values(array_filter($fasilitasDisimpan, static fn (mixed $item): bool => is_string($item)))
    : [];
$statusRoom = strtolower((string) ($ruangan['status'] ?? 'tersedia'));
$statusKelasForm = !(bool) ($ruangan['aktif'] ?? true) ? 'inactive' : match ($statusRoom) {
    'tersedia' => 'available',
    'maintenance' => 'maintenance',
    default => 'unavailable',
};
$statusOptions = [
    'tersedia' => ['Tersedia', 'Ruangan dapat dipesan'],
    'tidak tersedia' => ['Tidak Tersedia', 'Ditutup untuk pemesanan'],
    'maintenance' => ['Maintenance', 'Dalam perawatan'],
];

halaman_mulai(
    $ruangan === null ? 'Tambah Ruangan' : 'Ubah Informasi Ruangan',
    'page-admin-rooms page-admin-room-form',
    ['/assets/css/pages/admin-ruangan.css']
);
?>
<div class="app">
    <?= sidebar('admin-ruangan-form') ?>
    <div class="app__main">
        <?= topbar('Pengelolaan Data Ruangan') ?>
        <main class="content admin-room-content">
            <nav class="admin-room-breadcrumb" aria-label="Breadcrumb">
                <a href="<?= e(url('admin-ruangan')) ?>">Pengelolaan</a><?= ikon('chevron-right', 'icon icon--sm') ?>
                <a href="<?= e(url('admin-ruangan')) ?>">Ruangan</a><?= ikon('chevron-right', 'icon icon--sm') ?>
                <?php if ($ruangan !== null): ?><span><?= e((string) $ruangan['nama']) ?></span><?= ikon('chevron-right', 'icon icon--sm') ?><?php endif; ?>
                <span aria-current="page"><?= $ruangan === null ? 'Tambah Ruangan' : 'Ubah Informasi' ?></span>
            </nav>
            <a class="admin-room-back" href="<?= e(url('admin-ruangan')) ?>"><?= ikon('chevron-left', 'icon icon--sm') ?> Kembali ke Daftar Ruangan</a>
            <header class="admin-room-heading admin-room-heading--form">
                <div>
                    <h1><?= $ruangan === null ? 'Tambah Ruangan Baru' : 'Ubah Informasi: ' . e((string) $ruangan['nama']) ?></h1>
                    <p>Lengkapi profil, foto, kapasitas, fasilitas, tarif sewa, dan ketentuan vendor ruangan.</p>
                </div>
                <?php if ($ruangan !== null): ?>
                    <span class="admin-room-status admin-room-status--<?= e($statusKelasForm) ?>">
                        <?= !(bool) $ruangan['aktif'] ? 'Nonaktif' : e(label_status_ruangan($statusRoom)) ?>
                    </span>
                <?php endif; ?>
            </header>

            <?php if (!(bool) ($ruangan['spesifikasi_terverifikasi'] ?? true)): ?>
                <div class="admin-room-alert admin-room-alert--warning" role="status">
                    <?= ikon('info', 'icon icon--sm') ?> Data luas dan fasilitas ruangan ini berasal dari data demo. Periksa dan konfirmasi sebelum disimpan.
                </div>
            <?php endif; ?>

            <form class="admin-room-form" method="post" action="/api/admin-ruangan.php?action=simpan" enctype="multipart/form-data" data-ajax>
                <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                <?php if ($ruangan !== null): ?><input type="hidden" name="id_room" value="<?= (int) $ruangan['id_room'] ?>"><?php endif; ?>
                <div class="admin-room-form__main">
                    <section class="admin-room-card" aria-labelledby="room-profile-title">
                        <div class="admin-room-card__heading"><h2 id="room-profile-title">Informasi Dasar &amp; Foto Ruangan</h2><p>Unggah foto yang jelas dan deskripsi yang membantu calon penyewa.</p></div>
                        <label class="admin-room-label" for="room-photo-input">Foto Ruangan <span>(maksimal 6 foto, 2 MB per foto)</span></label>
                        <?php if ($ruangan !== null && !empty($ruangan['foto'])): ?>
                            <div class="admin-room-photos">
                                <figure class="admin-room-photo admin-room-photo--main">
                                    <img src="<?= e(foto_ruangan((string) $ruangan['foto'])) ?>" alt="Foto utama <?= e((string) $ruangan['nama']) ?>">
                                    <figcaption>Foto Utama</figcaption>
                                </figure>
                                <?php foreach ($fotoTambahan as $foto): ?>
                                    <figure class="admin-room-photo">
                                        <img src="<?= e(foto_ruangan((string) $foto['foto'])) ?>" alt="Foto tambahan <?= e((string) $ruangan['nama']) ?>">
                                        <label><input type="checkbox" name="hapus_foto[]" value="<?= (int) $foto['id_room_photo'] ?>"> Hapus</label>
                                    </figure>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <label class="admin-room-upload" for="room-photo-input">
                            <span><?= ikon('plus', 'icon') ?></span>
                            <strong><?= $ruangan === null ? 'Pilih foto ruangan' : 'Tambah foto ruangan' ?></strong>
                            <small>JPG, PNG, atau WebP · maksimal 2 MB per foto</small>
                            <input id="room-photo-input" type="file" name="foto[]" accept="image/jpeg,image/png,image/webp" multiple<?= $ruangan === null ? ' required' : '' ?>>
                        </label>
                        <div class="upload-preview upload-preview--grid" data-room-photo-preview hidden></div>
                        <?php if ($ruangan !== null): ?>
                            <label class="admin-room-check admin-room-check--inline"><input type="checkbox" name="foto_ganti_utama" value="1"> Jadikan foto pertama yang diunggah sebagai foto utama</label>
                            <p class="admin-room-hint">Foto lama yang berasal dari aset sistem tetap disimpan; foto unggahan yang dihapus hanya dibersihkan bila berkasnya dikelola oleh aplikasi.</p>
                        <?php endif; ?>

                        <div class="admin-room-fields">
                            <label class="admin-room-field admin-room-field--wide">
                                <span>Nama Ruangan</span>
                                <input type="text" name="nama" maxlength="100" minlength="2" required value="<?= e((string) ($ruangan['nama'] ?? '')) ?>" placeholder="Contoh: Ruang Seminar Mahakam">
                            </label>
                            <label class="admin-room-field admin-room-field--wide">
                                <span>Deskripsi Ruangan</span>
                                <textarea name="deskripsi" rows="4" maxlength="5000" required placeholder="Jelaskan suasana dan kegunaan ruangan..."><?= e((string) ($ruangan['deskripsi'] ?? '')) ?></textarea>
                            </label>
                            <label class="admin-room-field">
                                <span>Kategori</span>
                                <input type="text" name="kategori" maxlength="50" required value="<?= e((string) ($ruangan['kategori'] ?? '')) ?>" placeholder="Contoh: Ruang rapat">
                            </label>
                            <label class="admin-room-field">
                                <span>Lantai</span>
                                <input type="text" name="lantai" maxlength="20" required value="<?= e((string) ($ruangan['lantai'] ?? '')) ?>" placeholder="Contoh: 2">
                            </label>
                        </div>
                    </section>

                    <section class="admin-room-card" aria-labelledby="room-layout-title">
                        <div class="admin-room-card__heading"><h2 id="room-layout-title">Kapasitas, Fasilitas &amp; Tata Letak</h2><p>Kapasitas umum mengikuti kapasitas tertinggi dari tata letak yang dipilih.</p></div>
                        <div class="admin-room-layout-grid">
                            <?php foreach (admin_ruangan_layout_opsi() as $kunci => $label): ?>
                                <div class="admin-room-layout-option">
                                    <label class="admin-room-layout-option__select"><input type="checkbox" name="tata_letak[<?= e($kunci) ?>]" value="1"<?= isset($layoutDisimpan[$kunci]) ? ' checked' : '' ?>><span><?= e($label) ?></span></label>
                                    <label class="admin-room-layout-option__capacity-label"><span class="visually-hidden">Kapasitas <?= e($label) ?></span><input class="admin-room-layout-option__capacity" type="number" name="kapasitas_layout[<?= e($kunci) ?>]" min="1" max="100000" step="1" value="<?= isset($layoutDisimpan[$kunci]) ? (int) $layoutDisimpan[$kunci] : '' ?>" placeholder="Orang"></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <p class="admin-room-capacity-hint">Kapasitas maksimum umum: <strong><?= $layoutDisimpan === [] ? 'ditentukan dari tata letak' : max($layoutDisimpan) . ' orang' ?></strong>. Form pemesanan saat ini menggunakan kapasitas maksimum umum.</p>
                        <label class="admin-room-field admin-room-field--wide">
                            <span>Fasilitas Ruangan <small>(satu fasilitas per baris)</small></span>
                            <textarea name="fasilitas" rows="4" maxlength="2000" placeholder="Wi-Fi&#10;AC sentral&#10;Proyektor"><?= e(implode("\n", $fasilitasDisimpan)) ?></textarea>
                        </label>
                        <label class="admin-room-field admin-room-field--short">
                            <span>Luas Area (m²) <small>Opsional</small></span>
                            <input type="number" name="luas" min="1" max="100000" step="1" value="<?= e((string) ($ruangan['luas'] ?? '')) ?>" placeholder="Contoh: 160">
                        </label>
                        <?php if ($ruangan !== null && !(bool) $ruangan['spesifikasi_terverifikasi']): ?>
                            <label class="admin-room-check admin-room-check--verify"><input type="checkbox" name="konfirmasi_spesifikasi" value="1" required> Saya sudah memeriksa dan mengonfirmasi data luas serta fasilitas di atas.</label>
                        <?php endif; ?>
                    </section>

                    <section class="admin-room-card" aria-labelledby="room-rates-title">
                        <div class="admin-room-card__heading"><h2 id="room-rates-title">Tarif Sewa &amp; Jam Operasional</h2><p>Tarif sesi berlaku untuk Half-Day (4 jam); tarif harian untuk Full-Day (8 jam).</p></div>
                        <div class="admin-room-alert admin-room-alert--info">
                            <?= ikon('info', 'icon icon--sm') ?> Tarif baru hanya berlaku untuk pemesanan berikutnya. Jam booking tetap 08.00–17.00 WIB tanpa pembatasan hari.
                        </div>
                        <div class="admin-room-fields admin-room-fields--three">
                            <label class="admin-room-field"><span>Tarif Per Jam (Rp)</span><input type="number" name="harga_per_jam" min="1" max="9999999999" step="1" required value="<?= e((string) ($ruangan['harga_per_jam'] ?? '')) ?>" placeholder="350000"></label>
                            <label class="admin-room-field"><span>Tarif Per Sesi / 4 Jam (Rp)</span><input type="number" name="harga_per_sesi" min="1" max="9999999999" step="1" required value="<?= e((string) ($ruangan['harga_per_sesi'] ?? '')) ?>" placeholder="1250000"></label>
                            <label class="admin-room-field"><span>Tarif Per Hari / 8 Jam (Rp)</span><input type="number" name="harga_per_hari" min="1" max="9999999999" step="1" required value="<?= e((string) ($ruangan['harga_per_hari'] ?? '')) ?>" placeholder="2400000"></label>
                        </div>
                    </section>
                </div>

                <aside class="admin-room-form__side">
                    <section class="admin-room-card" aria-labelledby="room-availability-title">
                        <div class="admin-room-card__heading"><h2 id="room-availability-title">Status Ketersediaan</h2><p>Tentukan apakah ruangan dapat dipesan.</p></div>
                        <?php if ($ruangan === null): ?>
                            <fieldset class="admin-room-status-options">
                                <legend class="visually-hidden">Status ketersediaan ruangan</legend>
                                <?php foreach ($statusOptions as $nilai => [$label, $hint]): ?>
                                    <label class="admin-room-status-choice"><input type="radio" name="status" value="<?= e($nilai) ?>"<?= $nilai === 'tersedia' ? ' checked' : '' ?>><span><strong><?= e($label) ?></strong><small><?= e($hint) ?></small></span></label>
                                <?php endforeach; ?>
                            </fieldset>
                        <?php else: ?>
                            <p class="admin-room-status-current"><span class="admin-room-status admin-room-status--<?= e($statusRoom === 'tersedia' ? 'available' : ($statusRoom === 'maintenance' ? 'maintenance' : 'unavailable')) ?>"><?= e(label_status_ruangan($statusRoom)) ?></span></p>
                            <a class="admin-room-text-link" href="<?= e(url('admin-ruangan-status', ['id' => (int) $ruangan['id_room']])) ?>">Ubah status ketersediaan</a>
                        <?php endif; ?>
                    </section>

                    <section class="admin-room-card" aria-labelledby="room-vendor-title">
                        <div class="admin-room-card__heading"><h2 id="room-vendor-title">Vendor Luar &amp; Corkage Fee</h2><p>Atur izin vendor/katering dari luar.</p></div>
                        <input type="hidden" name="vendor_luar_diizinkan" value="0">
                        <label class="admin-room-check admin-room-check--toggle"><input type="checkbox" name="vendor_luar_diizinkan" value="1"<?= (bool) ($ruangan['vendor_luar_diizinkan'] ?? true) ? ' checked' : '' ?>><span>Izinkan Vendor Luar</span></label>
                        <label class="admin-room-field"><span>Tarif Corkage Fee (Rp / acara)</span><input type="number" name="corkage_fee" min="0" max="9999999999" step="1" value="<?= e((string) ($ruangan['corkage_fee'] ?? '')) ?>" placeholder="250000"><small>Kosongkan jika pengelola belum menetapkan tarif; permintaan vendor luar akan ditinjau Admin.</small></label>
                        <label class="admin-room-field"><span>Ketentuan Tambahan Vendor <small>Opsional</small></span><textarea name="ketentuan_vendor" rows="4" maxlength="1000" placeholder="Ketentuan akses dan penggunaan vendor luar..."><?= e((string) ($ruangan['ketentuan_vendor'] ?? '')) ?></textarea></label>
                    </section>

                    <div class="admin-room-form-actions">
                        <div data-form-alert class="alert" role="alert" hidden></div>
                        <a class="btn btn--quiet" href="<?= e(url('admin-ruangan')) ?>">Batalkan</a>
                        <button class="btn btn--primary" type="submit"><?= $ruangan === null ? 'Simpan Ruangan' : 'Simpan Perubahan' ?></button>
                    </div>
                    <?php if ($ruangan !== null): ?>
                        <a class="admin-room-danger-link" href="<?= e(url('admin-ruangan-aktivasi', ['id' => (int) $ruangan['id_room'], 'aksi' => (bool) $ruangan['aktif'] ? 'nonaktifkan' : 'aktifkan'])) ?>">
                            <?= (bool) $ruangan['aktif'] ? 'Nonaktifkan Ruangan' : 'Aktifkan Ruangan' ?>
                        </a>
                    <?php endif; ?>
                </aside>
            </form>
        </main>
    </div>
</div>
<?php halaman_selesai(); ?>
