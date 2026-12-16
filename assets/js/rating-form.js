(() => {
    'use strict';

    const form = document.querySelector('[data-rating-form]');
    if (!form) return;

    const meta = document.querySelector('meta[name="csrf-token"]');
    const csrf = meta ? meta.getAttribute('content') : '';
    const alert = form.querySelector('[data-rating-alert]');
    const comment = form.elements.namedItem('ulasan');
    const count = form.querySelector('[data-rating-count]');
    const label = form.querySelector('[data-rating-label]');
    const stars = Array.from(form.querySelectorAll('input[name="nilai"]'));
    const labels = ['', 'Kurang memuaskan', 'Perlu ditingkatkan', 'Cukup memuaskan', 'Memuaskan', 'Sangat memuaskan'];

    function showAlert(message, type) {
        alert.hidden = message === '';
        alert.textContent = message;
        alert.classList.remove('alert--error', 'alert--success', 'alert--info');
        if (message !== '') alert.classList.add('alert--' + type);
    }

    function updateScore() {
        const chosen = form.querySelector('input[name="nilai"]:checked');
        label.textContent = chosen ? chosen.value + '/5 · ' + labels[Number(chosen.value)] : 'Pilih bintang untuk menilai';
    }

    stars.forEach((star) => star.addEventListener('change', updateScore));
    comment.addEventListener('input', () => {
        count.textContent = String(comment.value.length);
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        window.VeloraFormValidation?.clear(form);
        showAlert('', 'info');

        const selected = form.querySelector('input[name="nilai"]:checked');
        if (!selected) {
            window.VeloraFormValidation?.show(form, 'nilai', 'Pilih rating bintang 1 sampai 5.');
            window.VeloraFormValidation?.focusFirst(form);
            showAlert('Pilih rating bintang terlebih dahulu.', 'error');
            return;
        }
        if (comment.value.length > 500) {
            window.VeloraFormValidation?.show(form, 'ulasan', 'Ulasan maksimal 500 karakter.');
            showAlert('Ulasan melebihi 500 karakter.', 'error');
            window.VeloraFormValidation?.focusFirst(form);
            return;
        }

        const button = form.querySelector('[type="submit"]');
        button.disabled = true;
        showAlert('Mengirim rating dan ulasan…', 'info');
        const payload = {
            id_booking: form.elements.namedItem('id_booking').value,
            nilai: selected.value,
            aspek: Array.from(form.querySelectorAll('input[name="aspek[]"]:checked')).map((input) => input.value),
            ulasan: comment.value,
        };

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrf,
                },
                body: JSON.stringify(payload),
            });
            let result;
            try {
                result = await response.json();
            } catch (error) {
                result = { ok: false, message: 'Respons server tidak dapat dibaca (HTTP ' + response.status + ').' };
            }
            if (!result.ok) {
                const unplaced = window.VeloraFormValidation?.apply(form, result.errors) || [];
                showAlert([result.message || 'Rating belum dapat dikirim.', ...unplaced].join(' '), 'error');
                window.VeloraFormValidation?.focusFirst(form);
                return;
            }
            if (result.data && result.data.redirect) {
                window.location.href = result.data.redirect;
                return;
            }
            showAlert(result.message || 'Rating berhasil dikirim.', 'success');
        } catch (error) {
            showAlert('Tidak dapat menghubungi server. Coba lagi.', 'error');
        } finally {
            button.disabled = false;
        }
    });
})();
