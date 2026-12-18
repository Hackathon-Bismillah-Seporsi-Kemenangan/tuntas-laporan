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
    const submitHtml = submit.innerHTML;
    let previewUrl;
    let sending = false;

    function feedback(message) {
        error.textContent = message;
        error.hidden = false;
        error.focus();
        error.scrollIntoView({ block: 'center' });
    }

    // Copy a camera file into a list of its own, so clearing the capture input cannot empty the form's input.
    function ownCopy(file) {
        const transfer = new DataTransfer();
        transfer.items.add(file);
        return transfer.files;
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
            // Let the map read the photo's GPS metadata (if any) and place the marker.
            form.dispatchEvent(new CustomEvent('photo-selected', { detail: { file: photo.files[0] } }));
        }
    }

    photo.hidden = true;
    document.getElementById('photo-controls').hidden = false;
    form.querySelector('[data-gallery]').onclick = () => photo.click();

    // "Ambil foto" opens the live camera; the capture input is only the mobile fallback.
    const cameraDialog = document.getElementById('camera-capture');
    const cameraVideo = cameraDialog?.querySelector('video');
    let cameraStream;

    function stopCamera() {
        cameraStream?.getTracks().forEach(track => track.stop());
        cameraStream = undefined;
        if (cameraVideo) cameraVideo.srcObject = null;
    }

    async function openCamera() {
        if (!cameraDialog || !navigator.mediaDevices?.getUserMedia) {
            camera.click();
            return;
        }
        try {
            cameraStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
            cameraVideo.srcObject = cameraStream;
            cameraDialog.showModal();
        } catch {
            // No camera or permission denied: fall back to the native picker.
            camera.click();
        }
    }

    form.querySelector('[data-camera]').onclick = openCamera;
    if (cameraDialog) {
        cameraDialog.addEventListener('close', stopCamera);
        cameraDialog.querySelector('[data-camera-cancel]').onclick = () => cameraDialog.close();
        cameraDialog.querySelector('[data-camera-shoot]').onclick = () => {
            if (!cameraVideo.videoWidth) return;
            const canvas = document.createElement('canvas');
            canvas.width = cameraVideo.videoWidth;
            canvas.height = cameraVideo.videoHeight;
            canvas.getContext('2d').drawImage(cameraVideo, 0, 0);
            canvas.toBlob((blob) => {
                if (!blob) return;
                const transfer = new DataTransfer();
                transfer.items.add(new File([blob], 'kamera.jpg', { type: 'image/jpeg' }));
                photo.files = transfer.files;
                cameraDialog.close();
                updatePreview();
            }, 'image/jpeg', 0.9);
        };
    }

    camera.onchange = () => {
        if (camera.files.length) photo.files = ownCopy(camera.files[0]);
        camera.value = '';
        updatePreview();
    };
    photo.onchange = updatePreview;

    // Video: "Rekam video" opens the phone's camera app through capture; desktops just get a file picker.
    const video = form.elements.video;
    const videoCamera = document.getElementById('report-video-camera');
    const videoPreview = document.getElementById('video-preview');

    const videoError = form.querySelector('[data-video-error]');
    const videoThumb = videoPreview.querySelector('[data-video-thumb]');
    let videoUrl;

    function updateVideo() {
        const file = video.files[0];
        videoError.hidden = true;
        // Quick size check, shown next to the control (the top error box is off-screen after the camera app);
        // the server re-checks type, size and duration.
        if (file?.size > 25 * 1024 * 1024) {
            video.value = '';
            videoError.textContent = `Video ${Math.round(file.size / 1048576)} MB, maksimal 25 MB. Rekam lebih singkat (±10 detik) atau pilih video lain.`;
            videoError.hidden = false;
        }
        if (videoUrl) URL.revokeObjectURL(videoUrl);
        videoUrl = video.files.length ? URL.createObjectURL(video.files[0]) : undefined;
        if (videoUrl) videoThumb.src = videoUrl; else videoThumb.removeAttribute('src');
        videoPreview.hidden = !video.files.length;
        videoPreview.querySelector('[data-video-name]').textContent = video.files.length
            ? `${video.files[0].name} (${(video.files[0].size / 1048576).toFixed(1)} MB)` : '';
    }

    video.hidden = true;
    document.getElementById('video-controls').hidden = false;
    form.querySelector('[data-video-gallery]').onclick = () => video.click();
    form.querySelector('[data-video-camera]').onclick = () => videoCamera.click();
    videoCamera.onchange = () => {
        if (videoCamera.files.length) video.files = ownCopy(videoCamera.files[0]);
        videoCamera.value = '';
        updateVideo();
    };
    video.onchange = updateVideo;
    form.querySelector('[data-video-remove]').onclick = () => {
        video.value = '';
        updateVideo();
    };

    form.querySelector('[data-remove]').onclick = () => {
        photo.value = '';
        updatePreview();
    };

    // Step one: photo or video. Only the chosen one is sent, so switching drops the other file.
    const panels = form.querySelectorAll('[data-media-panel]');
    const choices = form.querySelectorAll('[data-media]');
    function chooseMedia(type) {
        choices.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.media === type)));
        panels.forEach(panel => { panel.hidden = panel.dataset.mediaPanel !== type; });
        if (type !== 'photo' && photo.files.length) { photo.value = ''; updatePreview(); }
        if (type !== 'video' && video.files.length) { video.value = ''; updateVideo(); }
    }
    choices.forEach(button => { button.onclick = () => chooseMedia(button.dataset.media); });
    document.getElementById('media-choice').hidden = false;
    chooseMedia(null);

    // Voice to text for the description: record in any browser with MediaRecorder, transcribe on our Whisper server.
    const voice = document.getElementById('voice-input');
    if (voice && navigator.mediaDevices?.getUserMedia && window.MediaRecorder) {
        const description = form.elements.description;
        const voiceButton = voice.querySelector('[data-voice]');
        const voiceLabel = voice.querySelector('[data-voice-label]');
        const voiceStatus = voice.querySelector('[data-voice-status]');
        let recorder;
        let stopTimer;

        function setVoice(state, message) {
            voiceButton.setAttribute('aria-pressed', String(state === 'recording'));
            voiceButton.disabled = state === 'working';
            voiceLabel.textContent = { recording: 'Berhenti', working: 'Memproses…' }[state] ?? 'Bicara';
            voiceStatus.textContent = message;
        }

        async function transcribe(blob) {
            if (!blob.size) {
                setVoice('idle', 'Suara tidak terekam. Tekan Bicara lalu coba lagi.');
                return;
            }
            setVoice('working', 'Mengubah suara menjadi teks…');
            const body = new FormData();
            body.append('_token', form.elements._token.value);
            const extension = blob.type.includes('mp4') ? 'm4a' : blob.type.includes('ogg') ? 'ogg' : 'webm';
            body.append('audio', blob, `suara.${extension}`);
            let message = 'Koneksi terputus. Coba lagi atau ketik penjelasan.';
            try {
                const response = await fetch(voice.dataset.url, { method: 'POST', body, headers: { Accept: 'application/json' } });
                const result = await response.json().catch(() => ({}));
                if (response.ok && result.text) {
                    // Append to what the citizen already typed, within the field's 2,000-character limit.
                    description.value = `${description.value.trimEnd()} ${result.text}`.trim().slice(0, description.maxLength);
                    setVoice('idle', 'Selesai. Periksa teksnya, lalu tekan Bicara untuk menambah.');
                    return;
                }
                message = response.ok ? 'Suara tidak terdengar jelas. Coba lagi di tempat yang lebih tenang.'
                    : response.status === 429 ? 'Terlalu banyak rekaman. Tunggu sebentar lalu coba lagi.'
                    : response.status === 419 ? 'Sesi berakhir. Muat ulang halaman lalu coba lagi.'
                    : result.message && response.status !== 422 ? result.message
                    : Object.values(result.errors ?? {}).flat()[0] ?? 'Suara belum bisa diproses. Coba lagi atau ketik penjelasan.';
            } catch {
                // Network error: keep the default message.
            }
            setVoice('idle', message);
        }

        async function startRecording() {
            let stream;
            try {
                stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            } catch {
                setVoice('idle', 'Izin mikrofon ditolak. Izinkan mikrofon di browser, atau ketik penjelasan.');
                return;
            }
            const chunks = [];
            recorder = new MediaRecorder(stream);
            recorder.ondataavailable = (event) => { if (event.data.size) chunks.push(event.data); };
            recorder.onstop = () => {
                clearTimeout(stopTimer);
                stream.getTracks().forEach(track => track.stop());
                transcribe(new Blob(chunks, { type: recorder.mimeType }));
            };
            recorder.start();
            // Two minutes keeps the upload small and the server's work short.
            stopTimer = setTimeout(() => recorder.state === 'recording' && recorder.stop(), 120000);
            setVoice('recording', 'Merekam… tekan Berhenti bila selesai (maks. 2 menit).');
        }

        voiceButton.onclick = () => (recorder?.state === 'recording' ? recorder.stop() : startRecording());
        voice.hidden = false;
    }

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
            } else if (response.status >= 500) {
                feedback('Server belum bisa memproses aduan. Coba beberapa saat lagi.');
            } else {
                feedback('Pengiriman belum terkonfirmasi. Coba kirim kembali.');
            }
        } catch {
            feedback('Koneksi terputus. Isian masih tersedia. Coba kirim kembali setelah tersambung.');
        }
        // Re-enable the button so the citizen can retry (the server is idempotent per submission id).
        sending = false;
        submit.disabled = false;
        submit.innerHTML = submitHtml;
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
