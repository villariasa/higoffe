// Client-side 15-second Sip video validator, auto-stopping camera recorder, & Cloudflare Worker uploader.
(function () {
    // Shared in-app 15s camera recorder modal (created once)
    let recModal = null;
    let activeStream = null;
    let activeRecorder = null;
    let activeTimer = null;
    let activeOnDone = null;

    function ensureRecorderModal() {
        if (recModal) return recModal;
        recModal = document.createElement('div');
        recModal.id = 'sip-recorder-modal';
        recModal.className = 'fixed inset-0 z-[95] hidden flex-col items-center justify-center bg-black/90 p-4';
        recModal.innerHTML =
            '<div class="relative flex w-full max-w-md flex-col overflow-hidden rounded-3xl bg-black border border-white/15 shadow-2xl">' +
            '  <div class="flex items-center justify-between px-4 py-3 text-white">' +
            '    <span class="inline-flex items-center gap-2 text-xs font-extrabold uppercase tracking-wider">' +
            '      <span id="sip-rec-dot" class="h-2.5 w-2.5 rounded-full bg-white/40"></span>' +
            '      <span id="sip-rec-timer">0:15</span>' +
            '    </span>' +
            '    <button type="button" id="sip-rec-close" class="flex h-8 w-8 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20">&times;</button>' +
            '  </div>' +
            '  <div class="h-1 w-full bg-white/10"><div id="sip-rec-bar" class="h-full w-0 bg-accent transition-[width] duration-100"></div></div>' +
            '  <video id="sip-rec-live" autoplay playsinline muted class="max-h-[62dvh] w-full bg-black object-cover"></video>' +
            '  <div class="flex items-center justify-center gap-4 p-4">' +
            '    <button type="button" id="sip-rec-action" class="rounded-full bg-accent px-6 py-3 text-xs font-extrabold text-white shadow-lg">Start Recording (15s)</button>' +
            '  </div>' +
            '</div>';
        document.body.appendChild(recModal);

        recModal.querySelector('#sip-rec-close').addEventListener('click', closeRecorder);
        recModal.querySelector('#sip-rec-action').addEventListener('click', toggleRecording);
        return recModal;
    }

    function stopTracks() {
        if (activeTimer) { clearInterval(activeTimer); activeTimer = null; }
        if (activeStream) {
            activeStream.getTracks().forEach(t => t.stop());
            activeStream = null;
        }
        const live = document.getElementById('sip-rec-live');
        if (live) live.srcObject = null;
    }

    function closeRecorder() {
        if (activeRecorder && activeRecorder.state === 'recording') {
            activeRecorder.onstop = null;
            activeRecorder.stop();
        }
        activeRecorder = null;
        stopTracks();
        if (recModal) {
            recModal.classList.add('hidden');
            recModal.classList.remove('flex');
        }
    }

    function toggleRecording() {
        const btn = document.getElementById('sip-rec-action');
        const dot = document.getElementById('sip-rec-dot');
        const timerEl = document.getElementById('sip-rec-timer');
        const bar = document.getElementById('sip-rec-bar');

        if (activeRecorder && activeRecorder.state === 'recording') {
            activeRecorder.stop();
            return;
        }
        if (!activeStream) return;

        const mimeCandidates = ['video/mp4', 'video/webm;codecs=vp8,opus', 'video/webm'];
        const mimeType = mimeCandidates.find(m => MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(m)) || '';
        const chunks = [];
        activeRecorder = mimeType ? new MediaRecorder(activeStream, { mimeType }) : new MediaRecorder(activeStream);

        activeRecorder.ondataavailable = function (e) {
            if (e.data && e.data.size > 0) chunks.push(e.data);
        };
        activeRecorder.onstop = function () {
            const finalType = (activeRecorder && activeRecorder.mimeType) || 'video/webm';
            const cleanType = finalType.split(';')[0];
            const ext = cleanType === 'video/mp4' ? 'mp4' : 'webm';
            const blob = new Blob(chunks, { type: cleanType });
            const file = new File([blob], 'sip-' + Date.now() + '.' + ext, { type: cleanType });
            const cb = activeOnDone;
            activeRecorder = null;
            stopTracks();
            if (recModal) {
                recModal.classList.add('hidden');
                recModal.classList.remove('flex');
            }
            if (cb) cb(file);
        };

        const startedAt = Date.now();
        const maxMs = 15000;
        dot.className = 'h-2.5 w-2.5 animate-pulse rounded-full bg-red-500';
        btn.textContent = 'Stop & Use Video';
        btn.className = 'rounded-full bg-red-600 px-6 py-3 text-xs font-extrabold text-white shadow-lg';

        activeRecorder.start(250);
        activeTimer = setInterval(function () {
            const elapsed = Date.now() - startedAt;
            const remain = Math.max(0, Math.ceil((maxMs - elapsed) / 1000));
            timerEl.textContent = '0:' + String(remain).padStart(2, '0');
            bar.style.width = Math.min(100, (elapsed / maxMs) * 100) + '%';
            if (elapsed >= maxMs) {
                clearInterval(activeTimer);
                activeTimer = null;
                if (activeRecorder && activeRecorder.state === 'recording') {
                    activeRecorder.stop();
                }
            }
        }, 100);
    }

    async function openCameraRecorder(onDone, fallbackInput) {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.MediaRecorder) {
            fallbackInput?.click();
            return;
        }
        try {
            try {
                activeStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: true });
            } catch (e) {
                activeStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
            }
        } catch (err) {
            window.higoffeToast && window.higoffeToast('Camera unavailable — opening file picker.', 'info');
            fallbackInput?.click();
            return;
        }

        const modal = ensureRecorderModal();
        activeOnDone = onDone;
        document.getElementById('sip-rec-timer').textContent = '0:15';
        document.getElementById('sip-rec-bar').style.width = '0%';
        document.getElementById('sip-rec-dot').className = 'h-2.5 w-2.5 rounded-full bg-white/40';
        const btn = document.getElementById('sip-rec-action');
        btn.textContent = 'Start Recording (15s)';
        btn.className = 'rounded-full bg-accent px-6 py-3 text-xs font-extrabold text-white shadow-lg';

        const live = document.getElementById('sip-rec-live');
        live.srcObject = activeStream;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function initField(field) {
        if (field.dataset.bound === '1') return;
        field.dataset.bound = '1';

        const input       = field.querySelector('.sip-video-input');
        const cameraInput = field.querySelector('.sip-camera-input');
        const recordBtn   = field.querySelector('.sip-record-btn');
        const urlInput    = field.querySelector('input[name="video_url"]');
        const durInput    = field.querySelector('input[name="video_duration"]');
        const previewBox  = field.querySelector('.sip-preview-box');
        const previewVid  = field.querySelector('.sip-preview-video');
        const durBadge    = field.querySelector('.sip-dur-badge');
        const statusEl    = field.querySelector('.sip-upload-status');
        const removeBtn   = field.querySelector('.sip-remove-btn');
        const pickLabel   = field.querySelector('.sip-pick-label');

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
                if (srcInput) srcInput.value = '';
                return;
            }
            if (file.size > maxMb * 1024 * 1024) {
                window.higoffeToast && window.higoffeToast('Video must be under ' + maxMb + ' MB.', 'warning');
                if (srcInput) srcInput.value = '';
                return;
            }

            const blobUrl = URL.createObjectURL(file);
            const probe = document.createElement('video');
            probe.preload = 'metadata';
            probe.src = blobUrl;

            probe.onloadedmetadata = async function () {
                const rawDur = Number.isFinite(probe.duration) ? probe.duration : 15;
                const dur = Math.min(15, Math.max(1, Math.round(rawDur)));
                if (Number.isFinite(probe.duration) && probe.duration > maxSecs) {
                    URL.revokeObjectURL(blobUrl);
                    window.higoffeToast && window.higoffeToast('Sips are limited to 15 seconds (' + Math.ceil(probe.duration) + 's selected).', 'warning');
                    if (srcInput) srcInput.value = '';
                    return;
                }

                previewVid.src = blobUrl;
                durBadge.textContent = dur + 's';
                previewBox.classList.remove('hidden');
                pickLabel.classList.add('hidden');
                statusEl.textContent = 'Uploading Sip (' + dur + 's)…';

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
                    durInput.value = dur;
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
                if (srcInput) srcInput.value = '';
            };
        }

        input?.addEventListener('change', function () { handleVideoFile(input.files && input.files[0], input); });
        cameraInput?.addEventListener('change', function () { handleVideoFile(cameraInput.files && cameraInput.files[0], cameraInput); });
        recordBtn?.addEventListener('click', function () {
            openCameraRecorder(function (recordedFile) {
                handleVideoFile(recordedFile, null);
            }, cameraInput);
        });
    }

    function initAll() {
        document.querySelectorAll('.sip-video-field').forEach(initField);
    }
    initAll();
    document.addEventListener('DOMContentLoaded', initAll);
    document.addEventListener('turbo:load', initAll);
})();
