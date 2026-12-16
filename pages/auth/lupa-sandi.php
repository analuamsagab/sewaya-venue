<?php
declare(strict_types=1);

auth_guest();

halaman_mulai('Lupa Kata Sandi', 'page-auth', ['/assets/css/pages/auth.css']);
auth_buka(
    'auth--recovery',
    'Pulihkan akses Anda.',
    'Kami menjaga kenyamanan dan keamanan akun Anda agar setiap rencana acara berjalan tenang.'
);
?>

<div class="auth__view" data-auth-view>
    <a class="auth__back" href="<?= e(url('login')) ?>">
        <?= ikon('chevron-left', 'icon icon--sm') ?>
        <span>Kembali ke halaman masuk</span>
    </a>

    <?= auth_judul('', 'Lupa kata sandi?', 'Masukkan email yang terdaftar untuk menerima tautan atur ulang kata sandi.', false) ?>

    <form class="auth__form" id="forgot-form" method="post" action="<?= e(api_auth('lupa-sandi')) ?>" data-ajax data-success-target="#forgot-success" novalidate>
        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
        <?= auth_alert() ?>

        <?= kolom_input([
            'name'         => 'email',
            'label'        => 'Email',
            'tipe'         => 'email',
            'placeholder'  => 'nama@email.com',
            'autocomplete' => 'email',
            'wajib'        => true,
            'validasi'     => 'email',
        ]) ?>

        <?= tombol('Kirim Tautan Pemulihan', [
            'tipe'  => 'submit',
            'blok'  => true,
            'kelas' => 'auth__submit',
        ]) ?>
    </form>

    <p class="auth__support">Butuh bantuan? Hubungi kami di <a href="tel:+6281234567890">081234567890</a></p>
</div>

<div class="auth__success-view" id="forgot-success" data-auth-success role="status" tabindex="-1" hidden>
    <a class="auth__back" href="<?= e(url('login')) ?>">
        <?= ikon('chevron-left', 'icon icon--sm') ?>
        <span>Kembali ke halaman masuk</span>
    </a>
    <section class="auth__result">
        <span class="auth__result-icon auth__result-icon--success"><?= ikon('mail', 'icon icon--lg') ?></span>
        <h1>Permintaan Diproses</h1>
        <p data-auth-success-message>Jika email terdaftar, instruksi atur ulang kata sandi akan dikirim. Silakan periksa kotak masuk Anda.</p>
        <p class="auth__result-link" data-auth-reset-link hidden>
            <a class="link" href="<?= e(url('lupa-sandi')) ?>">Buka Halaman Password Baru</a>
        </p>
        <div class="auth__result-actions auth__result-actions--split">
            <button class="auth__text-button" type="button" data-auth-resend="#forgot-form">Kirim ulang</button>
            <a class="auth__text-button" href="<?= e(url('login')) ?>">Kembali masuk</a>
        </div>
    </section>
</div>

<?php
auth_tutup();
halaman_selesai();
