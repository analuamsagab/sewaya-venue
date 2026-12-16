/* ============================================================
   Perilaku halaman: kirim form lewat fetch, indikator sandi,
   dan tautan reset dari mode demo lokal.
   ============================================================ */
(() => {
    'use strict';

    const meta = document.querySelector('meta[name="csrf-token"]');
    const csrf = meta ? meta.getAttribute('content') : '';

    async function kirim(url, data) {
        const respons = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': csrf,
            },
            body: JSON.stringify(data),
        });

        try {
            return await respons.json();
        } catch (galat) {
            return { ok: false, message: 'Respons server tidak dapat dibaca (HTTP ' + respons.status + ').' };
        }
    }

    function areaToast() {
        return document.querySelector('[data-toast-region]');
    }

    function aktifkanToast(toast) {
        if (!toast || toast.dataset.toastSiap === '1') {
            return;
        }
        toast.dataset.toastSiap = '1';

        const tutup = () => {
            if (toast.classList.contains('toast--keluar')) {
                return;
            }
            toast.classList.add('toast--keluar');
            window.setTimeout(() => toast.remove(), 180);
        };

        toast.querySelector('[data-toast-close]')?.addEventListener('click', tutup);
        let timer = window.setTimeout(tutup, 5500);
        toast.addEventListener('mouseenter', () => window.clearTimeout(timer));
        toast.addEventListener('mouseleave', () => {
            timer = window.setTimeout(tutup, 1800);
        });
    }

    function tampilkanToast(pesan, variasi = 'success') {
        const teks = String(pesan || '').trim();
        const area = areaToast();
        if (teks === '' || !area) {
            return null;
        }

        const jenis = ['success', 'error', 'info'].includes(variasi) ? variasi : 'info';
        const toast = document.createElement('div');
        toast.className = 'toast toast--' + jenis;
        toast.setAttribute('role', 'status');
        toast.dataset.toast = '';

        const iconWrap = document.createElement('span');
        iconWrap.className = 'toast__icon';
        iconWrap.innerHTML = '<svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons/sprite.svg#icon-'
            + (jenis === 'error' ? 'circle-alert' : jenis === 'info' ? 'info' : 'check')
            + '"></use></svg>';

        const pesanEl = document.createElement('p');
        pesanEl.className = 'toast__message';
        pesanEl.textContent = teks;

        const tutup = document.createElement('button');
        tutup.className = 'toast__close';
        tutup.type = 'button';
        tutup.setAttribute('aria-label', 'Tutup notifikasi');
        tutup.dataset.toastClose = '';
        tutup.innerHTML = '<svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons/sprite.svg#icon-x"></use></svg>';

        toast.append(iconWrap, pesanEl, tutup);
        area.appendChild(toast);
        aktifkanToast(toast);
        return toast;
    }

    document.querySelectorAll('[data-toast]').forEach(aktifkanToast);
    try {
        const toastTertunda = sessionStorage.getItem('velora:toast');
        if (toastTertunda) {
            sessionStorage.removeItem('velora:toast');
            const dataToast = JSON.parse(toastTertunda);
            const sudahAdaToastServer = document.querySelectorAll('[data-toast]').length > 0;
            if (!sudahAdaToastServer && dataToast && typeof dataToast.message === 'string') {
                tampilkanToast(dataToast.message, dataToast.variant || 'success');
            }
        }
    } catch (galat) {
        // sessionStorage dapat tidak tersedia pada mode privat.
    }

    function tampilkanAlert(form, pesan, variasi) {
        const kotak = form.querySelector('[data-form-alert]');
        if (!kotak) {
            return null;
        }

        kotak.hidden = pesan === '';
        kotak.replaceChildren();
        if (pesan !== '') {
            if (form.classList.contains('auth__form')) {
                const judul = document.createElement('strong');
                const deskripsi = document.createElement('span');
                judul.className = 'auth__alert-title';
                deskripsi.className = 'auth__alert-message';

                if (form.hasAttribute('data-auth-login')) {
                    judul.textContent = variasi === 'info' ? 'Akun Dinonaktifkan' : 'Login Gagal';
                } else if (form.dataset.successTarget === '#register-success') {
                    judul.textContent = 'Registrasi Gagal';
                } else if (form.hasAttribute('data-auth-reset')) {
                    judul.textContent = 'Kata Sandi Belum Diperbarui';
                } else {
                    judul.textContent = 'Periksa Kembali';
                }

                deskripsi.textContent = pesan;
                kotak.append(judul, deskripsi);
            } else {
                kotak.textContent = pesan;
            }
        }
        kotak.setAttribute('role', 'alert');
        kotak.classList.remove('alert--error', 'alert--success', 'alert--info');
        kotak.classList.add('alert--' + variasi);

        return kotak;
    }

    /* ---------- Validasi isian saat mengetik ---------- */
    function pesanValidasi(nama, nilai, form) {
        const teks = nilai.trim();

        switch (nama) {
            case 'nama':
                if (teks === '') return 'Nama lengkap wajib diisi.';
                if (teks.length < 2) return 'Nama minimal 2 karakter.';
                if (teks.length > 100) return 'Nama maksimal 100 karakter.';
                return null;

            case 'email':
                if (teks === '') return 'Email wajib diisi.';
                if (teks.length > 100) return 'Email maksimal 100 karakter.';
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(teks)) return 'Format email belum benar.';
                return null;

            case 'telepon': {
                const digit = teks.replace(/\D+/g, '');
                if (digit === '') return 'Nomor telepon wajib diisi.';
                if (digit.length < 8) return 'Nomor telepon minimal 8 angka.';
                if (digit.length > 13) return 'Nomor telepon maksimal 13 angka.';
                return null;
            }

            case 'sandi':
                if (nilai === '') return 'Kata sandi wajib diisi.';
                if ([...nilai].length < 8) return 'Kata sandi minimal 8 karakter.';
                if (new TextEncoder().encode(nilai).length > 72) return 'Kata sandi maksimal 72 byte.';
                if (!/\p{Lu}/u.test(nilai) || !/\p{Ll}/u.test(nilai)) return 'Gunakan huruf besar dan huruf kecil.';
                if (!/[\p{N}\p{S}\p{P}]/u.test(nilai)) return 'Tambahkan angka atau simbol.';
                return null;

            case 'login-sandi':
                if (nilai === '') return 'Kata sandi wajib diisi.';
                return null;

            case 'ulangi': {
                const sandi = form.elements.namedItem('password_baru') || form.elements.namedItem('password');
                if (nilai === '') return 'Ulangi kata sandi wajib diisi.';
                if (sandi && nilai !== sandi.value) return 'Kata sandi belum sama.';
                return null;
            }
        }

        return null;
    }

    const selectorKendali = 'input, select, textarea';

    function kendaliForm(form) {
        return Array.from(form.elements).filter((isian) =>
            isian && ['INPUT', 'SELECT', 'TEXTAREA'].includes(isian.tagName)
        );
    }

    function tersembunyi(isian) {
        return isian.type === 'hidden' || isian.hidden || isian.closest('[hidden]') !== null;
    }

    function namaDasar(nama) {
        return nama.replace(/\[.*$/, '');
    }

    function cariKendali(form, nama) {
        const dasar = namaDasar(nama);
        return kendaliForm(form).filter((isian) =>
            isian.name === nama || isian.dataset.errorName === nama
            || (isian.name && namaDasar(isian.name) === dasar)
        );
    }

    function kelompokIsian(isian, form) {
        if (!isian.name || !['radio', 'checkbox'].includes(isian.type)) return [isian];
        const kelompok = cariKendali(form, isian.name).filter((item) => !item.disabled && !tersembunyi(item));
        const galatKelompokCheckbox = isian.type === 'checkbox'
            && kelompok.some((item) => item.dataset.formErrorShown === '1');
        return isian.type === 'radio' || galatKelompokCheckbox ? (kelompok.length ? kelompok : [isian]) : [isian];
    }

    function targetPesan(form, nama) {
        return Array.from(document.querySelectorAll('[data-form-error-target]')).find((target) =>
            target.dataset.formErrorTarget === nama
            && (form.contains(target) || target.dataset.formErrorForm === form.id)
        ) || null;
    }

    function wadahPesan(isian, kelompok = [isian]) {
        const selectorKelompok = [
            'fieldset', '.admin-room-layout-grid', '.rating-aspect-options',
        ];
        if (kelompok.length > 1) {
            for (const selector of selectorKelompok) {
                const wadah = isian.closest(selector);
                if (wadah && kelompok.every((item) => wadah.contains(item))) return wadah;
            }
        }

        return isian.closest(
            '.field, .booking-field, .admin-service-field, .admin-room-field, .admin-room-upload, ' +
            '.admin-room-check, .admin-service-check, .admin-service-toggle, ' +
            '.admin-room-layout-option__capacity-label, label'
        ) || isian.parentElement;
    }

    function nodePesan(wadah) {
        if (!wadah) return null;
        let node = wadah.querySelector('[data-pesan], [data-rating-error], [data-form-field-error], [data-form-error-target]');
        if (node) return node;

        node = document.createElement('small');
        node.className = 'form-field-error';
        node.dataset.formFieldError = '';
        node.setAttribute('aria-live', 'polite');
        node.hidden = true;

        if (wadah.matches('.admin-room-check, .admin-service-check, .admin-service-toggle, .admin-room-status-choice')) {
            wadah.insertAdjacentElement('afterend', node);
        } else {
            wadah.append(node);
        }
        return node;
    }

    function tampilkanPesan(isian, pesan, kelompok = [isian]) {
        const wadah = wadahPesan(isian, kelompok);
        const kotak = nodePesan(wadah);
        if (pesan !== null) {
            if (kotak) {
                if (!kotak.id) kotak.id = 'form-error-' + Math.random().toString(36).slice(2, 10);
                kotak.textContent = pesan;
                kotak.hidden = false;
            }
            kelompok.forEach((kendali) => {
                kendali.setAttribute('aria-invalid', 'true');
                if (kotak) {
                    const describedBy = (kendali.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
                    if (!describedBy.includes(kotak.id)) {
                        kendali.setAttribute('aria-describedby', [...describedBy, kotak.id].join(' '));
                        kendali.dataset.formErrorDescribedbyAdded = kotak.id;
                    }
                    kendali.setAttribute('aria-errormessage', kotak.id);
                    kendali.dataset.formErrorId = kotak.id;
                }
                kendali.dataset.formErrorShown = '1';
            });
            return false;
        }

        kelompok.forEach((kendali) => {
            kendali.removeAttribute('aria-invalid');
            const errorId = kendali.dataset.formErrorId;
            const addedDescription = kendali.dataset.formErrorDescribedbyAdded;
            if (addedDescription) {
                const descriptions = (kendali.getAttribute('aria-describedby') || '')
                    .split(/\s+/).filter((id) => id && id !== addedDescription);
                if (descriptions.length) kendali.setAttribute('aria-describedby', descriptions.join(' '));
                else kendali.removeAttribute('aria-describedby');
                delete kendali.dataset.formErrorDescribedbyAdded;
            }
            if (errorId && kendali.getAttribute('aria-errormessage') === errorId) kendali.removeAttribute('aria-errormessage');
            delete kendali.dataset.formErrorId;
            delete kendali.dataset.formErrorShown;
        });
        if (kotak) {
            kotak.textContent = '';
            kotak.hidden = true;
        }
        return true;
    }

    function pesanValiditas(isian) {
        const valid = isian.validity;
        if (!valid || valid.valid) return null;
        if (valid.valueMissing) {
            if (isian.type === 'checkbox') return 'Centang pilihan ini untuk melanjutkan.';
            if (isian.type === 'radio') return 'Pilih salah satu opsi.';
            if (isian.type === 'file') return 'Pilih berkas yang diminta.';
            if (isian.tagName === 'SELECT') return 'Pilih salah satu opsi.';
            return isian.dataset.requiredError || 'Field ini wajib diisi.';
        }
        if (valid.typeMismatch) return isian.type === 'email' ? 'Masukkan alamat email yang valid.' : 'Format isian belum benar.';
        if (valid.tooShort) return 'Isian minimal ' + isian.minLength + ' karakter.';
        if (valid.tooLong) return 'Isian maksimal ' + isian.maxLength + ' karakter.';
        if (valid.rangeUnderflow) return 'Nilai minimal ' + isian.min + '.';
        if (valid.rangeOverflow) return 'Nilai maksimal ' + isian.max + '.';
        if (valid.stepMismatch) return 'Gunakan kelipatan ' + isian.step + '.';
        if (valid.patternMismatch) return isian.dataset.patternError || 'Format isian belum sesuai.';
        if (valid.badInput) return 'Masukkan nilai dengan format yang benar.';
        return isian.validationMessage || 'Periksa kembali isian ini.';
    }

    function pesanKendali(isian, form) {
        const namaValidasi = isian.dataset.validasi;
        const kosongOpsional = !isian.required && (isian.value || '') === '';
        if (namaValidasi && !kosongOpsional) {
            const pesan = pesanValidasi(namaValidasi, isian.value || '', form);
            if (pesan !== null) return pesan;
        }
        return pesanValiditas(isian);
    }

    function periksaIsian(isian, paksa) {
        const form = isian.form;
        if (!form || !isian.willValidate || isian.disabled) return true;
        if (tersembunyi(isian)) {
            if (isian.dataset.formErrorShown === '1') tampilkanPesan(isian, null);
            return true;
        }
        if (!paksa && isian.dataset.sentuh !== '1' && isian.dataset.formErrorShown !== '1') return true;

        const kelompok = kelompokIsian(isian, form);
        if (kelompok.length > 1) {
            const tidakValid = kelompok.find((item) => item.willValidate && !item.validity.valid);
            return tampilkanPesan(isian, tidakValid ? pesanKendali(tidakValid, form) : null, kelompok);
        }
        return tampilkanPesan(isian, pesanKendali(isian, form));
    }

    function validasiSemua(form) {
        let benar = true;
        const sudahDiperiksa = new Set();
        kendaliForm(form).forEach((isian) => {
            if (!isian.willValidate || isian.disabled || tersembunyi(isian)) return;
            const kunci = isian.type === 'radio' && isian.name ? 'radio:' + isian.name : isian;
            if (sudahDiperiksa.has(kunci)) return;
            sudahDiperiksa.add(kunci);
            if (!periksaIsian(isian, true)) benar = false;
        });
        return benar;
    }

    function bersihkanGalat(form) {
        kendaliForm(form).forEach((isian) => {
            if (isian.dataset.formErrorShown !== '1' && isian.getAttribute('aria-invalid') !== 'true') return;
            tampilkanPesan(isian, null, kelompokIsian(isian, form));
        });
        document.querySelectorAll('[data-form-error-target]').forEach((target) => {
            if (form.contains(target) || target.dataset.formErrorForm === form.id) {
                target.textContent = '';
                target.hidden = true;
            }
        });
    }

    function terapkanGalat(form, galat) {
        const belumDipetakan = [];
        if (!galat || typeof galat !== 'object') return belumDipetakan;
        Object.entries(galat).forEach(([nama, pesan]) => {
            if (typeof pesan !== 'string' || pesan === '') return;
            const kelompok = cariKendali(form, nama).filter((isian) => !isian.disabled && !tersembunyi(isian));
            if (kelompok.length === 0) {
                const target = targetPesan(form, nama);
                if (target) {
                    if (!target.id) target.id = 'form-error-' + Math.random().toString(36).slice(2, 10);
                    target.textContent = pesan;
                    target.hidden = false;
                } else {
                    belumDipetakan.push(pesan);
                }
                return;
            }
            tampilkanPesan(kelompok[0], pesan, kelompok);
        });
        return belumDipetakan;
    }

    function fokusGalatPertama(form) {
        const pertama = kendaliForm(form).find((isian) => isian.getAttribute('aria-invalid') === 'true' && !tersembunyi(isian));
        if (pertama) {
            const selectorFokus = pertama.dataset.errorFocus;
            const tujuan = selectorFokus ? (form.querySelector(selectorFokus) || document.querySelector(selectorFokus)) : pertama;
            tujuan?.focus({ preventScroll: true });
            (tujuan || pertama).scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }

    window.VeloraFormValidation = {
        apply: terapkanGalat,
        clear: bersihkanGalat,
        focusFirst: fokusGalatPertama,
        show: (form, nama, pesan) => {
            const kelompok = cariKendali(form, nama).filter((isian) => !isian.disabled && !tersembunyi(isian));
            return kelompok.length ? tampilkanPesan(kelompok[0], pesan, kelompok) : false;
        },
        validate: (form) => validasiSemua(form),
    };

    document.querySelectorAll('form[data-ajax], form[data-rating-form], form[data-ticket-scan-form], form[data-ticket-finish-form]')
        .forEach((form) => { form.noValidate = true; });

    document.querySelectorAll(selectorKendali).forEach((isian) => {
        const form = isian.form;
        if (!form || !(form.hasAttribute('data-ajax') || form.hasAttribute('data-rating-form')
            || form.hasAttribute('data-ticket-scan-form') || form.hasAttribute('data-ticket-finish-form'))) return;

        isian.addEventListener('input', () => {
            if (isian.dataset.sentuh === '1' || isian.dataset.formErrorShown === '1') periksaIsian(isian, false);
            if (isian.name === 'password' || isian.name === 'password_baru') {
                const ulangi = form.elements.namedItem('ulangi_password');
                if (ulangi && ulangi.value !== '') periksaIsian(ulangi, true);
            }
        });
        isian.addEventListener('change', () => {
            if (isian.dataset.sentuh === '1' || isian.dataset.formErrorShown === '1') periksaIsian(isian, false);
        });
        isian.addEventListener('blur', () => {
            isian.dataset.sentuh = '1';
            periksaIsian(isian, false);
        });
    });

    document.querySelectorAll('form[data-ajax]').forEach((form) => {
        const tombolKirim = form.querySelector('[type="submit"]');

        form.addEventListener('submit', async (peristiwa) => {
            peristiwa.preventDefault();

            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
                return;
            }

            if (form.dataset.sibuk === '1') {
                return;
            }

            bersihkanGalat(form);
            tampilkanAlert(form, '', 'info');
            const bantuanAkunNonaktif = form.querySelector('[data-account-inactive-help]');
            if (bantuanAkunNonaktif) {
                bantuanAkunNonaktif.hidden = true;
            }

            if (!validasiSemua(form)) {
                tampilkanAlert(form, 'Periksa kembali isian Anda.', 'error');
                fokusGalatPertama(form);
                return;
            }

            form.dataset.sibuk = '1';
            if (tombolKirim) {
                tombolKirim.disabled = true;
            }

            try {
                let hasil;
                if (form.enctype === 'multipart/form-data') {
                    const respons = await fetch(form.dataset.ajax || form.action, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-Token': csrf,
                        },
                        body: new FormData(form),
                    });
                    try {
                        hasil = await respons.json();
                    } catch (galat) {
                        hasil = { ok: false, message: 'Respons server tidak dapat dibaca (HTTP ' + respons.status + ').' };
                    }
                } else {
                    const data = Object.fromEntries(new FormData(form).entries());
                    hasil = await kirim(form.dataset.ajax || form.action, data);
                }

                if (!hasil.ok) {
                    const tautanResetKedaluwarsa = form.hasAttribute('data-auth-reset')
                        && /tautan reset (?:sudah )?kedaluwarsa|tautan reset tidak valid/i.test(hasil.message || '');
                    if (tautanResetKedaluwarsa) {
                        const selector = form.dataset.errorTarget;
                        const target = selector ? document.querySelector(selector) : null;
                        const tampilanForm = form.closest('[data-auth-view]');
                        if (target && tampilanForm) {
                            tampilanForm.hidden = true;
                            target.hidden = false;
                            target.focus({ preventScroll: true });
                            return;
                        }
                    }

                    const akunNonaktif = form.hasAttribute('data-auth-login')
                        && /akun anda tidak aktif/i.test(hasil.message || '');
                    const galatTakTerpetakan = terapkanGalat(form, hasil.errors);
                    const pesanGalat = [hasil.message || 'Terjadi kesalahan.', ...galatTakTerpetakan].join(' ');
                    const kotakGalat = tampilkanAlert(form, pesanGalat, akunNonaktif ? 'info' : 'error');
                    if (!kotakGalat) {
                        tampilkanToast(pesanGalat, akunNonaktif ? 'info' : 'error');
                    }
                    if (bantuanAkunNonaktif) {
                        bantuanAkunNonaktif.hidden = !akunNonaktif;
                    }

                    fokusGalatPertama(form);
                    return;
                }

                if (hasil.data && hasil.data.redirect) {
                    if (hasil.message) {
                        try {
                            sessionStorage.setItem('velora:toast', JSON.stringify({
                                message: hasil.message,
                                variant: 'success',
                            }));
                        } catch (galat) {
                            // Abaikan bila sessionStorage tidak tersedia.
                        }
                    }
                    window.location.href = hasil.data.redirect;
                    return;
                }

                const selectorHasil = form.dataset.successTarget;
                const targetHasil = selectorHasil ? document.querySelector(selectorHasil) : null;
                const tampilanForm = form.closest('[data-auth-view]');
                if (targetHasil && tampilanForm) {
                    const pesanHasil = targetHasil.querySelector('[data-auth-success-message]');
                    if (pesanHasil && hasil.message) {
                        pesanHasil.textContent = hasil.message;
                    }

                    const namaHasil = targetHasil.querySelector('[data-auth-success-name]');
                    const nama = hasil.data && typeof hasil.data.nama === 'string' ? hasil.data.nama : '';
                    if (namaHasil && nama !== '') {
                        namaHasil.textContent = nama;
                    }

                    const tautanReset = targetHasil.querySelector('[data-auth-reset-link]');
                    const resetUrl = hasil.data && typeof hasil.data.reset_url === 'string' ? hasil.data.reset_url : '';
                    const linkReset = tautanReset?.querySelector('a');
                    if (tautanReset && linkReset && resetUrl !== '') {
                        linkReset.href = resetUrl;
                        tautanReset.hidden = false;
                    }

                    tampilanForm.hidden = true;
                    targetHasil.hidden = false;
                    targetHasil.focus({ preventScroll: true });

                    return;
                }

                const resetUrl = hasil.data && typeof hasil.data.reset_url === 'string'
                    ? hasil.data.reset_url
                    : '';
                if (resetUrl !== '') {
                    const kotak = tampilkanAlert(form, hasil.message || 'Berhasil.', 'success');
                    if (kotak) {
                        const tautan = document.createElement('a');
                        tautan.href = resetUrl;
                        tautan.textContent = 'Buka tautan reset';
                        kotak.append(' ');
                        kotak.appendChild(tautan);
                    } else {
                        tampilkanToast(hasil.message || 'Berhasil.', 'success');
                    }
                } else {
                    tampilkanToast(hasil.message || 'Berhasil.', 'success');
                }

                if (form.dataset.reset !== undefined) {
                    form.reset();
                }
            } catch (galat) {
                const kotakGalat = tampilkanAlert(form, 'Tidak dapat menghubungi server. Coba lagi.', 'error');
                if (!kotakGalat) {
                    tampilkanToast('Tidak dapat menghubungi server. Coba lagi.', 'error');
                }
            } finally {
                form.dataset.sibuk = '';
                if (tombolKirim) {
                    tombolKirim.disabled = false;
                }
            }
        });
    });

    document.querySelectorAll('[data-auth-resend]').forEach((button) => {
        button.addEventListener('click', () => {
            const selectorForm = button.getAttribute('data-auth-resend');
            const form = selectorForm ? document.querySelector(selectorForm) : null;
            const targetHasil = button.closest('[data-auth-success]');
            const tampilanForm = form?.closest('[data-auth-view]');
            if (!form || !targetHasil || !tampilanForm || form.dataset.sibuk === '1') {
                return;
            }

            targetHasil.hidden = true;
            tampilanForm.hidden = false;
            form.requestSubmit();
        });
    });

    document.querySelectorAll('[data-stock-unlimited]').forEach((checkbox) => {
        const stockInput = checkbox.form?.querySelector('[data-stock-total]');
        if (!stockInput) {
            return;
        }

        const syncStockInput = () => {
            stockInput.disabled = checkbox.checked;
            stockInput.required = !checkbox.checked;
        };

        checkbox.addEventListener('change', syncStockInput);
        syncStockInput();
    });

    /* ---------- Kekuatan kata sandi ---------- */
    const labelTingkat = ['Sangat lemah', 'Lemah', 'Cukup', 'Baik', 'Kuat'];

    function hitungKekuatan(nilai) {
        if (nilai === '') {
            return -1;
        }

        const aturan = [
            [...nilai].length >= 8,
            /\p{Lu}/u.test(nilai),
            /\p{Ll}/u.test(nilai),
            /[\p{N}\p{S}\p{P}]/u.test(nilai),
        ];

        if (new TextEncoder().encode(nilai).length > 72) {
            return 0;
        }

        return aturan.filter(Boolean).length;
    }

    document.querySelectorAll('[data-meter]').forEach((meter) => {
        const nama = meter.dataset.untuk;
        const isian = document.querySelector('input[name="' + nama + '"]');
        const teks = meter.querySelector('[data-meter-text]');

        if (!isian || !teks) {
            return;
        }

        const perbarui = () => {
            const nilai = isian.value;
            const tingkat = hitungKekuatan(nilai);

            meter.dataset.level = String(Math.max(tingkat, 0));
            meter.dataset.terisi = nilai === '' ? '0' : '1';
            teks.textContent = tingkat < 0 ? 'Belum diisi' : labelTingkat[tingkat];
        };

        isian.addEventListener('input', perbarui);
        perbarui();
    });

    document.querySelectorAll('[data-toggle-password]').forEach((button) => {
        const input = document.getElementById(button.getAttribute('aria-controls') || '');
        const use = button.querySelector('use');
        if (!input || !use) return;

        button.addEventListener('click', () => {
            const tampil = input.type === 'password';
            input.type = tampil ? 'text' : 'password';
            button.setAttribute('aria-label', tampil ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
            button.setAttribute('aria-pressed', tampil ? 'true' : 'false');
            use.setAttribute('href', '/assets/icons/sprite.svg#icon-' + (tampil ? 'eye-off' : 'eye'));
        });
    });

    /* ---------- Perbarui hasil katalog saat urutan berubah ---------- */
    document.querySelectorAll('[data-submit-change]').forEach((isian) => {
        isian.addEventListener('change', () => {
            if (isian.form) {
                isian.form.requestSubmit();
            }
        });
    });

    /* ---------- Rentang harga pada filter katalog ---------- */
    document.querySelectorAll('[data-price-range]').forEach((rentang) => {
        const minimum = rentang.querySelector('[data-price-min]');
        const maksimum = rentang.querySelector('[data-price-max]');
        const track = rentang.querySelector('[data-price-track]');
        const fill = rentang.querySelector('[data-price-fill]');
        const output = rentang.querySelector('[data-price-output]');

        if (!minimum || !maksimum || !track || !fill || !output) {
            return;
        }

        const formatRupiah = (nilai) => new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            maximumFractionDigits: 0,
        }).format(nilai).replace(/\s/g, '');

        const perbarui = (penggerak) => {
            const batasMin = Number(minimum.min);
            const batasMax = Number(minimum.max);
            let nilaiMin = Number(minimum.value);
            let nilaiMax = Number(maksimum.value);

            if (nilaiMin > nilaiMax) {
                if (penggerak === minimum) {
                    nilaiMax = nilaiMin;
                    maksimum.value = String(nilaiMax);
                } else {
                    nilaiMin = nilaiMax;
                    minimum.value = String(nilaiMin);
                }
            }

            const rentang = Math.max(1, batasMax - batasMin);
            const awal = ((nilaiMin - batasMin) / rentang) * 100;
            const akhir = ((nilaiMax - batasMin) / rentang) * 100;
            fill.style.left = awal + '%';
            fill.style.width = (akhir - awal) + '%';
            minimum.style.zIndex = nilaiMin >= batasMax - Number(minimum.step) ? '3' : '2';
            maksimum.style.zIndex = '2';
            output.textContent = formatRupiah(nilaiMin) + ' – ' + formatRupiah(nilaiMax);
        };

        minimum.addEventListener('input', () => perbarui(minimum));
        maksimum.addEventListener('input', () => perbarui(maksimum));
        perbarui(null);
    });

    /* ---------- Bagikan detail ruangan ---------- */
    document.querySelectorAll('[data-share-room]').forEach((tombol) => {
        tombol.addEventListener('click', async () => {
            const judul = document.querySelector('.room-page-header h1')?.textContent?.trim() || document.title;
            const data = { title: judul, url: window.location.href };

            try {
                if (navigator.share) {
                    await navigator.share(data);
                } else if (navigator.clipboard) {
                    await navigator.clipboard.writeText(data.url);
                }
            } catch (galat) {
                // Dialog berbagi dapat ditutup pengguna; tidak perlu mengubah halaman.
            }
        });
    });

    /* ---------- Pratinjau opsi pemesanan di halaman detail ruangan ---------- */
    document.querySelectorAll('[data-room-booking]').forEach((panel) => {
        const hourlyRate = Number(panel.dataset.hourlyRate || 0);
        const sessionRate = Number(panel.dataset.sessionRate || 0);
        const dailyRate = Number(panel.dataset.dailyRate || 0);
        const serviceFee = Number(panel.dataset.serviceFee || 0);
        const vendorOutsideAllowed = panel.dataset.vendorOutsideAllowed === '1';
        const durationOptions = panel.querySelector('[data-booking-durations]');
        const startDate = panel.querySelector('[data-booking-start-date]');
        const endDate = panel.querySelector('[data-booking-end-date]');
        const batasTanggalAkhir = endDate?.getAttribute('max') || '';
        const startTime = panel.querySelector('[data-booking-start-time]');
        const endTime = panel.querySelector('[data-booking-end-time]');
        const participants = panel.querySelector('[data-booking-participants]');
        const hourlyFields = panel.querySelector('[data-hourly-fields]');
        const multiDayField = panel.querySelector('[data-multi-day-field]');
        const sessionPeriods = panel.querySelector('[data-session-periods]');
        const fullDayBlock = panel.querySelector('[data-session-full-day]');
        const priceDisplay = panel.querySelector('[data-booking-price-display]');
        const priceUnit = panel.querySelector('[data-booking-price-unit]');
        const baseLabel = panel.querySelector('[data-booking-base-label]');
        const baseTotal = panel.querySelector('[data-booking-base-total]');
        const discountRow = panel.querySelector('[data-booking-discount-row]');
        const discountLabel = panel.querySelector('[data-booking-discount-label]');
        const discountTotal = panel.querySelector('[data-booking-discount-total]');
        const serviceTotal = panel.querySelector('[data-booking-service-total]');
        const serviceRow = panel.querySelector('[data-booking-service-row]');
        const grandTotal = panel.querySelector('[data-booking-grand-total]');
        const grandLabel = panel.querySelector('[data-booking-grand-label]');
        const availability = panel.querySelector('[data-booking-availability]');
        const addonRow = panel.querySelector('[data-booking-addon-row]');
        const addonTotalDisplay = panel.querySelector('[data-booking-addon-total]');
        const vendorRow = panel.querySelector('[data-booking-vendor-row]');
        const vendorLabel = panel.querySelector('[data-booking-vendor-label]');
        const vendorTotalDisplay = panel.querySelector('[data-booking-vendor-total]');
        const addonTriggerLabel = panel.querySelector('[data-addon-trigger-label]');
        const vendorTriggerLabel = panel.querySelector('[data-vendor-trigger-label]');
        const addonTriggerIcon = panel.querySelector('[data-addon-trigger-icon] use');
        const vendorTriggerIcon = panel.querySelector('[data-vendor-trigger-icon] use');
        const addonSummary = panel.querySelector('[data-addon-summary]');
        const vendorSummary = panel.querySelector('[data-vendor-summary]');
        const addonClear = panel.querySelector('[data-clear-room-option="addon"]');
        const vendorClear = panel.querySelector('[data-clear-room-option="vendor"]');
        const bookingForm = panel.querySelector('[data-room-booking-form]');
        const optionsValue = bookingForm?.querySelector('[data-booking-options-value]');
        const endDateValue = bookingForm?.querySelector('[data-booking-end-date-value]');
        const startTimeValue = bookingForm?.querySelector('[data-booking-start-time-value]');
        const endTimeValue = bookingForm?.querySelector('[data-booking-end-time-value]');
        const addonDialog = document.getElementById('room-addon-dialog');
        const vendorDialog = document.getElementById('room-vendor-dialog');
        const vendorDialogTotalWrap = vendorDialog?.querySelector('[data-vendor-dialog-total-wrap]');
        const vendorDialogTotal = vendorDialog?.querySelector('[data-vendor-dialog-total]');
        const vendorDialogNote = vendorDialog?.querySelector('[data-vendor-dialog-note]');
        const vendorValidation = vendorDialog?.querySelector('[data-vendor-validation]');

        const rupiah = (nilai) => 'Rp' + Math.round(nilai).toLocaleString('id-ID');
        const radioValue = (nama, akar = panel) => akar.querySelector('input[name="' + nama + '"]:checked')?.value || '';
        const setTriggerIcon = (ikon, nama) => {
            ikon?.setAttribute('href', '/assets/icons/sprite.svg#icon-' + nama);
        };
        const durasiTerpilih = () => radioValue('jenis_durasi');
        let pilihanAddon = [];
        let permintaanAddon = '';
        let pilihanVendor = null;
        let elemenSebelumDialog = null;

        function tanggalKeWaktu(tanggal) {
            if (!tanggal) {
                return null;
            }

            const [tahun, bulan, hari] = tanggal.split('-').map(Number);
            return new Date(tahun, bulan - 1, hari);
        }

        function hitungJumlahHari() {
            const mulai = tanggalKeWaktu(startDate?.value);
            const selesai = tanggalKeWaktu(endDate?.value);

            if (!mulai || !selesai || selesai < mulai) {
                return 0;
            }

            return Math.floor((selesai - mulai) / 86400000) + 1;
        }

        function hitungHargaDasar() {
            const jenis = durasiTerpilih();

            if (jenis === 'per_sesi') {
                const sesi = radioValue('jenis_sesi');
                const harga = sesi === 'full_day' ? dailyRate : sessionRate;
                return {
                    jumlah: harga,
                    label: sesi === 'full_day' ? 'Full-Day · 1 hari' : 'Half-Day · 1 sesi',
                    unit: sesi === 'full_day' ? '/ hari' : '/ sesi',
                    hargaUtama: harga,
                    unitUtama: sesi === 'full_day' ? '/ hari' : '/ sesi',
                    valid: harga > 0,
                };
            }

            if (jenis === 'multi_hari') {
                const jumlahHari = hitungJumlahHari();
                return {
                    jumlah: dailyRate * jumlahHari,
                    label: rupiah(dailyRate) + ' × ' + jumlahHari + ' hari',
                    unit: '/ hari',
                    hargaUtama: dailyRate,
                    unitUtama: '/ hari',
                    valid: jumlahHari >= 2 && jumlahHari <= 7 && dailyRate > 0,
                };
            }

            const [mulaiJam, mulaiMenit] = (startTime?.value || '').split(':').map(Number);
            const [selesaiJam, selesaiMenit] = (endTime?.value || '').split(':').map(Number);
            const menit = (selesaiJam * 60 + selesaiMenit) - (mulaiJam * 60 + mulaiMenit);
            const jam = menit > 0 ? menit / 60 : 0;
            const jamLabel = Number.isInteger(jam) ? String(jam) : jam.toFixed(1).replace('.', ',');
            const rentangValid = Number.isFinite(mulaiJam) && Number.isFinite(mulaiMenit)
                && Number.isFinite(selesaiJam) && Number.isFinite(selesaiMenit)
                && mulaiMenit === 0 && selesaiMenit === 0
                && mulaiJam >= 8 && selesaiJam <= 17
                && jam >= 1 && jam <= 8 && Number.isInteger(jam);

            return {
                jumlah: hourlyRate * jam,
                label: rupiah(hourlyRate) + ' × ' + jamLabel + ' jam',
                unit: '/ jam',
                hargaUtama: hourlyRate,
                unitUtama: '/ jam',
                valid: rentangValid && hourlyRate > 0,
            };
        }

        function hitungDiskon(harga) {
            const jenis = durasiTerpilih();
            const jumlahHari = hitungJumlahHari();
            const sesi = radioValue('jenis_sesi');
            const waktuMulai = (startTime?.value || '').split(':').map(Number);
            const waktuSelesai = (endTime?.value || '').split(':').map(Number);
            const menitMulai = waktuMulai.length === 2 && waktuMulai.every(Number.isFinite) ? waktuMulai[0] * 60 + waktuMulai[1] : 0;
            const menitSelesai = waktuSelesai.length === 2 && waktuSelesai.every(Number.isFinite) ? waktuSelesai[0] * 60 + waktuSelesai[1] : 0;
            const jam = jenis === 'per_jam' && menitSelesai > menitMulai ? (menitSelesai - menitMulai) / 60 : 0;
            const persen = jenis === 'per_jam' && jam >= 4 ? 5
                : jenis === 'per_sesi' && sesi === 'full_day' ? 10
                    : jenis === 'multi_hari' && jumlahHari === 7 ? 15
                        : jenis === 'multi_hari' && jumlahHari >= 3 ? 10 : 0;
            return { persen, jumlah: Math.round(harga.jumlah * persen / 100) };
        }

        function tanggalDitambahHari(tanggal, jumlah) {
            if (!tanggal) return '';
            const date = tanggalKeWaktu(tanggal);
            if (!date) return '';
            date.setDate(date.getDate() + jumlah);
            return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
        }

        function perbaruiBatasMultiHari() {
            if (!startDate || !endDate || durasiTerpilih() !== 'multi_hari' || !startDate.value) {
                return;
            }
            const minimum = tanggalDitambahHari(startDate.value, 1);
            const maksimumRentang = tanggalDitambahHari(startDate.value, 6);
            const maksimumJendela = batasTanggalAkhir || maksimumRentang;
            const maksimum = maksimumRentang < maksimumJendela ? maksimumRentang : maksimumJendela;
            endDate.min = minimum;
            endDate.max = maksimum;
            if (endDate.value < minimum) endDate.value = minimum;
            if (endDate.value > maksimum) endDate.value = maksimum;
        }

        function sinkronkanDataForm() {
            if (!bookingForm) {
                return;
            }

            const jenis = durasiTerpilih();
            const sesi = radioValue('jenis_sesi');
            const periode = radioValue('periode_sesi');
            let waktuMulai = startTime?.value || '09:00';
            let waktuSelesai = endTime?.value || '12:00';
            if (jenis === 'per_sesi') {
                if (sesi === 'full_day') {
                    waktuMulai = '08:00';
                    waktuSelesai = '17:00';
                } else if (periode === 'siang') {
                    waktuMulai = '13:00';
                    waktuSelesai = '17:00';
                } else {
                    waktuMulai = '08:00';
                    waktuSelesai = '12:00';
                }
            } else if (jenis === 'multi_hari') {
                waktuMulai = '08:00';
                waktuSelesai = '17:00';
            }

            if (startTimeValue) startTimeValue.value = waktuMulai;
            if (endTimeValue) endTimeValue.value = waktuSelesai;
            if (endDateValue) endDateValue.value = jenis === 'multi_hari'
                ? (endDate?.value || '')
                : (startDate?.value || '');

            if (optionsValue) {
                const jenisKonsumsi = pilihanVendor?.jenisVendor === 'dalam' ? 'dalam'
                    : pilihanVendor?.jenisVendor === 'luar' ? 'luar' : 'none';
                const options = {
                    addons: pilihanAddon.map((item) => ({ id_addon: item.id, jumlah: item.jumlah })),
                    permintaan_addon: permintaanAddon,
                    konsumsi: {
                        jenis: jenisKonsumsi,
                        paket: jenisKonsumsi === 'dalam'
                            ? (pilihanVendor.paket || []).map((item) => ({ id_package: item.id, jumlah: item.jumlah }))
                            : [],
                        vendor_nama: pilihanVendor?.nama || '',
                        vendor_layanan: pilihanVendor?.layanan || '',
                    },
                };
                optionsValue.value = JSON.stringify(options);
            }
        }

        function ringkasanHargaVendor() {
            if (!pilihanVendor || pilihanVendor.jenisVendor !== 'dalam') {
                return { jumlah: 0, valid: true, adaPaket: false };
            }

            const paket = pilihanVendor.paket || [];
            const adaPaket = paket.length > 0;
            const valid = paket.every((item) => item.harga !== null);
            const jumlah = valid
                ? paket.reduce((total, item) => total + (item.harga * item.jumlah), 0)
                : 0;

            return { jumlah, valid, adaPaket };
        }

        function renderRingkasanPembayaran() {
            const harga = hitungHargaDasar();
            const diskon = hitungDiskon(harga);
            const jenis = durasiTerpilih();
            const vendor = ringkasanHargaVendor();
            const vendorLuar = pilihanVendor?.jenisVendor === 'luar';
            const customAddon = permintaanAddon !== '';
            const perluPenawaran = pilihanAddon.length > 0 || vendorLuar || customAddon
                || (pilihanVendor?.jenisVendor === 'dalam' && !vendor.valid);
            const corkageFee = Number(panel.dataset.corkageFee || 0);

            if (priceDisplay) {
                priceDisplay.textContent = harga.valid ? rupiah(harga.hargaUtama) : '—';
            }
            if (priceUnit) {
                priceUnit.textContent = harga.unitUtama;
            }
            if (baseLabel) {
                baseLabel.textContent = harga.label;
            }
            if (baseTotal) {
                baseTotal.textContent = harga.valid ? rupiah(harga.jumlah) : '—';
            }
            if (discountRow) {
                discountRow.hidden = !harga.valid || diskon.jumlah <= 0;
            }
            if (discountLabel) {
                discountLabel.textContent = 'Diskon sewa (' + diskon.persen + '%)';
            }
            if (discountTotal) {
                discountTotal.textContent = '−' + rupiah(diskon.jumlah);
            }
            if (serviceTotal) {
                serviceTotal.textContent = rupiah(serviceFee);
            }
            if (serviceRow) {
                serviceRow.hidden = serviceFee <= 0;
            }
            if (addonRow) {
                addonRow.hidden = pilihanAddon.length === 0;
            }
            if (addonTotalDisplay) {
                addonTotalDisplay.textContent = pilihanAddon.length > 0
                    ? 'Harga final ditetapkan Admin'
                    : rupiah(0);
            }
            if (vendorRow) {
                vendorRow.hidden = !pilihanVendor;
            }
            if (vendorLabel) {
                vendorLabel.textContent = vendorLuar ? 'Vendor luar & corkage fee' : 'Biaya konsumsi';
            }
            if (vendorTotalDisplay) {
                vendorTotalDisplay.textContent = vendorLuar
                    ? 'Jasa dibayar langsung; corkage ditinjau Admin'
                    : vendor.valid
                        ? rupiah(vendor.jumlah)
                        : 'Harga ditetapkan Admin';
            }
            if (grandLabel) {
                grandLabel.textContent = perluPenawaran ? 'Subtotal sementara' : 'Estimasi tagihan';
            }
            if (grandTotal) {
                grandTotal.textContent = !harga.valid
                    ? '—'
                    : perluPenawaran
                        ? 'Menunggu harga final'
                        : rupiah(harga.jumlah - diskon.jumlah + vendor.jumlah + corkageFee + serviceFee);
            }

            if (availability) {
                availability.lastChild.textContent = harga.valid
                    ? ' Ketersediaan akan dikonfirmasi saat pemesanan.'
                    : jenis === 'per_jam'
                        ? ' Jam selesai harus setelah jam mulai.'
                        : jenis === 'multi_hari' && (hitungJumlahHari() < 2 || hitungJumlahHari() > 7)
                            ? ' Pilih rentang 2–7 hari; tanggal akhir dihitung sebagai hari sewa.'
                            : jenis === 'per_sesi' && radioValue('jenis_sesi') === 'half_day' && sessionRate <= 0
                                ? ' Tarif Half-Day untuk ruangan ini belum ditetapkan.'
                                : ' Tarif per hari untuk ruangan ini belum ditetapkan.';
            }

            sinkronkanDataForm();
        }

        function perbaruiTampilanDurasi() {
            const jenis = durasiTerpilih();
            const sesi = radioValue('jenis_sesi');
            const perSesi = jenis === 'per_sesi';

            perbaruiBatasMultiHari();

            if (hourlyFields) {
                hourlyFields.hidden = jenis !== 'per_jam';
            }
            if (multiDayField) {
                multiDayField.hidden = jenis !== 'multi_hari';
            }
            if (sessionPeriods) {
                sessionPeriods.hidden = !perSesi || sesi === 'full_day';
            }
            if (fullDayBlock) {
                fullDayBlock.hidden = !perSesi || sesi !== 'full_day';
            }

            renderRingkasanPembayaran();
        }

        function renderRingkasanAddonDialog() {
            if (!addonDialog) {
                return;
            }

            const daftar = addonDialog.querySelector('[data-addon-selected-list]');
            const total = addonDialog.querySelector('[data-addon-dialog-total]');
            const isi = [...addonDialog.querySelectorAll('[data-addon-item]')]
                .map((item) => {
                    const qty = Number(item.querySelector('[data-addon-quantity]')?.value || 0);
                    return {
                        id: Number(item.dataset.addonId || 0),
                        nama: item.dataset.addonName || 'Add-on',
                        harga: Number(item.dataset.addonPrice || 0),
                        satuan: item.dataset.addonUnit || '',
                        jumlah: qty,
                    };
                })
                .filter((item) => item.jumlah > 0);

            const jumlah = isi.reduce((hasil, item) => hasil + item.harga * item.jumlah, 0);
            const permintaan = addonDialog.querySelector('[data-addon-request]')?.value.trim() || '';
            if (daftar) {
                daftar.replaceChildren();

                if (isi.length === 0 && permintaan === '') {
                    const kosong = document.createElement('li');
                    kosong.className = 'addon-selection-summary__empty';
                    kosong.textContent = 'Belum ada add-on dipilih.';
                    daftar.append(kosong);
                }

                isi.forEach((item) => {
                    const baris = document.createElement('li');
                    const nama = document.createElement('span');
                    const harga = document.createElement('span');
                    nama.textContent = item.nama + ' × ' + item.jumlah;
                    harga.textContent = 'Harga final ditetapkan Admin';
                    baris.append(nama, harga);
                    daftar.append(baris);
                });

                if (permintaan !== '') {
                    const baris = document.createElement('li');
                    const nama = document.createElement('span');
                    const harga = document.createElement('span');
                    nama.textContent = 'Permintaan: ' + permintaan;
                    harga.textContent = 'Konfirmasi';
                    baris.append(nama, harga);
                    daftar.append(baris);
                }
            }

            if (total) {
                total.textContent = rupiah(jumlah);
            }

            return { isi, jumlah, permintaan };
        }

        function simpanPilihanAddon() {
            const hasil = renderRingkasanAddonDialog();
            if (!hasil) {
                return;
            }

            pilihanAddon = hasil.isi;
            permintaanAddon = hasil.permintaan;
            const adaPilihan = pilihanAddon.length > 0 || permintaanAddon !== '';

            if (addonTriggerLabel) {
                addonTriggerLabel.textContent = adaPilihan ? 'Edit Opsi' : 'Tambah Add-on';
            }
            setTriggerIcon(addonTriggerIcon, adaPilihan ? 'pencil' : 'plus');
            if (addonClear) {
                addonClear.hidden = !adaPilihan;
            }
            if (addonSummary) {
                addonSummary.hidden = !adaPilihan;
                addonSummary.textContent = pilihanAddon.map((item) =>
                    item.nama + ' × ' + item.jumlah
                ).concat(permintaanAddon ? ['Permintaan khusus'] : []).join(' · ');
            }

            renderRingkasanPembayaran();
            tutupDialog(addonDialog);
        }

        function renderRingkasanVendorDialog() {
            if (!vendorDialog) {
                return;
            }

            const jenisVendor = radioValue('jenis-vendor', vendorDialog) || 'dalam';
            const paket = jenisVendor === 'dalam'
                ? [...vendorDialog.querySelectorAll('[data-vendor-package]')]
                    .map((item) => {
                        const input = item.querySelector('[data-vendor-quantity]');
                        const jumlah = Math.trunc(Number(input?.value || 0));
                        const minimum = Math.max(1, Math.trunc(Number(item.dataset.vendorMinimum || 1)));
                        const hargaMentah = item.dataset.vendorPrice || '';
                        const harga = hargaMentah === '' ? null : Number(hargaMentah);
                        const subtotal = item.querySelector('[data-vendor-subtotal]');

                        if (subtotal) {
                            subtotal.textContent = jumlah < 1
                                ? ''
                                : jumlah < minimum
                                    ? 'Minimum ' + minimum + ' porsi'
                                    : harga === null || !Number.isFinite(harga)
                                    ? 'Harga ditetapkan Admin'
                                    : rupiah(harga * jumlah);
                        }

                        return {
                            id: Number(item.dataset.packageId || 0),
                            nama: item.dataset.vendorName || 'Paket konsumsi',
                            minimum,
                            harga: harga !== null && Number.isFinite(harga) ? harga : null,
                            jumlah,
                        };
                    })
                    .filter((item) => item.jumlah > 0)
                : [];
            const nama = vendorDialog.querySelector('input[data-vendor-name]')?.value.trim() || '';
            const layanan = vendorDialog.querySelector('[data-vendor-service]')?.value.trim() || '';
            const semuaHargaTersedia = paket.every((item) => item.harga !== null);
            const total = semuaHargaTersedia
                ? paket.reduce((jumlah, item) => jumlah + (item.harga * item.jumlah), 0)
                : null;

            if (vendorDialogTotalWrap) {
                vendorDialogTotalWrap.hidden = jenisVendor !== 'dalam' || paket.length === 0;
            }
            if (vendorDialogTotal) {
                vendorDialogTotal.textContent = total === null ? 'Harga ditetapkan Admin' : rupiah(total);
            }
            if (vendorDialogNote) {
                vendorDialogNote.textContent = jenisVendor === 'luar'
                    ? 'Jasa vendor luar dibayar langsung. Corkage yang belum bertarif akan ditetapkan Admin dan masuk tagihan VELORA.'
                    : paket.length > 0 && semuaHargaTersedia
                        ? 'Jumlah porsi dibatasi oleh jumlah peserta.'
                        : 'Harga paket yang belum tersedia ditetapkan Admin; jumlah porsi dibatasi oleh peserta.';
            }

            return { jenisVendor, paket, nama, layanan, total, hargaTersedia: semuaHargaTersedia };
        }

        function simpanPilihanVendor() {
            const hasil = renderRingkasanVendorDialog();
            if (!hasil) {
                return;
            }

            if (hasil.jenisVendor === 'dalam' && hasil.paket.length === 0) {
                if (vendorValidation) {
                    vendorValidation.hidden = false;
                }
                return;
            }
            if (hasil.jenisVendor === 'luar' && !vendorOutsideAllowed) {
                if (vendorValidation) {
                    vendorValidation.textContent = 'Vendor luar belum diizinkan berdasarkan kebijakan yang berlaku.';
                    vendorValidation.hidden = false;
                }
                return;
            }
            const paketKurangMinimum = hasil.jenisVendor === 'dalam'
                ? hasil.paket.find((item) => item.jumlah < item.minimum)
                : null;
            if (paketKurangMinimum) {
                if (vendorValidation) {
                    vendorValidation.textContent = 'Paket ' + paketKurangMinimum.nama
                        + ' memiliki minimum pemesanan ' + paketKurangMinimum.minimum + ' porsi.';
                    vendorValidation.hidden = false;
                }
                return;
            }
            if (vendorValidation) {
                vendorValidation.hidden = true;
            }

            pilihanVendor = hasil;
            if (vendorTriggerLabel) {
                vendorTriggerLabel.textContent = 'Edit Opsi';
            }
            setTriggerIcon(vendorTriggerIcon, 'pencil');
            if (vendorClear) {
                vendorClear.hidden = false;
            }
            if (vendorSummary) {
                vendorSummary.hidden = false;
                const jenis = hasil.jenisVendor === 'luar'
                    ? 'Vendor Luar' + (hasil.nama ? ' · ' + hasil.nama : '')
                    : 'Vendor Dalam';
                const daftarPaket = hasil.paket.map((item) => item.nama + ' × ' + item.jumlah);
                vendorSummary.textContent = [jenis, ...daftarPaket].join(' · ');
            }
            renderRingkasanPembayaran();
            tutupDialog(vendorDialog);
        }

        function bukaDialog(dialog) {
            if (!dialog || typeof dialog.showModal !== 'function') {
                return;
            }

            elemenSebelumDialog = document.activeElement;
            dialog.showModal();
            dialog.querySelector('[data-close-room-dialog]')?.focus();

            if (dialog === addonDialog) {
                renderRingkasanAddonDialog();
            }
            if (dialog === vendorDialog) {
                perbaruiBidangVendor();
            }
        }

        function tutupDialog(dialog) {
            if (!dialog?.open) {
                return;
            }

            dialog.close();
            pulihkanFokusDialog();
        }

        function pulihkanFokusDialog() {
            const target = elemenSebelumDialog;
            elemenSebelumDialog = null;
            if (target?.isConnected) {
                target.focus();
            }
        }

        function perbaruiBidangVendor() {
            if (!vendorDialog) {
                return;
            }

            const jenis = radioValue('jenis-vendor', vendorDialog) || 'dalam';
            const paket = vendorDialog.querySelector('[data-vendor-packages]');
            const eksternal = vendorDialog.querySelector('[data-vendor-external-fields]');
            if (paket) {
                paket.hidden = jenis !== 'dalam';
            }
            if (eksternal) {
                eksternal.hidden = jenis !== 'luar';
            }
            if (vendorValidation) {
                vendorValidation.hidden = true;
            }
            renderRingkasanVendorDialog();
        }

        function perbaruiBatasJumlahPorsi() {
            const batas = Number(participants?.value || 0);

            vendorDialog?.querySelectorAll('[data-vendor-quantity]').forEach((input) => {
                input.max = String(batas);
                input.value = String(Math.max(0, Math.min(batas, Math.trunc(Number(input.value || 0)))));
            });

            if (pilihanVendor?.jenisVendor === 'dalam') {
                pilihanVendor.paket = pilihanVendor.paket
                    .map((item) => ({ ...item, jumlah: Math.min(item.jumlah, batas) }))
                    .filter((item) => item.jumlah > 0);
                if (vendorSummary) {
                    vendorSummary.textContent = [
                        'Vendor Dalam',
                        ...pilihanVendor.paket.map((item) => item.nama + ' × ' + item.jumlah),
                    ].join(' · ');
                }
            }

            renderRingkasanVendorDialog();
        }

        function pulihkanPilihanOpsi() {
            if (!optionsValue) {
                return;
            }

            let options = {};
            try {
                options = JSON.parse(optionsValue.value || '{}');
            } catch (error) {
                options = {};
            }

            const daftarAddon = Array.isArray(options.addons) ? options.addons : [];
            daftarAddon.forEach((pilihan) => {
                const id = Number(pilihan.id_addon ?? 0);
                const item = [...(addonDialog?.querySelectorAll('[data-addon-item]') || [])]
                    .find((baris) => Number(baris.dataset.addonId || 0) === id);
                const input = item?.querySelector('[data-addon-quantity]');
                if (input) {
                    input.value = String(Math.max(0, Math.min(Number(input.max || 0), Math.trunc(Number(pilihan.jumlah || 0)))));
                }
            });
            const addonRequest = addonDialog?.querySelector('[data-addon-request]');
            if (addonRequest) addonRequest.value = String(options.permintaan_addon || '');
            const addonSelection = renderRingkasanAddonDialog();
            if (addonSelection) {
                pilihanAddon = addonSelection.isi;
                permintaanAddon = addonSelection.permintaan;
            }

            const konsumsi = options.konsumsi && typeof options.konsumsi === 'object' ? options.konsumsi : {};
            const jenis = ['dalam', 'luar'].includes(konsumsi.jenis) ? konsumsi.jenis : 'none';
            if (jenis !== 'none') {
                const radio = vendorDialog?.querySelector('input[name="jenis-vendor"][value="' + jenis + '"]');
                if (radio && !radio.disabled) radio.checked = true;
                if (jenis === 'dalam') {
                    (Array.isArray(konsumsi.paket) ? konsumsi.paket : []).forEach((pilihan) => {
                        const id = Number(pilihan.id_package ?? 0);
                        const item = [...(vendorDialog?.querySelectorAll('[data-vendor-package]') || [])]
                            .find((baris) => Number(baris.dataset.packageId || 0) === id);
                        const input = item?.querySelector('[data-vendor-quantity]');
                        if (input) {
                            input.value = String(Math.max(0, Math.min(Number(participants?.value || input.max || 0), Math.trunc(Number(pilihan.jumlah || 0)))));
                        }
                    });
                } else {
                    const name = vendorDialog?.querySelector('input[data-vendor-name]');
                    const service = vendorDialog?.querySelector('[data-vendor-service]');
                    if (name) name.value = String(konsumsi.vendor_nama || '');
                    if (service) service.value = String(konsumsi.vendor_layanan || '');
                }
                perbaruiBidangVendor();
                const selection = renderRingkasanVendorDialog();
                if (selection && (selection.jenisVendor === 'luar' || selection.paket.length > 0)) {
                    pilihanVendor = selection;
                }
            }

            const hasAddon = pilihanAddon.length > 0 || permintaanAddon !== '';
            if (hasAddon) {
                if (addonTriggerLabel) addonTriggerLabel.textContent = 'Edit Opsi';
                setTriggerIcon(addonTriggerIcon, 'pencil');
                if (addonClear) addonClear.hidden = false;
                if (addonSummary) {
                    addonSummary.hidden = false;
                    addonSummary.textContent = pilihanAddon.map((item) => item.nama + ' × ' + item.jumlah)
                        .concat(permintaanAddon ? ['Permintaan khusus'] : []).join(' · ');
                }
            }
            if (pilihanVendor) {
                if (vendorTriggerLabel) vendorTriggerLabel.textContent = 'Edit Opsi';
                setTriggerIcon(vendorTriggerIcon, 'pencil');
                if (vendorClear) vendorClear.hidden = false;
                if (vendorSummary) {
                    vendorSummary.hidden = false;
                    const vendorLabel = pilihanVendor.jenisVendor === 'luar'
                        ? 'Vendor Luar · ' + pilihanVendor.nama
                        : 'Vendor Dalam';
                    vendorSummary.textContent = [vendorLabel, ...(pilihanVendor.paket || []).map((item) => item.nama + ' × ' + item.jumlah)].join(' · ');
                }
            }
        }

        panel.querySelectorAll('[data-open-room-dialog]').forEach((tombol) => {
            tombol.addEventListener('click', () => {
                const dialog = document.getElementById(tombol.dataset.openRoomDialog || '');
                bukaDialog(dialog);
            });
        });

        [addonDialog, vendorDialog].forEach((dialog) => {
            if (!dialog) {
                return;
            }

            dialog.querySelectorAll('[data-close-room-dialog]').forEach((tombol) => {
                tombol.addEventListener('click', () => tutupDialog(dialog));
            });
            dialog.addEventListener('click', (peristiwa) => {
                if (peristiwa.target === dialog) {
                    tutupDialog(dialog);
                }
            });
            dialog.addEventListener('close', () => {
                pulihkanFokusDialog();
            });
        });

        if (durationOptions) {
            durationOptions.addEventListener('change', (peristiwa) => {
                if (peristiwa.target.matches('input[name="jenis_sesi"]')) {
                    const radioSesi = durationOptions.querySelector('input[name="jenis_durasi"][value="per_sesi"]');
                    if (radioSesi) {
                        radioSesi.checked = true;
                    }
                }

                perbaruiTampilanDurasi();
            });
        }

        panel.querySelectorAll('[data-booking-start-time], [data-booking-end-time], [data-booking-start-date], [data-booking-end-date], [data-booking-participants]')
            .forEach((input) => {
                input.addEventListener('input', () => {
                    if (input === startDate && endDate) {
                        perbaruiBatasMultiHari();
                    }
                    if (input === participants) {
                        perbaruiBatasJumlahPorsi();
                    }
                    renderRingkasanPembayaran();
                });
                input.addEventListener('change', () => {
                    if (input === startDate && endDate) {
                        perbaruiBatasMultiHari();
                    }
                    if (input === participants) {
                        perbaruiBatasJumlahPorsi();
                    }
                    renderRingkasanPembayaran();
                });
            });

        addonDialog?.querySelectorAll('[data-addon-item]').forEach((item) => {
            const quantity = item.querySelector('[data-addon-quantity]');
            if (!quantity) {
                return;
            }

            item.querySelectorAll('[data-quantity-step]').forEach((tombol) => {
                tombol.addEventListener('click', () => {
                    const batas = Number(quantity.max || 0);
                    const langkah = Number(tombol.dataset.quantityStep || 0);
                    quantity.value = String(Math.max(0, Math.min(batas, Math.trunc(Number(quantity.value || 0) + langkah))));
                    quantity.dispatchEvent(new Event('input', { bubbles: true }));
                });
            });

            quantity.addEventListener('input', () => {
                const batas = Number(quantity.max || 0);
                quantity.value = String(Math.max(0, Math.min(batas, Math.trunc(Number(quantity.value || 0)))));
                renderRingkasanAddonDialog();
            });
        });

        addonDialog?.querySelector('[data-addon-request]')?.addEventListener('input', renderRingkasanAddonDialog);
        addonDialog?.querySelector('[data-save-addon]')?.addEventListener('click', simpanPilihanAddon);
        vendorDialog?.querySelectorAll('input[name="jenis-vendor"]').forEach((input) => {
            input.addEventListener('change', perbaruiBidangVendor);
        });
        vendorDialog?.querySelectorAll('[data-vendor-package]').forEach((item) => {
            const quantity = item.querySelector('[data-vendor-quantity]');
            if (!quantity) {
                return;
            }

            item.querySelectorAll('[data-vendor-quantity-step]').forEach((button) => {
                button.addEventListener('click', () => {
                    const batas = Number(quantity.max || 0);
                    const langkah = Number(button.dataset.vendorQuantityStep || 0);
                    const minimum = Math.max(1, Math.trunc(Number(item.dataset.vendorMinimum || 1)));
                    const sekarang = Math.trunc(Number(quantity.value || 0));
                    const berikutnya = langkah > 0
                        ? (sekarang === 0 ? minimum : sekarang + langkah)
                        : (sekarang <= minimum ? 0 : sekarang + langkah);
                    quantity.value = String(Math.max(0, Math.min(batas, berikutnya)));
                    quantity.dispatchEvent(new Event('input', { bubbles: true }));
                });
            });

            quantity.addEventListener('input', () => {
                const batas = Number(quantity.max || 0);
                quantity.value = String(Math.max(0, Math.min(batas, Math.trunc(Number(quantity.value || 0)))));
                renderRingkasanVendorDialog();
            });
        });
        vendorDialog?.querySelector('[data-save-vendor]')?.addEventListener('click', simpanPilihanVendor);

        addonClear?.addEventListener('click', () => {
            pilihanAddon = [];
            permintaanAddon = '';
            addonDialog?.querySelectorAll('[data-addon-quantity]').forEach((input) => {
                input.value = '0';
            });
            const permintaan = addonDialog?.querySelector('[data-addon-request]');
            if (permintaan) {
                permintaan.value = '';
            }
            if (addonTriggerLabel) {
                addonTriggerLabel.textContent = 'Tambah Add-on';
            }
            setTriggerIcon(addonTriggerIcon, 'plus');
            if (addonSummary) {
                addonSummary.hidden = true;
                addonSummary.textContent = '';
            }
            addonClear.hidden = true;
            renderRingkasanPembayaran();
        });

        vendorClear?.addEventListener('click', () => {
            pilihanVendor = null;
            vendorDialog?.querySelectorAll('[data-vendor-quantity]').forEach((input) => {
                input.value = '0';
            });
            const vendorDalam = vendorDialog?.querySelector('input[name="jenis-vendor"][value="dalam"]');
            if (vendorDalam) {
                vendorDalam.checked = true;
            }
            const namaVendor = vendorDialog?.querySelector('input[data-vendor-name]');
            if (namaVendor) {
                namaVendor.value = '';
            }
            const layananVendor = vendorDialog?.querySelector('[data-vendor-service]');
            if (layananVendor) {
                layananVendor.value = '';
            }
            if (vendorTriggerLabel) {
                vendorTriggerLabel.textContent = 'Tambah Vendor';
            }
            setTriggerIcon(vendorTriggerIcon, 'plus');
            if (vendorSummary) {
                vendorSummary.hidden = true;
                vendorSummary.textContent = '';
            }
            vendorClear.hidden = true;
            perbaruiBidangVendor();
            renderRingkasanPembayaran();
        });

        pulihkanPilihanOpsi();
        perbaruiTampilanDurasi();
    });

    /* ---------- Dialog foto profil, sesi, dan pembatalan pemesanan ---------- */
    document.querySelectorAll('[data-profile-photo-dialog]').forEach((dialog) => {
        const openButtons = document.querySelectorAll('[data-open-photo-dialog]');
        const closeButtons = dialog.querySelectorAll('[data-close-photo-dialog]');
        const chooseButton = dialog.querySelector('[data-photo-choose]');
        const chooseInput = dialog.querySelector('[data-photo-input]');
        const uploadInput = dialog.querySelector('[data-photo-file]');
        const uploadForm = dialog.querySelector('[data-profile-photo-form]');
        const saveButton = dialog.querySelector('[data-photo-save]');
        const preview = dialog.querySelector('[data-photo-preview]');
        const currentLabel = dialog.querySelector('[data-photo-current-label]');
        const message = dialog.querySelector('[data-photo-message]');
        const cameraStart = dialog.querySelector('[data-camera-start]');
        const cameraRepeat = dialog.querySelector('[data-camera-repeat]');
        const cameraStage = dialog.querySelector('[data-camera-stage]');
        const cameraVideo = dialog.querySelector('[data-camera-video]');
        const cameraCapture = dialog.querySelector('[data-camera-capture]');
        const previewSemula = preview ? Array.from(preview.childNodes, (node) => node.cloneNode(true)) : [];
        const labelSemula = currentLabel ? currentLabel.textContent : '';
        let cameraStream = null;
        let previewUrl = null;
        let cameraGeneration = 0;

        const tampilkanPesanFoto = (teks) => {
            if (!message) return;
            message.textContent = teks;
            message.hidden = teks === '';
        };

        const hentikanKamera = () => {
            cameraGeneration += 1;
            if (cameraStream) {
                cameraStream.getTracks().forEach((track) => track.stop());
                cameraStream = null;
            }
            if (cameraVideo) cameraVideo.srcObject = null;
        };

        const kosongkanFile = () => {
            if (chooseInput) chooseInput.value = '';
            if (uploadInput) uploadInput.value = '';
            if (saveButton) saveButton.disabled = true;
            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
                previewUrl = null;
            }
        };

        const pulihkanPratinjau = () => {
            if (preview) preview.replaceChildren(...previewSemula.map((node) => node.cloneNode(true)));
            if (currentLabel) currentLabel.textContent = labelSemula;
        };

        const pasangFile = (file) => {
            if (!file || !uploadInput) return false;
            window.VeloraFormValidation?.clear(uploadForm);
            if (!['image/jpeg', 'image/png'].includes(file.type)) {
                kosongkanFile();
                pulihkanPratinjau();
                tampilkanPesanFoto('Pilih foto berformat JPG atau PNG.');
                return false;
            }
            if (file.size <= 0 || file.size > 2 * 1024 * 1024) {
                kosongkanFile();
                pulihkanPratinjau();
                tampilkanPesanFoto('Ukuran foto maksimal 2 MB.');
                return false;
            }

            const transfer = new DataTransfer();
            transfer.items.add(file);
            uploadInput.files = transfer.files;
            if (previewUrl) URL.revokeObjectURL(previewUrl);
            previewUrl = URL.createObjectURL(file);
            if (preview) {
                const image = document.createElement('img');
                image.src = previewUrl;
                image.alt = 'Pratinjau foto profil yang dipilih';
                preview.replaceChildren(image);
            }
            if (currentLabel) currentLabel.textContent = 'Pratinjau foto baru';
            if (saveButton) saveButton.disabled = false;
            tampilkanPesanFoto('Pastikan pratinjau foto sudah sesuai sebelum menyimpan.');
            return true;
        };

        const mulaiKamera = async () => {
            window.VeloraFormValidation?.clear(uploadForm);
            kosongkanFile();
            pulihkanPratinjau();
            if (chooseInput) chooseInput.value = '';
            hentikanKamera();
            tampilkanPesanFoto('');
            if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
                tampilkanPesanFoto('Kamera tidak tersedia. Buka aplikasi melalui HTTPS atau localhost, atau unggah foto dari perangkat.');
                return;
            }

            const nomorPermintaan = cameraGeneration;
            try {
                if (cameraStart) cameraStart.disabled = true;
                tampilkanPesanFoto('Meminta akses kamera...');
                const stream = await navigator.mediaDevices.getUserMedia({
                    audio: false,
                    video: { facingMode: 'user' },
                });
                if (!dialog.open || nomorPermintaan !== cameraGeneration) {
                    stream.getTracks().forEach((track) => track.stop());
                    return;
                }
                cameraStream = stream;
                cameraVideo.srcObject = cameraStream;
                cameraStage.hidden = false;
                cameraStart.hidden = true;
                cameraRepeat.hidden = true;
                await cameraVideo.play();
            } catch (error) {
                if (!dialog.open || nomorPermintaan !== cameraGeneration) return;
                hentikanKamera();
                cameraStage.hidden = true;
                cameraStart.hidden = false;
                const pesan = error && error.name === 'NotAllowedError'
                    ? 'Izin kamera ditolak. Aktifkan izin kamera di browser atau unggah foto dari perangkat.'
                    : 'Kamera tidak dapat dibuka. Periksa perangkat kamera atau unggah foto dari perangkat.';
                tampilkanPesanFoto(pesan);
            } finally {
                if (cameraStart) cameraStart.disabled = false;
            }
        };

        const resetDialog = () => {
            hentikanKamera();
            window.VeloraFormValidation?.clear(uploadForm);
            kosongkanFile();
            if (preview) preview.replaceChildren(...previewSemula.map((node) => node.cloneNode(true)));
            if (currentLabel) currentLabel.textContent = labelSemula;
            if (cameraStage) cameraStage.hidden = true;
            if (cameraStart) cameraStart.hidden = false;
            if (cameraRepeat) cameraRepeat.hidden = true;
            tampilkanPesanFoto('');
            uploadForm?.querySelectorAll('[data-form-alert]').forEach((alert) => {
                alert.hidden = true;
                alert.textContent = '';
            });
        };

        openButtons.forEach((button) => button.addEventListener('click', () => dialog.showModal()));
        closeButtons.forEach((button) => button.addEventListener('click', () => dialog.close()));
        chooseButton?.addEventListener('click', () => {
            hentikanKamera();
            if (cameraStage) cameraStage.hidden = true;
            if (cameraStart) cameraStart.hidden = false;
            if (cameraRepeat) cameraRepeat.hidden = true;
            chooseInput?.click();
        });
        chooseInput?.addEventListener('change', () => {
            hentikanKamera();
            if (cameraStage) cameraStage.hidden = true;
            if (cameraStart) cameraStart.hidden = false;
            if (cameraRepeat) cameraRepeat.hidden = true;
            if (chooseInput.files && chooseInput.files[0]) pasangFile(chooseInput.files[0]);
        });
        cameraStart?.addEventListener('click', mulaiKamera);
        cameraRepeat?.addEventListener('click', mulaiKamera);
        cameraCapture?.addEventListener('click', () => {
            if (!cameraVideo || !cameraVideo.videoWidth || !cameraVideo.videoHeight) {
                tampilkanPesanFoto('Pratinjau kamera belum siap. Coba lagi sebentar.');
                return;
            }
            const canvas = document.createElement('canvas');
            const scale = Math.min(1, 1280 / Math.max(cameraVideo.videoWidth, cameraVideo.videoHeight));
            canvas.width = Math.round(cameraVideo.videoWidth * scale);
            canvas.height = Math.round(cameraVideo.videoHeight * scale);
            canvas.getContext('2d')?.drawImage(cameraVideo, 0, 0, canvas.width, canvas.height);
            canvas.toBlob((blob) => {
                if (!blob) {
                    tampilkanPesanFoto('Foto tidak dapat diproses. Coba ambil ulang.');
                    return;
                }
                const file = new File([blob], 'foto-profil.jpg', { type: 'image/jpeg' });
                hentikanKamera();
                if (cameraStage) cameraStage.hidden = true;
                if (cameraRepeat) cameraRepeat.hidden = false;
                pasangFile(file);
            }, 'image/jpeg', 0.84);
        });
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });
        dialog.addEventListener('close', resetDialog);
        dialog.addEventListener('cancel', hentikanKamera);
        window.addEventListener('pagehide', hentikanKamera, { once: true });
    });

    document.querySelectorAll('[data-logout-dialog]').forEach((dialog) => {
        const openButtons = document.querySelectorAll('[data-open-logout-dialog]');
        const closeButtons = dialog.querySelectorAll('[data-close-logout-dialog]');

        openButtons.forEach((button) => button.addEventListener('click', () => dialog.showModal()));
        closeButtons.forEach((button) => button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });
    });

    document.querySelectorAll('[data-cancel-dialog]').forEach((dialog) => {
        const openButton = document.querySelector('[data-open-cancel-dialog]');
        const closeButtons = dialog.querySelectorAll('[data-close-cancel-dialog]');
        openButton?.addEventListener('click', () => dialog.showModal());
        closeButtons.forEach((button) => button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                dialog.close();
            }
        });
    });

    /* ---------- Kewajiban kategori pada formulir laporan ---------- */
    document.querySelectorAll('[data-report-form]').forEach((form) => {
        const kategori = form.querySelector('[data-report-category]');
        const booking = form.querySelector('[data-report-booking]');
        const bukti = form.querySelector('[data-report-proof]');
        const wajibBooking = form.querySelector('[data-report-booking-required]');
        const petunjukBooking = form.querySelector('[data-report-booking-hint]');
        const wajibBukti = form.querySelector('[data-report-proof-required]');
        const labelKategori = form.querySelector('[data-report-category-label]');
        const admin = form.dataset.reportAdmin === '1';

        const sinkronkan = () => {
            const nilai = kategori?.value || '';
            const perluBooking = admin || ['Kerusakan', 'Kehilangan', 'Keterlambatan'].includes(nilai);
            const perluBukti = nilai === 'Kerusakan';
            if (booking) booking.required = perluBooking;
            if (bukti) bukti.required = perluBukti;
            if (wajibBooking) wajibBooking.hidden = !perluBooking;
            if (petunjukBooking) petunjukBooking.textContent = perluBooking ? ' (wajib)' : ' (opsional untuk kategori ini)';
            if (wajibBukti) wajibBukti.hidden = !perluBukti;
            if (labelKategori) labelKategori.textContent = 'Kategori: ' + nilai;
        };

        kategori?.addEventListener('change', sinkronkan);
        sinkronkan();
    });

    /* ---------- Tombol cetak invoice ---------- */
    document.querySelectorAll('[data-print-invoice]').forEach((button) => {
        button.addEventListener('click', () => window.print());
    });

    /* ---------- Status bayar dan hitung mundur di halaman QRIS ---------- */
    document.querySelectorAll('[data-payment-poll]').forEach((panel) => {
        const idBooking = panel.dataset.bookingId || '';
        const deadline = Number(panel.dataset.deadline || 0) * 1000;
        const countdown = panel.querySelector('[data-payment-countdown]');
        const status = panel.querySelector('[data-payment-status]');
        const notice = panel.querySelector('[data-payment-notice]');
        const statusPill = panel.querySelector('[data-payment-status-pill] .pill');
        const invoiceStatus = document.querySelector('.print-invoice [data-payment-status]');
        const invoiceBookingStatus = document.querySelector('.print-invoice [data-booking-status]');
        const form = panel.querySelector('[data-payment-start-form]');
        let sudahLunas = false;
        let sedangCek = false;

        const renderCountdown = () => {
            if (!countdown || !deadline || sudahLunas) {
                return;
            }
            const sisa = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
            if (sisa === 0) {
                countdown.textContent = 'Memeriksa batas waktu…';
                return;
            }
            const jam = Math.floor(sisa / 3600);
            const menit = Math.floor((sisa % 3600) / 60);
            const detik = sisa % 60;
            countdown.textContent = [jam, menit, detik]
                .map((angka) => String(angka).padStart(2, '0')).join(':');
        };

        const cekStatus = async () => {
            if (sedangCek || sudahLunas || !idBooking) {
                return;
            }
            sedangCek = true;
            try {
                const response = await fetch('/api/pemesanan.php?action=status&id=' + encodeURIComponent(idBooking), {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                });
                const result = await response.json();
                if (!result.ok || !result.data) {
                    return;
                }
                if (result.data.status_pembayaran === 'Lunas') {
                    sudahLunas = true;
                    if (status) status.textContent = 'Lunas';
                    if (invoiceStatus) invoiceStatus.textContent = 'Lunas';
                    if (notice) notice.textContent = 'Pembayaran berhasil disimulasikan. Pemesanan Anda sudah lunas.';
                    if (countdown) countdown.textContent = 'Pembayaran berhasil';
                    form?.setAttribute('hidden', '');
                    panel.querySelector('[data-payment-qr-view]')?.setAttribute('hidden', '');
                    panel.querySelector('.qris-code')?.setAttribute('hidden', '');
                    panel.querySelector('.qris-placeholder')?.setAttribute('hidden', '');
                    panel.querySelector('.payment-simulation-link')?.setAttribute('hidden', '');
                    panel.querySelector('[data-payment-success]')?.removeAttribute('hidden');
                    if (statusPill) {
                        statusPill.className = 'pill pill--approved';
                        statusPill.textContent = 'Lunas';
                    }
                    panel.classList.add('payment-panel--paid');
                } else if (result.data.status_pemesanan === 'Dibatalkan') {
                    sudahLunas = true;
                    if (invoiceBookingStatus) invoiceBookingStatus.textContent = 'Dibatalkan';
                    if (status) status.textContent = result.data.status_pembayaran || 'Belum Dibayar';
                    if (invoiceStatus) invoiceStatus.textContent = result.data.status_pembayaran || 'Belum Dibayar';
                    if (notice) {
                        notice.textContent = result.data.alasan_pembatalan === 'Batas waktu pembayaran terlewati.'
                            ? 'Batas pembayaran terlewati. Pemesanan dibatalkan dan QR tidak berlaku.'
                            : 'Pemesanan telah dibatalkan dan QR tidak berlaku.';
                    }
                    if (countdown) countdown.textContent = 'Waktu pembayaran berakhir';
                    form?.setAttribute('hidden', '');
                    panel.querySelector('[data-payment-qr-view]')?.setAttribute('hidden', '');
                    panel.querySelector('.qris-code')?.setAttribute('hidden', '');
                    panel.querySelector('.qris-placeholder')?.setAttribute('hidden', '');
                    panel.querySelector('.payment-simulation-link')?.setAttribute('hidden', '');
                    if (statusPill) {
                        statusPill.className = 'pill pill--cancelled';
                        statusPill.textContent = result.data.status_pembayaran || 'Belum Dibayar';
                    }
                    panel.classList.add('payment-panel--expired');
                }
            } catch (error) {
                // Kegagalan polling tidak mengubah status; percobaan berikutnya akan memeriksa lagi.
            } finally {
                sedangCek = false;
            }
        };

        renderCountdown();
        cekStatus();
        window.setInterval(renderCountdown, 1000);
        window.setInterval(cekStatus, 5000);
    });

    /* ---------- Form pencarian/filter riwayat ---------- */
    document.querySelectorAll('[data-admin-price-form]').forEach((form) => {
        const panel = form.closest('.admin-approval-panel');
        const total = panel?.querySelector('[data-admin-total-preview]');
        const label = panel?.querySelector('[data-admin-total-label]');
        const note = panel?.querySelector('[data-admin-total-note]');
        const button = form.querySelector('[type="submit"]');
        const fields = [...(panel?.querySelectorAll('[data-admin-price]') || [])];
        const dasar = Number(total?.dataset.base || 0);
        const rupiahAdmin = (nilai) => 'Rp' + Math.round(nilai).toLocaleString('id-ID');

        const renderTotalAdmin = () => {
            let jumlah = dasar;
            let lengkap = true;

            fields.forEach((field) => {
                if (field.value === '' || !field.validity.valid) {
                    lengkap = false;
                    return;
                }

                const harga = Number(field.value);
                const kuantitas = Number(field.dataset.quantity || 0);
                const subtotal = harga * kuantitas;
                if (!Number.isSafeInteger(harga) || !Number.isSafeInteger(kuantitas)
                    || kuantitas < 1 || !Number.isSafeInteger(subtotal)) {
                    lengkap = false;
                    return;
                }
                jumlah += subtotal;
            });

            if (!Number.isSafeInteger(jumlah) || jumlah <= 0 || jumlah > 9999999999) {
                lengkap = false;
            }

            if (total) {
                total.textContent = rupiahAdmin(lengkap ? jumlah : dasar);
            }
            if (label) {
                label.textContent = lengkap ? 'Total final' : 'Subtotal sementara';
            }
            if (note) {
                note.textContent = lengkap
                    ? 'Total final ini akan disimpan bersama harga setiap opsi saat pemesanan disetujui.'
                    : 'Isi harga final seluruh opsi yang memerlukan penetapan. Nilai di atas masih subtotal sementara.';
            }
            if (button) {
                const diblokir = button.dataset.adminBlocked === 'true';
                button.disabled = diblokir || !lengkap;
                button.setAttribute('aria-disabled', String(button.disabled));
            }
        };

        fields.forEach((field) => {
            field.addEventListener('input', renderTotalAdmin);
            field.addEventListener('change', renderTotalAdmin);
        });
        renderTotalAdmin();
    });

    document.querySelectorAll('[data-booking-filter-reset]').forEach((button) => {
        button.addEventListener('click', () => {
            const form = button.closest('form');
            if (!form) return;
            form.querySelectorAll('select, input').forEach((field) => { field.value = ''; });
            form.requestSubmit();
        });
    });

    document.querySelectorAll('[data-booking-countdown]').forEach((element) => {
        const deadline = Number(element.dataset.deadline || 0) * 1000;
        if (!deadline) return;
        const update = () => {
            const remaining = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
            if (remaining === 0) {
                element.textContent = 'Segera berakhir';
                element.classList.add('is-expiring');
                return;
            }
            const hours = Math.floor(remaining / 3600);
            const minutes = Math.floor((remaining % 3600) / 60);
            const seconds = remaining % 60;
            element.textContent = [hours, minutes, seconds]
                .map((number) => String(number).padStart(2, '0')).join(':');
        };
        update();
        window.setInterval(update, 1000);
    });

    /* ---------- Masa aktif QRIS simulasi denda ---------- */
    document.querySelectorAll('[data-fine-countdown]').forEach((element) => {
        const deadline = Number(element.dataset.fineCountdown || 0) * 1000;
        if (!deadline) return;
        const update = () => {
            const remaining = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
            if (remaining === 0) {
                element.textContent = 'Kedaluwarsa';
                element.classList.add('is-expiring');
                return;
            }
            const minutes = Math.floor(remaining / 60);
            const seconds = remaining % 60;
            element.textContent = [minutes, seconds]
                .map((number) => String(number).padStart(2, '0')).join(':');
        };
        update();
        window.setInterval(update, 1000);
    });

    /* ---------- Tandai pembaruan laporan Admin sudah dibaca ---------- */
    document.querySelectorAll('[data-mark-report-read]').forEach((element) => {
        const idLaporan = element.dataset.markReportRead || '';
        if (!idLaporan) return;
        kirim('/api/pelaporan.php?action=tandai-dibaca', { id_laporan: idLaporan }).catch(() => {});
    });

    /* ---------- Tandai notifikasi sudah dibaca saat item dibuka ---------- */
    document.querySelectorAll('[data-notif-link]').forEach((tautan) => {
        tautan.addEventListener('click', async (peristiwa) => {
            if (peristiwa.defaultPrevented
                || peristiwa.button !== 0
                || peristiwa.metaKey
                || peristiwa.ctrlKey
                || peristiwa.shiftKey
                || peristiwa.altKey) {
                return;
            }

            const tipe = tautan.dataset.notifTipe || '';
            const idLog = tautan.dataset.notifId || '';
            const tujuan = tautan.href;
            if (!tipe || !idLog || !tujuan) return;

            peristiwa.preventDefault();
            try {
                await kirim('/api/notifikasi.php?action=tandai-dibaca', { tipe, id_log: idLog });
            } catch (galat) {
                // Tetap buka halaman tujuan meski penandaan gagal.
            }
            window.location.href = tujuan;
        });
    });

    /* ---------- Pratinjau gambar unggahan ---------- */
    const pasangPratinjauGambar = (input, area) => {
        if (!input || !area) {
            return;
        }

        const bersihkanPratinjau = () => {
            area.querySelectorAll('img[data-preview-url]').forEach((image) => {
                URL.revokeObjectURL(image.dataset.previewUrl || '');
            });
            area.replaceChildren();
            area.hidden = true;
        };

        const renderPratinjau = () => {
            bersihkanPratinjau();
            const daftar = Array.from(input.files || []).filter((file) => (
                file.type && file.type.startsWith('image/')
            ));
            daftar.forEach((file) => {
                const url = URL.createObjectURL(file);
                const item = document.createElement('figure');
                item.className = 'upload-preview__item';

                const image = document.createElement('img');
                image.src = url;
                image.alt = 'Pratinjau ' + file.name;
                image.dataset.previewUrl = url;

                const caption = document.createElement('figcaption');
                caption.textContent = file.name;

                item.append(image, caption);
                area.appendChild(item);
            });
            area.hidden = daftar.length === 0;
        };

        input.addEventListener('change', renderPratinjau);
        input.form?.addEventListener('reset', () => window.setTimeout(bersihkanPratinjau, 0));
    };

    pasangPratinjauGambar(
        document.getElementById('room-photo-input'),
        document.querySelector('[data-room-photo-preview]')
    );
    document.querySelectorAll('[data-report-proof]').forEach((input) => {
        const area = input.closest('form')?.querySelector('[data-report-proof-preview]');
        pasangPratinjauGambar(input, area);
    });
})();
