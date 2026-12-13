const form = document.getElementById('citizen-form');

if (form) {
    import('./complaint-map.js').then(({ initComplaintMap }) => initComplaintMap(form)).catch(() => {
        // The regular address fields also work when the map assets are unavailable.
    });
    const photo = form.elements.photo;
    const camera = document.getElementById('report-camera');
    const preview = document.getElementById('photo-preview');
    const image = preview.querySelector('img');
    const error = document.getElementById('submission-error');
    const dialog = document.getElementById('send-confirm');
    const submit = form.querySelector('[type=submit]');
    let previewUrl;
    let sending = false;

    function feedback(message) {
        error.textContent = message;
        error.hidden = false;
        error.focus();
    }

    function updatePreview() {
        // Release the previous blob URL so the browser can free that memory.
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        const file = photo.files[0];
        // Quick client-side check; the server validates size, MIME and dimensions again.
        if (file && (file.size > 6 * 1024 * 1024 || !['image/jpeg', 'image/png'].includes(file.type))) {
            photo.value = '';
            feedback('Pilih foto JPG atau PNG dengan ukuran maksimal 6 MB.');
        }
        preview.hidden = !photo.files.length;
        image.removeAttribute('src');
        if (photo.files.length) {
            previewUrl = URL.createObjectURL(photo.files[0]);
            image.src = previewUrl;
        }
    }

    photo.hidden = true;
    document.getElementById('photo-controls').hidden = false;
    form.querySelector('[data-gallery]').onclick = () => photo.click();
    form.querySelector('[data-camera]').onclick = () => camera.click();
    // Camera and gallery inputs feed the single hidden file input that is actually submitted.
    camera.onchange = () => {
        if (camera.files.length) photo.files = camera.files;
        camera.value = '';
        updatePreview();
    };
    photo.onchange = updatePreview;
    form.querySelector('[data-remove]').onclick = () => {
        photo.value = '';
        updatePreview();
    };

    // Show a confirmation dialog instead of submitting right away.
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (!sending) dialog.showModal();
    });
    dialog.querySelector('[data-edit]').onclick = () => dialog.close();
    dialog.querySelector('[data-send]').onclick = async () => {
        // sending guards against a double click creating two requests.
        if (sending) return;
        sending = true;
        dialog.close();
        submit.disabled = true;
        submit.textContent = 'Mengirim aduan…';
        error.hidden = true;
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' },
            });
            if (response.ok) {
                const result = await response.json();
                location.assign(result.receipt);
                return;
            }
            // Show the server's validation messages, or a helpful hint for throttle/session/other errors.
            if (response.status === 422) {
                const result = await response.json();
                feedback(Object.values(result.errors).flat().join(' '));
            } else if (response.status === 429) {
                feedback('Terlalu banyak percobaan. Tunggu sebentar lalu kirim kembali.');
            } else if (response.status === 419) {
                feedback('Sesi berakhir. Salin cerita Anda, lalu muat ulang halaman untuk mengirim.');
            } else {
                feedback('Pengiriman belum terkonfirmasi. Coba kirim kembali.');
            }
        } catch {
            feedback('Koneksi terputus. Isian masih tersedia. Coba kirim kembali setelah tersambung.');
        }
        // Re-enable the button so the citizen can retry (the server is idempotent per submission id).
        sending = false;
        submit.disabled = false;
        submit.textContent = 'Kirim aduan';
    };
}

// Copy-to-clipboard button on the receipt page; hidden when the browser has no clipboard API.
const copy = document.getElementById('copy-receipt');
if (copy && navigator.clipboard) {
    copy.hidden = false;
    copy.onclick = async () => {
        try {
            await navigator.clipboard.writeText(document.getElementById('receipt-code').textContent.trim());
            copy.textContent = 'Kode tersalin';
        } catch {
            copy.textContent = 'Tekan lama kode untuk menyalin';
        }
    };
}
