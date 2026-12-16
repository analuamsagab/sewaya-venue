(() => {
    'use strict';

    const meta = document.querySelector('meta[name="csrf-token"]');
    const csrf = meta ? meta.getAttribute('content') : '';
    const scanForm = document.querySelector('[data-ticket-scan-form]');
    const finishForm = document.querySelector('[data-ticket-finish-form]');
    const cameraPanel = document.querySelector('[data-ticket-camera]');
    const video = document.querySelector('[data-ticket-video]');
    const cameraNote = document.querySelector('[data-ticket-camera-note]');
    const scanAlert = document.querySelector('[data-ticket-scan-alert]');
    const finishAlert = document.querySelector('[data-ticket-finish-alert]');
    const startCamera = document.querySelector('[data-ticket-camera-start]');
    const stopCamera = document.querySelector('[data-ticket-camera-stop]');
    const resultPanel = document.querySelector('[data-ticket-result]');
    const qrCanvas = document.createElement('canvas');
    const qrContext = qrCanvas.getContext('2d', { willReadFrequently: true });
    let stream = null;
    let active = false;
    let sending = false;
    let cameraStarting = false;
    let lastScanAt = 0;

    function alertBox(element, message, kind) {
        if (!element) return;
        element.hidden = message === '';
        element.textContent = message;
        element.classList.remove('alert--error', 'alert--success', 'alert--info');
        if (message !== '') element.classList.add('alert--' + kind);
    }

    function stop() {
        active = false;
        if (stream) {
            stream.getTracks().forEach((track) => track.stop());
            stream = null;
        }
        if (video) video.srcObject = null;
        if (cameraPanel) cameraPanel.hidden = true;
        if (startCamera) startCamera.hidden = false;
        if (stopCamera) stopCamera.hidden = true;
        if (cameraNote) cameraNote.textContent = 'Tempatkan QR di dalam bidang kamera.';
    }

    function cameraErrorMessage(error) {
        if (error && ['NotAllowedError', 'SecurityError'].includes(error.name)) {
            return 'Izin kamera ditolak atau diblokir. Pilih “Izinkan” pada permintaan browser. Jika pernah diblokir, buka izin situs dari ikon di samping alamat, izinkan Kamera, lalu muat ulang halaman.';
        }
        if (error && ['NotFoundError', 'DevicesNotFoundError'].includes(error.name)) {
            return 'Kamera tidak ditemukan pada perangkat ini. Sambungkan kamera atau masukkan token tiket secara manual.';
        }
        if (error && ['NotReadableError', 'TrackStartError'].includes(error.name)) {
            return 'Kamera sedang digunakan aplikasi lain atau tidak dapat dimulai. Tutup aplikasi kamera lain, lalu coba kembali.';
        }

        return 'Kamera tidak dapat dibuka. Pastikan situs memakai HTTPS atau localhost, izinkan akses kamera di browser, lalu coba kembali.';
    }

    function localDateTime() {
        const date = new Date();
        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Jakarta',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        }).formatToParts(date);
        const values = Object.fromEntries(parts.map((part) => [part.type, part.value]));
        return values.year + '-' + values.month + '-' + values.day + 'T' + values.hour + ':' + values.minute;
    }

    function setText(selector, value) {
        const element = document.querySelector(selector);
        if (element) element.textContent = value;
    }

    function formatDateTime(value) {
        const date = new Date(value.replace(' ', 'T') + '+07:00');
        if (Number.isNaN(date.getTime())) return value;
        return new Intl.DateTimeFormat('id-ID', {
            dateStyle: 'long',
            timeStyle: 'short',
            timeZone: 'Asia/Jakarta',
        }).format(date) + ' WIB';
    }

    async function postJson(url, payload) {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': csrf,
            },
            body: JSON.stringify(payload),
        });
        try {
            return await response.json();
        } catch (error) {
            return { ok: false, message: 'Respons server tidak dapat dibaca (HTTP ' + response.status + ').' };
        }
    }

    async function submitScan(value) {
        if (sending || !scanForm) return;
        sending = true;
        stop();
        window.VeloraFormValidation?.clear(scanForm);
        alertBox(scanAlert, 'Memeriksa tiket…', 'info');
        const submit = scanForm.querySelector('[type="submit"]');
        if (submit) submit.disabled = true;

        try {
            const result = await postJson(scanForm.action, { token: value });
            if (!result.ok || !result.data || !result.data.booking) {
                const unplaced = window.VeloraFormValidation?.apply(scanForm, result.errors) || [];
                alertBox(scanAlert, [result.message || 'Tiket belum dapat divalidasi.', ...unplaced].join(' '), 'error');
                window.VeloraFormValidation?.focusFirst(scanForm);
                return;
            }

            const booking = result.data.booking;
            setText('[data-ticket-code]', '#' + booking.kode);
            setText('[data-ticket-user]', booking.nama_pemesan);
            setText('[data-ticket-room]', booking.nama_ruangan);
            setText('[data-ticket-schedule]', formatDateTime(booking.mulai) + ' – ' + formatDateTime(booking.selesai));
            setText('[data-ticket-checkin]', formatDateTime(booking.checked_in_at));
            finishForm.elements.namedItem('id_booking').value = String(booking.id_booking);
            finishForm.elements.namedItem('jam_keluar_aktual').value = localDateTime();
            finishForm.hidden = false;
            const detailLink = document.querySelector('[data-ticket-detail-link]');
            if (detailLink) {
                detailLink.href = '/?page=admin-pemesanan-detail&id=' + encodeURIComponent(String(booking.id_booking));
                detailLink.hidden = false;
            }
            resultPanel.hidden = false;
            scanForm.elements.namedItem('token').value = '';
            window.VeloraFormValidation?.clear(scanForm);
            alertBox(scanAlert, result.message, 'success');
            stop();
            resultPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        } catch (error) {
            alertBox(scanAlert, 'Tidak dapat menghubungi server. Coba lagi.', 'error');
        } finally {
            sending = false;
            if (submit) submit.disabled = false;
        }
    }

    if (scanForm) {
        scanForm.addEventListener('submit', (event) => {
            event.preventDefault();
            const field = scanForm.elements.namedItem('token');
            const value = field && typeof field.value === 'string' ? field.value.trim() : '';
            window.VeloraFormValidation?.clear(scanForm);
            if (value === '') {
                window.VeloraFormValidation?.show(scanForm, 'token', 'Masukkan atau scan kode QR tiket terlebih dahulu.');
                alertBox(scanAlert, 'Masukkan atau scan kode QR tiket terlebih dahulu.', 'error');
                window.VeloraFormValidation?.focusFirst(scanForm);
                return;
            }
            if (!window.VeloraFormValidation?.validate(scanForm)) {
                alertBox(scanAlert, 'Periksa kembali kode tiket yang dimasukkan.', 'error');
                window.VeloraFormValidation?.focusFirst(scanForm);
                return;
            }
            submitScan(value);
        });
    }

    if (finishForm) {
        finishForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (sending) return;
            window.VeloraFormValidation?.clear(finishForm);
            if (!window.VeloraFormValidation?.validate(finishForm)) {
                alertBox(finishAlert, 'Periksa kembali waktu keluar aktual.', 'error');
                window.VeloraFormValidation?.focusFirst(finishForm);
                return;
            }
            sending = true;
            alertBox(finishAlert, 'Menyimpan jam keluar…', 'info');
            const button = finishForm.querySelector('[type="submit"]');
            if (button) button.disabled = true;
            try {
                const result = await postJson(finishForm.action, {
                    id_booking: finishForm.elements.namedItem('id_booking').value,
                    jam_keluar_aktual: finishForm.elements.namedItem('jam_keluar_aktual').value,
                });
                if (!result.ok) {
                    const unplaced = window.VeloraFormValidation?.apply(finishForm, result.errors) || [];
                    alertBox(finishAlert, [result.message || 'Pemesanan belum dapat diselesaikan.', ...unplaced].join(' '), 'error');
                    window.VeloraFormValidation?.focusFirst(finishForm);
                    return;
                }
                finishForm.hidden = true;
                window.VeloraFormValidation?.clear(finishForm);
                alertBox(finishAlert, result.message, result.data && result.data.terlambat ? 'info' : 'success');
                if (result.data && result.data.redirect) {
                    window.location.href = result.data.redirect;
                }
            } catch (error) {
                alertBox(finishAlert, 'Tidak dapat menghubungi server. Coba lagi.', 'error');
            } finally {
                sending = false;
                if (button) button.disabled = false;
            }
        });
    }

    async function scanFrames(timestamp = 0) {
        if (!active || !video || !qrContext) return;

        try {
            if (timestamp - lastScanAt >= 140 && video.videoWidth > 0 && video.videoHeight > 0) {
                lastScanAt = timestamp;
                const scale = Math.min(1, 960 / video.videoWidth);
                const width = Math.max(1, Math.round(video.videoWidth * scale));
                const height = Math.max(1, Math.round(video.videoHeight * scale));
                qrCanvas.width = width;
                qrCanvas.height = height;
                qrContext.drawImage(video, 0, 0, width, height);

                const frame = qrContext.getImageData(0, 0, width, height);
                const code = window.jsQR(frame.data, frame.width, frame.height, {
                    inversionAttempts: 'attemptBoth',
                });

                if (code && typeof code.data === 'string' && code.data !== '') {
                    await submitScan(code.data);
                    return;
                }
            }
        } catch (error) {
            alertBox(scanAlert, 'Pemindai QR mengalami kendala. Periksa izin kamera atau masukkan kode tiket secara manual.', 'error');
            stop();
            return;
        }
        if (active) window.requestAnimationFrame((nextTimestamp) => scanFrames(nextTimestamp));
    }

    if (startCamera) {
        startCamera.addEventListener('click', async () => {
            if (cameraStarting || stream) return;
            if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
                alertBox(scanAlert, 'Kamera tidak tersedia pada koneksi ini. Gunakan HTTPS atau localhost, atau masukkan kode secara manual.', 'info');
                return;
            }
            if (typeof window.jsQR !== 'function' || !qrContext) {
                alertBox(scanAlert, 'Pemindai QR lokal belum termuat. Muat ulang halaman; jika masih gagal, masukkan kode tiket secara manual.', 'error');
                return;
            }

            cameraStarting = true;
            startCamera.disabled = true;
            try {
                // getUserMedia dipanggil langsung dari klik Admin agar browser
                // dapat menampilkan permintaan izin kamera.
                stream = await navigator.mediaDevices.getUserMedia({
                    audio: false,
                    video: { facingMode: { ideal: 'environment' } },
                });
                video.srcObject = stream;
                cameraPanel.hidden = false;
                startCamera.hidden = true;
                stopCamera.hidden = false;
                await video.play();
                lastScanAt = 0;
                active = true;
                if (cameraNote) cameraNote.textContent = 'Pemindai aktif. Posisikan QR di tengah kamera, pastikan fokus dan pencahayaan cukup.';
                alertBox(scanAlert, 'Kamera dan pemindai QR aktif. Arahkan QR tiket ke kamera.', 'info');
                window.requestAnimationFrame((timestamp) => scanFrames(timestamp));
            } catch (error) {
                stop();
                alertBox(scanAlert, cameraErrorMessage(error), 'error');
            } finally {
                cameraStarting = false;
                startCamera.disabled = false;
            }
        });
    }

    if (stopCamera) stopCamera.addEventListener('click', stop);
    window.addEventListener('pagehide', stop);
})();
