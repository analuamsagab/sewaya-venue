<?php
declare(strict_types=1);

auth_guest();

$token = (string) ($_GET['token'] ?? '');
$reset = null;

if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token) === 1) {
    $stmt = db()->prepare(
        'SELECT id_reset, email FROM password_reset
         WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()
         ORDER BY id_reset DESC LIMIT 1'
    );
    $stmt->execute([hash('sha256', $token)]);
    $reset = $stmt->fetch() ?: null;
}

$masaBerlakuMenit = max(1, (int) config('app.reset_token_minutes', 60));

halaman_mulai('Kata Sandi Baru', 'page-auth', ['/assets/css/pages/auth.css']);
auth_buka(
    'auth--reset',
    'Keamanan akun terjaga.',
    'Demi perlindungan akun, tautan pemulihan hanya berlaku satu kali selama ' . $masaBerlakuMenit . ' menit.'
);
?>

<?php if ($reset === null): ?>
    <section class="auth__result auth__result--error" role="status">
        <span class="auth__result-icon auth__result-icon--error"><?= ikon('circle-alert', 'icon icon--lg') ?></span>
        <h1>Link Reset Tidak Valid</h1>
        <p>Tautan pengaturan ulang kata sandi ini sudah kedaluwarsa atau pernah digunakan. Silakan ajukan tautan baru.</p>
        <div class="auth__result-actions">
            <a class="btn btn--primary btn--block" href="<?= e(url('lupa-sandi')) ?>">Minta Tautan Reset Baru</a>
        </div>
    </section>
<?php else: ?>
    <div class="auth__view" data-auth-view>
        <?= auth_judul('', 'Buat kata sandi baru', 'Masukkan kata sandi baru yang kuat untuk akun VELORA Anda.', false) ?>

        <form class="auth__form auth__form--compact" method="post" action="<?= e(api_auth('sandi-baru')) ?>" data-ajax data-auth-reset data-error-target="#reset-invalid" novalidate>
            <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <?= auth_alert() ?>

            <?= kolom_input([
                'name'         => 'password',
                'label'        => 'Kata sandi baru',
                'tipe'         => 'password',
                'placeholder'  => 'Min. 8 karakter, huruf besar-kecil, angka atau simbol',
                'autocomplete' => 'new-password',
                'min'          => 8,
                'wajib'        => true,
                'validasi'     => 'sandi',
                'toggle_sandi' => true,
            ]) ?>

            <?= kolom_input([
                'name'         => 'ulangi_password',
                'label'        => 'Konfirmasi kata sandi baru',
                'tipe'         => 'password',
                'placeholder'  => 'Ulangi kata sandi baru',
                'autocomplete' => 'new-password',
                'min'          => 8,
                'wajib'        => true,
                'validasi'     => 'ulangi',
                'toggle_sandi' => true,
            ]) ?>

            <?= tombol('Simpan Kata Sandi Baru', [
                'tipe'  => 'submit',
                'blok'  => true,
                'kelas' => 'auth__submit',
            ]) ?>
        </form>
    </div>

    <section class="auth__result auth__result--error" id="reset-invalid" data-auth-invalid role="status" tabindex="-1" hidden>
        <span class="auth__result-icon auth__result-icon--error"><?= ikon('circle-alert', 'icon icon--lg') ?></span>
        <h1>Link Reset Tidak Valid</h1>
        <p>Tautan pengaturan ulang kata sandi ini sudah kedaluwarsa atau pernah digunakan. Silakan ajukan tautan baru.</p>
        <div class="auth__result-actions">
            <a class="btn btn--primary btn--block" href="<?= e(url('lupa-sandi')) ?>">Minta Tautan Reset Baru</a>
        </div>
    </section>

<?php endif; ?>

<?php
auth_tutup();
halaman_selesai();
