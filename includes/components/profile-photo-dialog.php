<?php
declare(strict_types=1);

function dialog_foto_profil(array $user): string
{
    $foto = profil_foto_url($user['foto_profil'] ?? null);
    $nama = (string) ($user['nama_lengkap'] ?? 'Pengguna');

    ob_start();
    ?>
    <dialog class="profile-photo-dialog" data-profile-photo-dialog aria-labelledby="profile-photo-title">
        <header class="profile-photo-dialog__head">
            <div>
                <p class="profile-eyebrow">FOTO PROFIL</p>
                <h2 id="profile-photo-title">Kelola foto profil</h2>
                <p>Format JPG atau PNG, maksimal 2 MB.</p>
            </div>
            <button class="profile-photo-dialog__close" type="button" data-close-photo-dialog aria-label="Tutup dialog">
                <?= ikon('x', 'icon') ?>
            </button>
        </header>

        <div class="profile-photo-dialog__current">
            <span class="profile-photo-dialog__avatar" data-photo-preview>
                <?= avatar_profil($user) ?>
            </span>
            <div>
                <strong><?= e($nama) ?></strong>
                <p data-photo-current-label><?= $foto !== null ? 'Foto profil saat ini' : 'Belum ada foto profil' ?></p>
            </div>
        </div>

        <p class="profile-photo-dialog__message" data-photo-message role="status" aria-live="polite" hidden></p>

        <button id="profile-photo-choose" class="profile-photo-action" type="button" data-photo-choose>
            <span class="profile-photo-action__icon"><?= ikon('upload', 'icon') ?></span>
            <span>Unggah foto dari perangkat</span>
        </button>
        <input class="sr-only" type="file" accept="image/jpeg,image/png" data-photo-input
               form="profile-photo-upload-form" data-error-name="foto" data-error-focus="#profile-photo-choose" aria-label="Pilih foto profil">
        <small class="form-field-error" data-form-error-target="foto" data-form-error-form="profile-photo-upload-form" aria-live="polite" hidden></small>

        <button class="profile-photo-action" type="button" data-camera-start>
            <span class="profile-photo-action__icon"><?= ikon('camera', 'icon') ?></span>
            <span>Ambil foto menggunakan kamera</span>
        </button>

        <div class="profile-camera" data-camera-stage hidden>
            <video data-camera-video autoplay playsinline muted aria-label="Pratinjau kamera"></video>
            <button class="btn btn--primary" type="button" data-camera-capture><?= ikon('camera', 'icon icon--sm') ?> Ambil foto</button>
        </div>
        <button class="profile-photo-action profile-photo-action--repeat" type="button" data-camera-repeat hidden>
            <?= ikon('camera', 'icon icon--sm') ?> Ulangi foto
        </button>

        <form id="profile-photo-upload-form" class="profile-photo-dialog__upload" method="post" enctype="multipart/form-data"
              action="<?= e(api_profil('foto')) ?>" data-ajax data-profile-photo-form>
            <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
            <input type="file" name="foto" accept="image/jpeg,image/png" data-photo-file hidden>
            <div class="profile-form__alert" data-form-alert role="alert" hidden></div>
            <button class="btn btn--primary" type="submit" data-photo-save disabled>Simpan foto</button>
        </form>

        <?php if ($foto !== null): ?>
            <form class="profile-photo-dialog__delete" method="post" action="<?= e(api_profil('foto-hapus')) ?>"
                  data-ajax data-confirm="Hapus foto profil saat ini? Tindakan ini tidak dapat dibatalkan.">
                <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                <div class="profile-form__alert" data-form-alert role="alert" hidden></div>
                <button class="profile-photo-delete" type="submit">
                    <span class="profile-photo-action__icon"><?= ikon('trash-2', 'icon') ?></span>
                    <span>Hapus foto profil</span>
                </button>
            </form>
        <?php endif; ?>

        <button class="btn btn--ghost profile-photo-dialog__cancel" type="button" data-close-photo-dialog>Batal</button>
    </dialog>
    <?php

    return (string) ob_get_clean();
}
