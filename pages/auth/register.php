<?php
declare(strict_types=1);

auth_guest();

halaman_mulai('Daftar', 'page-auth', ['/assets/css/pages/auth.css']);
auth_buka(
    'auth--register',
    'Ruang untuk setiap cerita.',
    'Bergabunglah untuk memesan ruang eksklusif, memilih layanan acara, dan mengelola reservasi dengan mudah.'
);
?>

<div class="auth__view" data-auth-view>
    <?= auth_judul('', 'Buat akun VELORA', 'Lengkapi data diri Anda untuk mulai memesan ruang pilihan.', false) ?>

    <form class="auth__form auth__form--compact" method="post" action="<?= e(api_auth('register')) ?>" data-ajax data-success-target="#register-success" novalidate>
        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
        <?= auth_alert() ?>

        <?= kolom_input([
            'name'         => 'nama_lengkap',
            'label'        => 'Nama lengkap',
            'placeholder'  => 'Masukkan nama lengkap',
            'autocomplete' => 'name',
            'maks'         => 100,
            'wajib'        => true,
            'validasi'     => 'nama',
        ]) ?>

        <?= kolom_input([
            'name'         => 'email',
            'label'        => 'Email',
            'tipe'         => 'email',
            'placeholder'  => 'nama@email.com',
            'autocomplete' => 'email',
            'maks'         => 100,
            'wajib'        => true,
            'validasi'     => 'email',
        ]) ?>

        <?= kolom_input([
            'name'        => 'no_telp',
            'label'       => 'Nomor telepon',
            'tipe'        => 'tel',
            'placeholder' => '08xxxxxxxxxx',
            'inputmode'   => 'tel',
            'maks'        => 20,
            'wajib'       => true,
            'validasi'    => 'telepon',
        ]) ?>

        <?= kolom_input([
            'name'         => 'password',
            'label'        => 'Kata sandi',
            'tipe'         => 'password',
            'placeholder'  => 'Min. 8 karakter, huruf besar-kecil, angka atau simbol',
            'autocomplete' => 'new-password',
            'min'          => 8,
            'wajib'        => true,
            'validasi'     => 'sandi',
            'toggle_sandi' => true,
        ]) ?>

        <?= tombol('Daftar', [
            'tipe'  => 'submit',
            'blok'  => true,
            'kelas' => 'auth__submit',
        ]) ?>
    </form>

    <div class="auth__divider"><span>atau</span></div>

    <p class="auth__footer auth__footer--tengah">
        Sudah menjadi anggota? <a class="link" href="<?= e(url('login')) ?>">Masuk sekarang</a>
    </p>
    <p class="auth__support">Butuh bantuan? Hubungi kami di <a href="tel:+6281234567890">081234567890</a></p>
</div>

<section class="auth__result" id="register-success" data-auth-success role="status" tabindex="-1" hidden>
    <span class="auth__result-icon auth__result-icon--success"><?= ikon('circle-check', 'icon icon--lg') ?></span>
    <h1>Registrasi Berhasil</h1>
    <p>Akun VELORA atas nama <strong data-auth-success-name>Anda</strong> telah berhasil dibuat.</p>
    <div class="auth__result-actions">
        <a class="btn btn--primary btn--block" href="<?= e(url('login')) ?>">Masuk ke Akun</a>
    </div>
</section>

<?php
auth_tutup();
halaman_selesai();
