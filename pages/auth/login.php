<?php
declare(strict_types=1);

auth_guest();

$pesanResetBerhasil = flash_get('password_reset');

halaman_mulai('Masuk', 'page-auth', ['/assets/css/pages/auth.css']);
auth_buka(
    'auth--login',
    'Selamat datang kembali.',
    'Masuk untuk melanjutkan pemesanan, melihat riwayat, dan mengatur ruang pilihan Anda.'
);
?>

<div class="auth__view" data-auth-view<?= $pesanResetBerhasil !== null ? ' hidden' : '' ?>>
    <?= auth_judul('', 'Masuk ke akun Anda', 'Gunakan email yang terdaftar sebagai anggota VELORA.', false) ?>

    <form class="auth__form" method="post" action="<?= e(api_auth('login')) ?>" data-ajax data-auth-login novalidate>
        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
        <?= auth_alert() ?>
        <p class="auth__inactive-help" data-account-inactive-help hidden>
            <a class="link" href="tel:+6281234567890">Hubungi Administrator</a>
        </p>

        <?= kolom_input([
            'name'         => 'email',
            'label'        => 'Email',
            'tipe'         => 'email',
            'placeholder'  => 'nama@email.com',
            'autocomplete' => 'email',
            'wajib'        => true,
            'validasi'     => 'email',
        ]) ?>

        <?= kolom_input([
            'name'         => 'password',
            'label'        => 'Kata sandi',
            'tipe'         => 'password',
            'placeholder'  => 'Masukkan kata sandi',
            'autocomplete' => 'current-password',
            'wajib'        => true,
            'validasi'     => 'login-sandi',
            'toggle_sandi' => true,
        ]) ?>

        <div class="auth__row">
            <label class="checkbox">
                <input type="checkbox" name="ingat" value="1">
                <span>Ingat saya</span>
            </label>
            <a class="link" href="<?= e(url('lupa-sandi')) ?>">Lupa kata sandi?</a>
        </div>

        <?= tombol('Masuk', [
            'tipe'  => 'submit',
            'blok'  => true,
            'kelas' => 'auth__submit',
        ]) ?>
    </form>

    <div class="auth__divider"><span>atau</span></div>

    <p class="auth__footer auth__footer--tengah">
        Belum menjadi anggota? <a class="link" href="<?= e(url('register')) ?>">Daftar sekarang</a>
    </p>
    <p class="auth__support">Butuh bantuan? Hubungi kami di <a href="tel:+6281234567890">081234567890</a></p>
</div>

<?php if ($pesanResetBerhasil !== null): ?>
    <section class="auth__result" role="status">
        <span class="auth__result-icon auth__result-icon--success"><?= ikon('circle-check', 'icon icon--lg') ?></span>
        <h1>Password Baru Berhasil</h1>
        <p><?= e($pesanResetBerhasil) ?></p>
        <div class="auth__result-actions">
            <a class="btn btn--primary btn--block" href="<?= e(url('login')) ?>">Masuk ke Akun</a>
        </div>
    </section>
<?php endif; ?>

<?php
auth_tutup();
halaman_selesai();
