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

    /* ---------- Pratinjau opsi pemesanan di halaman detail ruangan ---------- */
    document.querySelectorAll('[data-room-booking]').forEach((panel) => {
        const hourlyRate = Number(panel.dataset.hourlyRate || 0);
        const serviceFee = Number(panel.dataset.serviceFee || 0);
        const durationOptions = panel.querySelector('[data-booking-durations]');
        const startDate = panel.querySelector('[data-booking-start-date]');
        const endDate = panel.querySelector('[data-booking-end-date]');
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
        const serviceTotal = panel.querySelector('[data-booking-service-total]');
        const grandTotal = panel.querySelector('[data-booking-grand-total]');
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
        const durasiTerpilih = () => radioValue('jenis-durasi');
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
                const sesi = radioValue('jenis-sesi');
                const jamSesi = sesi === 'full_day' ? 8 : 4;
                return {
                    jumlah: hourlyRate * jamSesi,
                    label: sesi === 'full_day' ? 'Harga Full-Day' : 'Harga Half-Day',
                    unit: '/ sesi',
                    hargaUtama: hourlyRate * jamSesi,
                    unitUtama: '/ sesi',
                    valid: true,
                };
            }

            if (jenis === 'multi_hari') {
                const jumlahHari = hitungJumlahHari();
                return {
                    jumlah: hourlyRate * jumlahHari,
                    label: rupiah(hourlyRate) + ' × ' + jumlahHari + ' hari',
                    unit: '/ hari',
                    hargaUtama: hourlyRate,
                    unitUtama: '/ hari',
                    valid: jumlahHari > 0,
                };
            }

            const [mulaiJam, mulaiMenit] = (startTime?.value || '').split(':').map(Number);
            const [selesaiJam, selesaiMenit] = (endTime?.value || '').split(':').map(Number);
            const menit = (selesaiJam * 60 + selesaiMenit) - (mulaiJam * 60 + mulaiMenit);
            const jam = menit > 0 ? menit / 60 : 0;
            const jamLabel = Number.isInteger(jam) ? String(jam) : jam.toFixed(1).replace('.', ',');

            return {
                jumlah: hourlyRate * jam,
                label: rupiah(hourlyRate) + ' × ' + jamLabel + ' jam',
                unit: '/ jam',
                hargaUtama: hourlyRate,
                unitUtama: '/ jam',
                valid: jam > 0,
            };
        }

        function jumlahAddon() {
            return pilihanAddon.reduce((jumlah, item) => jumlah + (item.harga * item.jumlah), 0);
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
            const addon = jumlahAddon();
            const jenis = durasiTerpilih();
            const vendor = ringkasanHargaVendor();
            const vendorLuar = pilihanVendor?.jenisVendor === 'luar';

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
            if (serviceTotal) {
                serviceTotal.textContent = rupiah(serviceFee);
            }
            if (addonRow) {
                addonRow.hidden = pilihanAddon.length === 0;
            }
            if (addonTotalDisplay) {
                addonTotalDisplay.textContent = rupiah(addon);
            }
            if (vendorRow) {
                vendorRow.hidden = !pilihanVendor;
            }
            if (vendorLabel) {
                vendorLabel.textContent = vendorLuar ? 'Biaya vendor + corkage fee' : 'Biaya konsumsi';
            }
            if (vendorTotalDisplay) {
                vendorTotalDisplay.textContent = vendorLuar
                    ? 'Menunggu konfirmasi'
                    : vendor.valid
                        ? rupiah(vendor.jumlah)
                        : 'Harga belum diatur';
            }
            if (grandTotal) {
                grandTotal.textContent = !harga.valid
                    ? '—'
                    : vendorLuar
                        ? 'Menunggu konfirmasi'
                        : !vendor.valid
                            ? 'Harga belum diatur'
                            : rupiah(harga.jumlah + addon + vendor.jumlah + serviceFee);
            }

            if (availability) {
                availability.lastChild.textContent = harga.valid
                    ? ' Ketersediaan akan dikonfirmasi saat pemesanan.'
                    : jenis === 'per_jam'
                        ? ' Jam selesai harus setelah jam mulai.'
                        : ' Tanggal akhir harus sama atau setelah tanggal mulai.';
            }
        }

        function perbaruiTampilanDurasi() {
            const jenis = durasiTerpilih();
            const sesi = radioValue('jenis-sesi');
            const perSesi = jenis === 'per_sesi';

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
                    harga.textContent = rupiah(item.harga * item.jumlah);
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
                        const hargaMentah = item.dataset.vendorPrice || '';
                        const harga = hargaMentah === '' ? null : Number(hargaMentah);
                        const subtotal = item.querySelector('[data-vendor-subtotal]');

                        if (subtotal) {
                            subtotal.textContent = jumlah < 1
                                ? ''
                                : harga === null || !Number.isFinite(harga)
                                    ? 'Harga belum diatur'
                                    : rupiah(harga * jumlah);
                        }

                        return {
                            nama: item.dataset.vendorName || 'Paket konsumsi',
                            harga: harga !== null && Number.isFinite(harga) ? harga : null,
                            jumlah,
                        };
                    })
                    .filter((item) => item.jumlah > 0)
                : [];
            const nama = vendorDialog.querySelector('[data-vendor-name]')?.value.trim() || '';
            const layanan = vendorDialog.querySelector('[data-vendor-service]')?.value.trim() || '';
            const semuaHargaTersedia = paket.every((item) => item.harga !== null);
            const total = semuaHargaTersedia
                ? paket.reduce((jumlah, item) => jumlah + (item.harga * item.jumlah), 0)
                : null;

            if (vendorDialogTotalWrap) {
                vendorDialogTotalWrap.hidden = jenisVendor !== 'dalam' || paket.length === 0;
            }
            if (vendorDialogTotal) {
                vendorDialogTotal.textContent = total === null ? 'Harga belum diatur' : rupiah(total);
            }
            if (vendorDialogNote) {
                vendorDialogNote.textContent = jenisVendor === 'luar'
                    ? 'Biaya vendor luar dan corkage fee menunggu konfirmasi pengelola.'
                    : paket.length > 0 && semuaHargaTersedia
                        ? 'Jumlah porsi dibatasi oleh jumlah peserta.'
                        : 'Harga paket belum diatur; jumlah porsi dibatasi oleh jumlah peserta.';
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
                if (peristiwa.target.matches('input[name="jenis-sesi"]')) {
                    const radioSesi = durationOptions.querySelector('input[name="jenis-durasi"][value="per_sesi"]');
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
                        endDate.min = startDate.value;
                        if (endDate.value < startDate.value) {
                            endDate.value = startDate.value;
                        }
                    }
                    if (input === participants) {
                        perbaruiBatasJumlahPorsi();
                    }
                    renderRingkasanPembayaran();
                });
                input.addEventListener('change', () => {
                    if (input === startDate && endDate) {
                        endDate.min = startDate.value;
                        if (endDate.value < startDate.value) {
                            endDate.value = startDate.value;
                        }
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
                    quantity.value = String(Math.max(0, Math.min(batas, Math.trunc(Number(quantity.value || 0) + langkah))));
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
            const namaVendor = vendorDialog?.querySelector('[data-vendor-name]');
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

        perbaruiTampilanDurasi();
    });
})();
