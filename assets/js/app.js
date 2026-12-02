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
            return { ok: false, message: 'Respons server tidak dapat dibaca.' };
        }
    }

    function tampilkanAlert(form, pesan, variasi) {
        const kotak = form.querySelector('[data-form-alert]');
        if (!kotak) {
            return null;
        }

        kotak.hidden = pesan === '';
        kotak.textContent = pesan;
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
                if (nilai.length < 6) return 'Kata sandi minimal 6 karakter.';
                return null;

            case 'ulangi': {
                const sandi = form.elements.namedItem('password');
                if (nilai === '') return 'Ulangi kata sandi wajib diisi.';
                if (sandi && nilai !== sandi.value) return 'Kata sandi belum sama.';
                return null;
            }
        }

        return null;
    }

    function tampilkanPesan(isian, pesan) {
        const kotak = isian.closest('.field')?.querySelector('[data-pesan]') ?? null;

        if (pesan !== null) {
            isian.setAttribute('aria-invalid', 'true');
            if (kotak) {
                kotak.textContent = pesan;
                kotak.hidden = false;
            }
            return false;
        }

        isian.removeAttribute('aria-invalid');
        if (kotak) {
            kotak.textContent = '';
            kotak.hidden = true;
        }
        return true;
    }

    function periksaIsian(isian, paksa) {
        const nama = isian.dataset.validasi;
        if (!nama) {
            return true;
        }

        const kosong = isian.value.trim() === '';

        // Jangan menegur kolom yang belum disentuh dan masih kosong.
        if (!paksa && kosong && isian.dataset.sentuh !== '1') {
            return true;
        }

        return tampilkanPesan(isian, pesanValidasi(nama, isian.value, isian.form));
    }

    function validasiSemua(form) {
        let benar = true;

        form.querySelectorAll('input[data-validasi]').forEach((isian) => {
            if (!periksaIsian(isian, true)) {
                benar = false;
            }
        });

        return benar;
    }

    document.querySelectorAll('form[data-ajax] input[data-validasi]').forEach((isian) => {
        const form = isian.form;

        isian.addEventListener('input', () => {
            periksaIsian(isian, false);

            if (isian.name === 'password') {
                const ulangi = form.elements.namedItem('ulangi_password');
                if (ulangi && ulangi.value !== '') {
                    periksaIsian(ulangi, false);
                }
            }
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

            if (form.dataset.sibuk === '1') {
                return;
            }

            form.querySelectorAll('[aria-invalid="true"]').forEach((el) => {
                el.removeAttribute('aria-invalid');
            });
            form.querySelectorAll('[data-pesan]').forEach((kotak) => {
                kotak.hidden = true;
                kotak.textContent = '';
            });
            tampilkanAlert(form, '', 'info');

            if (!validasiSemua(form)) {
                tampilkanAlert(form, 'Periksa kembali isian Anda.', 'error');
                return;
            }

            form.dataset.sibuk = '1';
            if (tombolKirim) {
                tombolKirim.disabled = true;
            }

            const data = Object.fromEntries(new FormData(form).entries());

            try {
                const hasil = await kirim(form.dataset.ajax || form.action, data);

                if (!hasil.ok) {
                    tampilkanAlert(form, hasil.message || 'Terjadi kesalahan.', 'error');

                    if (hasil.errors) {
                        Object.keys(hasil.errors).forEach((nama) => {
                            const isian = form.elements.namedItem(nama);
                            if (!isian || !isian.setAttribute) {
                                return;
                            }

                            if (isian.dataset.validasi) {
                                tampilkanPesan(isian, String(hasil.errors[nama]));
                            } else {
                                isian.setAttribute('aria-invalid', 'true');
                            }
                        });
                    }
                    return;
                }

                if (hasil.data && hasil.data.redirect) {
                    window.location.href = hasil.data.redirect;
                    return;
                }

                const kotak = tampilkanAlert(form, hasil.message || 'Berhasil.', 'success');

                if (kotak && hasil.data && hasil.data.reset_url) {
                    const tautan = document.createElement('a');
                    tautan.href = hasil.data.reset_url;
                    tautan.textContent = 'Buka tautan reset';
                    kotak.append(' ');
                    kotak.appendChild(tautan);
                }

                if (form.dataset.reset !== undefined) {
                    form.reset();
                }
            } catch (galat) {
                tampilkanAlert(form, 'Tidak dapat menghubungi server. Coba lagi.', 'error');
            } finally {
                form.dataset.sibuk = '';
                if (tombolKirim) {
                    tombolKirim.disabled = false;
                }
            }
        });
    });

    /* ---------- Kekuatan kata sandi ---------- */
    const labelTingkat = ['Sangat lemah', 'Lemah', 'Cukup', 'Baik', 'Kuat'];

    function hitungKekuatan(nilai) {
        if (nilai === '') {
            return -1;
        }

        let skor = 0;
        if (nilai.length >= 6) {
            skor += 1;
        }
        if (nilai.length >= 12) {
            skor += 1;
        }
        if (/[a-z]/.test(nilai) && /[A-Z]/.test(nilai)) {
            skor += 1;
        }
        if (/\d/.test(nilai)) {
            skor += 1;
        }
        if (/[^A-Za-z0-9]/.test(nilai)) {
            skor += 1;
        }

        return Math.min(skor, 4);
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

    /* ---------- Pratinjau harga berdasarkan durasi ---------- */
    document.querySelectorAll('[data-duration-options]').forEach((opsi) => {
        const harga = document.querySelector('[data-price-display]');
        const satuan = document.querySelector('[data-price-unit]');

        if (!harga || !satuan) {
            return;
        }

        opsi.addEventListener('change', (peristiwa) => {
            const pilihan = peristiwa.target.closest('[data-duration]');
            if (!pilihan) {
                return;
            }

            const kunciHarga = {
                per_jam: 'priceHour',
                half_day: 'priceHalf',
                full_day: 'priceFull',
            }[pilihan.dataset.duration];

            if (!kunciHarga || !harga.dataset[kunciHarga]) {
                return;
            }

            harga.textContent = harga.dataset[kunciHarga];
            satuan.textContent = pilihan.dataset.duration === 'per_jam' ? '/jam' : '/sesi';
        });
    });
})();
