// Client-side 15-second Sip video validator & Cloudflare Worker uploader.
(function () {
    function initField(field) {
        if (field.dataset.bound === '1') return;
        field.dataset.bound = '1';

        const input       = field.querySelector('.sip-video-input');
        const cameraInput = field.querySelector('.sip-camera-input');
        const urlInput    = field.querySelector('input[name="video_url"]');
        const durInput   = field.querySelector('input[name="video_duration"]');
        const previewBox = field.querySelector('.sip-preview-box');
        const previewVid = field.querySelector('.sip-preview-video');
        const durBadge   = field.querySelector('.sip-dur-badge');
        const statusEl   = field.querySelector('.sip-upload-status');
        const removeBtn  = field.querySelector('.sip-remove-btn');
        const pickLabel  = field.querySelector('.sip-pick-label');

        const maxMb   = parseInt(field.dataset.maxMb, 10) || 25;
        const maxSecs = parseFloat(field.dataset.maxSecs) || 15.5;

        function reset() {
            urlInput.value = '';
            durInput.value = '';
            if (previewVid.src && previewVid.src.startsWith('blob:')) {
                URL.revokeObjectURL(previewVid.src);
            }
            previewVid.removeAttribute('src');
            previewBox.classList.add('hidden');
            pickLabel.classList.remove('hidden');
            statusEl.textContent = '';
            if (input) input.value = '';
            if (cameraInput) cameraInput.value = '';
        }

        removeBtn?.addEventListener('click', reset);

        function handleVideoFile(file, srcInput) {
            if (!file) return;

            const allowed = ['video/mp4', 'video/webm', 'video/quicktime'];
            if (file.type && !allowed.includes(file.type)) {
                window.higoffeToast && window.higoffeToast('Use MP4, WebM, or MOV video.', 'warning');
                srcInput.value = '';
                return;
            }
            if (file.size > maxMb * 1024 * 1024) {
                window.higoffeToast && window.higoffeToast('Video must be under ' + maxMb + ' MB.', 'warning');
                srcInput.value = '';
                return;
            }

            const blobUrl = URL.createObjectURL(file);
            const probe = document.createElement('video');
            probe.preload = 'metadata';
            probe.src = blobUrl;

            probe.onloadedmetadata = async function () {
                const dur = Math.round(probe.duration || 0);
                if (probe.duration > maxSecs) {
                    URL.revokeObjectURL(blobUrl);
                    window.higoffeToast && window.higoffeToast('Sips are limited to 15 seconds (' + Math.ceil(probe.duration) + 's selected).', 'warning');
                    srcInput.value = '';
                    return;
                }

                previewVid.src = blobUrl;
                durBadge.textContent = (dur || 1) + 's';
                previewBox.classList.remove('hidden');
                pickLabel.classList.add('hidden');
                statusEl.textContent = 'Uploading Sip (' + (dur || 1) + 's)…';

                try {
                    const form = new FormData();
                    form.append('file', file);
                    form.append('token', field.dataset.token);
                    form.append('expiry', field.dataset.expiry);
                    form.append('user_id', field.dataset.userId);
                    form.append('scope', field.dataset.scope || 'sip');

                    const res = await fetch(field.dataset.workerUrl + '/upload', { method: 'POST', body: form });
                    const data = await res.json();
                    if (!data.ok || !data.url) {
                        throw new Error(data.error || 'Video upload failed.');
                    }
                    urlInput.value = data.url;
                    durInput.value = Math.max(1, Math.min(15, dur || 1));
                    statusEl.textContent = 'Sip ready ✓';
                } catch (err) {
                    statusEl.textContent = err.message || 'Upload failed — check worker video support.';
                    window.higoffeToast && window.higoffeToast(statusEl.textContent, 'error');
                    urlInput.value = '';
                    durInput.value = '';
                }
            };

            probe.onerror = function () {
                URL.revokeObjectURL(blobUrl);
                window.higoffeToast && window.higoffeToast('Could not read video file.', 'error');
                srcInput.value = '';
            };
        }

        input?.addEventListener('change', function () { handleVideoFile(input.files && input.files[0], input); });
        cameraInput?.addEventListener('change', function () { handleVideoFile(cameraInput.files && cameraInput.files[0], cameraInput); });
    }

    function initAll() {
        document.querySelectorAll('.sip-video-field').forEach(initField);
    }
    document.addEventListener('DOMContentLoaded', initAll);
    document.addEventListener('turbo:load', initAll);
})();
