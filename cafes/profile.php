<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Uploads.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/image_upload_field.php';
require_once __DIR__ . '/../includes/icons.php';
require_role('seller');

$pdo = (new Database())->connect();
$cafeModel = new Cafe($pdo);
$cafe = $cafeModel->getByOwner((string) $_SESSION['user_id']);

$error = '';
$saved = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cafe_name        = (string) trim($_POST['cafe_name'] ?? '');
    $description      = (string) trim($_POST['description'] ?? '');
    $canonical_addr   = (string) trim($_POST['address'] ?? '');
    $location_details = (string) trim($_POST['location_details'] ?? '');
    $logo_url         = (string) trim($_POST['logo_url'] ?? '');
    $cover_url        = (string) trim($_POST['cover_url'] ?? '');
    $lat_raw          = trim((string) ($_POST['latitude'] ?? ''));
    $lng_raw          = trim((string) ($_POST['longitude'] ?? ''));
    $latitude         = $lat_raw !== '' && is_numeric($lat_raw) ? (float) $lat_raw : null;
    $longitude        = $lng_raw !== '' && is_numeric($lng_raw) ? (float) $lng_raw : null;

    $coords_valid = ($latitude === null && $longitude === null)
        || ($latitude !== null && $longitude !== null && $latitude >= -90 && $latitude <= 90 && $longitude >= -180 && $longitude <= 180);

    // Combine canonical address + optional landmark/unit details if provided, keeping within VARCHAR(255)
    $final_address = $canonical_addr;
    if ($location_details !== '' && $final_address !== '' && !str_contains($final_address, $location_details)) {
        $final_address = $location_details . ' — ' . $final_address;
    } elseif ($location_details !== '' && $final_address === '') {
        $final_address = $location_details;
    }
    if (mb_strlen($final_address) > 255) {
        $final_address = mb_substr($final_address, 0, 255);
    }

    $amenities_in  = is_array($_POST['amenities'] ?? null) ? $_POST['amenities'] : [];
    $open_time_in  = preg_match('/^\d{2}:\d{2}$/', (string) ($_POST['open_time'] ?? '')) ? (string) $_POST['open_time'] : '08:00';
    $close_time_in = preg_match('/^\d{2}:\d{2}$/', (string) ($_POST['close_time'] ?? '')) ? (string) $_POST['close_time'] : '22:00';
    $ov_raw        = (string) ($_POST['is_open_override'] ?? '');
    $override_in   = $ov_raw === 'open' ? true : ($ov_raw === 'closed' ? false : null);
    $stamp_goal_in = max(2, min(20, (int) ($_POST['stamp_goal'] ?? 5)));
    $stamp_rew_in  = trim((string) ($_POST['stamp_reward'] ?? 'Free Signature Drink'));

    if ($cafe_name === '') {
        $error = 'Café name is required.';
    } elseif (mb_strlen($cafe_name) > 150) {
        $error = 'Café name must be 150 characters or fewer.';
    } elseif (!$coords_valid) {
        $error = 'Invalid map coordinates. Please select a location on the map.';
    } elseif ($final_address !== '' && ($latitude === null || $longitude === null)) {
        $error = 'Please select your location from the suggestions or pin it on the map.';
    } elseif (!Uploads::isAllowedMediaUrl($logo_url) || !Uploads::isAllowedMediaUrl($cover_url)) {
        $error = 'Invalid image URL.';
    } elseif ($cafe) {
        $cafeModel->update((string) $cafe['cafe_id'], $cafe_name, $description, $final_address, $logo_url, $cover_url, $latitude, $longitude);
        $cafeModel->updateStorefrontMeta((string) $cafe['cafe_id'], $amenities_in, $open_time_in, $close_time_in, $override_in, $stamp_goal_in, $stamp_rew_in);
        $cafe = $cafeModel->getByOwner((string) $_SESSION['user_id']);
        $saved = true;
    } else {
        $cafe_id = $cafeModel->create((string) $_SESSION['user_id'], $cafe_name, $description, $final_address, $latitude, $longitude);
        if ($logo_url !== '' || $cover_url !== '') {
            $cafeModel->update((string) $cafe_id, $cafe_name, $description, $final_address, $logo_url, $cover_url, $latitude, $longitude);
        }
        $cafeModel->updateStorefrontMeta((string) $cafe_id, $amenities_in, $open_time_in, $close_time_in, $override_in, $stamp_goal_in, $stamp_rew_in);
        $cafe = $cafeModel->getById((string) $cafe_id);
        $saved = true;
    }
}

$upload_auth = Uploads::issueToken((string) $_SESSION['user_id'], 'cafe');

$page_title = $cafe ? 'Edit café profile' : 'Set up your café';
$back_url = '/queue/index.php';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mx-auto max-w-3xl px-4 py-4 pb-28 lg:px-6 lg:pb-12">
    <?php if ($saved): ?>
        <script>document.addEventListener('DOMContentLoaded', function () { window.higoffeToast('Café profile saved.', 'success'); });</script>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <script>document.addEventListener('DOMContentLoaded', function () { window.higoffeToast(<?= json_encode($error, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>, 'error'); });</script>
    <?php endif; ?>

    <!-- Page Header -->
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <a href="/queue/index.php"
               class="hidden lg:inline-flex h-9 w-9 items-center justify-center rounded-full border border-stone-200 bg-white text-stone-600 hover:border-coffee hover:text-coffee"
               title="Back">
                <?php icon('arrow-left', 'w-4 h-4'); ?>
            </a>
            <div>
                <h1 class="text-lg font-extrabold text-stone-900 sm:text-xl"><?= htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') ?></h1>
                <p class="text-xs text-stone-500">Manage your café information, appearance, and location.</p>
            </div>
        </div>
        <?php if ($cafe): ?>
            <a href="/cafes/view.php?id=<?= (string) $cafe['cafe_id'] ?>"
               class="inline-flex items-center gap-1 rounded-full border border-stone-200 bg-white px-3.5 py-1.5 text-xs font-bold text-accent hover:border-accent">
                View public storefront &rarr;
            </a>
        <?php endif; ?>
    </div>

    <form method="post" id="cafe-profile-form" class="space-y-4">
        <!-- Card 1: Store Profile & Media -->
        <section class="rounded-2xl border border-stone-100 bg-white p-4 shadow-sm sm:p-6 space-y-4">
            <div class="border-b border-stone-100 pb-3">
                <h2 class="text-sm font-extrabold text-stone-900">Store Profile</h2>
                <p class="text-xs text-stone-400">How customers recognize your café across discovery, feed, and ordering.</p>
            </div>

            <div>
                <label for="cafe-name-input" class="mb-1 block text-xs font-bold text-stone-600">Café name <span class="text-red-500">*</span></label>
                <input type="text" id="cafe-name-input" name="cafe_name" maxlength="150" required
                       value="<?= htmlspecialchars($cafe['cafe_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                       placeholder="e.g. Higoffe Coffee Co."
                       class="w-full rounded-xl border border-stone-200 bg-cream p-2.5 text-sm text-stone-900 focus:border-coffee focus:outline-none">
            </div>

            <div>
                <div class="mb-1 flex items-center justify-between">
                    <label for="cafe-desc-input" class="text-xs font-bold text-stone-600">Description</label>
                    <span id="desc-char-count" class="text-[11px] text-stone-400"></span>
                </div>
                <textarea id="cafe-desc-input" name="description" rows="3" maxlength="500"
                          placeholder="Tell customers about your coffee, vibe, and specialties…"
                          class="w-full rounded-xl border border-stone-200 bg-cream p-2.5 text-sm text-stone-900 focus:border-coffee focus:outline-none"><?= htmlspecialchars($cafe['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <div class="grid grid-cols-1 gap-4 pt-1 sm:grid-cols-2">
                <div class="rounded-xl border border-stone-100 bg-cream/60 p-3" data-media-field="logo_url">
                    <?php render_image_upload_field($upload_auth, 'logo_url', 'Café logo', $cafe['logo_url'] ?? '', 4, 1); ?>
                    <button type="button" class="remove-media-btn mt-2 text-[11px] font-semibold text-red-500 hover:underline <?= empty($cafe['logo_url']) ? 'hidden' : '' ?>">Remove logo</button>
                </div>
                <div class="rounded-xl border border-stone-100 bg-cream/60 p-3" data-media-field="cover_url">
                    <?php render_image_upload_field($upload_auth, 'cover_url', 'Cover image', $cafe['cover_url'] ?? '', 4, 16 / 9); ?>
                    <button type="button" class="remove-media-btn mt-2 text-[11px] font-semibold text-red-500 hover:underline <?= empty($cafe['cover_url']) ? 'hidden' : '' ?>">Remove cover</button>
                </div>
            </div>
        </section>

        <!-- Card 2: Single Location Autocomplete & Map Picker -->
        <section class="rounded-2xl border border-stone-100 bg-white p-4 shadow-sm sm:p-6 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-stone-100 pb-3">
                <div>
                    <h2 class="text-sm font-extrabold text-stone-900">Café Location</h2>
                    <p class="text-xs text-stone-400">Search your address or place name, then fine-tune the pin on the map.</p>
                </div>
                <button type="button" id="btn-use-location"
                        class="inline-flex items-center gap-1.5 rounded-full border border-stone-200 bg-cream px-3 py-1.5 text-xs font-bold text-coffee hover:border-accent hover:text-accent">
                    <?php icon('map-pin-solid', 'w-3.5 h-3.5 text-accent'); ?>
                    <span>Use current location</span>
                </button>
            </div>

            <!-- Single Address Autocomplete Search -->
            <div class="relative z-30">
                <label for="location-search" class="mb-1 block text-xs font-bold text-stone-600">Address search</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-stone-400">
                        <?php icon('magnifying-glass', 'w-4 h-4'); ?>
                    </span>
                    <input type="search" id="location-search" autocomplete="off"
                           placeholder="Search your café address or place name"
                           class="w-full rounded-xl border border-stone-200 bg-cream py-2.5 pl-9 pr-9 text-sm text-stone-900 placeholder:text-stone-400 focus:border-coffee focus:outline-none">
                    <span id="location-search-spinner" class="hidden absolute inset-y-0 right-3 flex items-center text-[11px] font-semibold text-stone-400">…</span>
                </div>

                <!-- Autocomplete Dropdown (positioned outside overflow-hidden containers) -->
                <div id="location-suggestions"
                     class="hidden absolute left-0 right-0 mt-1.5 max-h-64 overflow-y-auto rounded-2xl border border-stone-200 bg-white shadow-xl divide-y divide-stone-100">
                </div>
            </div>

            <!-- Selected Location Summary -->
            <div id="selected-location-card" class="rounded-xl border border-stone-200 bg-cream p-3.5">
                <div class="flex items-start gap-2.5">
                    <span class="mt-0.5 shrink-0 text-accent"><?php icon('map-pin-solid', 'w-4 h-4'); ?></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-[11px] font-bold uppercase tracking-wide text-stone-400">Selected café location</p>
                        <p id="selected-address-text" class="mt-0.5 text-sm font-bold text-stone-900">
                            <?= !empty($cafe['address']) ? htmlspecialchars($cafe['address'], ENT_QUOTES, 'UTF-8') : 'No location selected yet — search above or tap the map.' ?>
                        </p>
                        <p id="selected-coords-text" class="mt-0.5 text-[11px] text-stone-500">
                            <?php if (!empty($cafe['latitude']) && !empty($cafe['longitude'])): ?>
                                <?= number_format((float) $cafe['latitude'], 5) ?>, <?= number_format((float) $cafe['longitude'], 5) ?>
                            <?php else: ?>
                                Coordinates not set
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Interactive Leaflet Map -->
            <div>
                <div id="map-preview-wrap" class="overflow-hidden rounded-2xl border border-stone-200 shadow-inner">
                    <div id="pin-map" class="h-64 w-full sm:h-72"></div>
                </div>
                <p class="mt-1.5 text-[11px] text-stone-400">Drag the pin or click anywhere on the map to adjust your exact café entrance.</p>
            </div>

            <!-- Optional Address Details (separate from canonical provider address) -->
            <div>
                <label for="location-details-input" class="mb-1 block text-xs font-bold text-stone-600">Optional unit, floor, or landmark</label>
                <input type="text" id="location-details-input" name="location_details" maxlength="100"
                       placeholder="e.g. Ground floor, beside the convenience store"
                       class="w-full rounded-xl border border-stone-200 bg-cream p-2.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-coffee focus:outline-none">
            </div>

            <!-- Canonical hidden location fields -->
            <input type="hidden" name="address" id="input-address" value="<?= htmlspecialchars($cafe['address'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="latitude" id="input-lat" value="<?= htmlspecialchars($cafe['latitude'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="longitude" id="input-lng" value="<?= htmlspecialchars($cafe['longitude'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        </section>

        <?php
        $cur_amenities = Cafe::parseAmenities($cafe['amenities'] ?? '');
        $cur_open = $cafe['open_time'] ?? '08:00';
        $cur_close = $cafe['close_time'] ?? '22:00';
        $ov = $cafe['is_open_override'] ?? null;
        $cur_ov = ($ov === true || $ov === 't' || $ov === 'true') ? 'open' : (($ov === false || $ov === 'f' || $ov === 'false') ? 'closed' : '');
        $cur_goal = (int) ($cafe['stamp_goal'] ?? 5);
        $cur_rew = (string) ($cafe['stamp_reward'] ?? 'Free Signature Drink');
        ?>
        <!-- Vibes, Operating Hours & Loyalty Stamp Card -->
        <section class="rounded-2xl border border-stone-200 bg-white p-5 shadow-sm space-y-4">
            <div class="border-b border-stone-100 pb-3">
                <h2 class="text-sm font-black text-stone-900">Vibes, Hours &amp; Loyalty Stamp Card</h2>
                <p class="mt-0.5 text-xs text-stone-500">Help customers discover your café and reward repeat visits.</p>
            </div>

            <div>
                <p class="mb-2 text-xs font-bold text-stone-700">Café Vibes &amp; Amenities</p>
                <div class="flex flex-wrap gap-2">
                    <?php foreach (Cafe::AMENITY_LABELS as $ak => $alabel): ?>
                        <?php $checked = in_array($ak, $cur_amenities, true); ?>
                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-stone-200 bg-cream px-3 py-1.5 text-xs font-semibold text-stone-700 hover:border-accent">
                            <input type="checkbox" name="amenities[]" value="<?= htmlspecialchars($ak, ENT_QUOTES, 'UTF-8') ?>" <?= $checked ? 'checked' : '' ?> class="h-3.5 w-3.5 accent-accent">
                            <span><?= htmlspecialchars($alabel, ENT_QUOTES, 'UTF-8') ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-bold text-stone-700">Opens at</label>
                    <input type="time" name="open_time" value="<?= htmlspecialchars($cur_open, ENT_QUOTES, 'UTF-8') ?>" class="w-full rounded-xl border border-stone-200 bg-cream p-2.5 text-sm text-stone-900">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-bold text-stone-700">Closes at</label>
                    <input type="time" name="close_time" value="<?= htmlspecialchars($cur_close, ENT_QUOTES, 'UTF-8') ?>" class="w-full rounded-xl border border-stone-200 bg-cream p-2.5 text-sm text-stone-900">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-bold text-stone-700">Status Override</label>
                    <select name="is_open_override" class="w-full rounded-xl border border-stone-200 bg-cream p-2.5 text-sm text-stone-900">
                        <option value="" <?= $cur_ov === '' ? 'selected' : '' ?>>Auto (use hours)</option>
                        <option value="open" <?= $cur_ov === 'open' ? 'selected' : '' ?>>Force Open</option>
                        <option value="closed" <?= $cur_ov === 'closed' ? 'selected' : '' ?>>Force Closed</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-bold text-stone-700">Stamp Card Goal (orders)</label>
                    <input type="number" name="stamp_goal" min="2" max="20" value="<?= $cur_goal ?>" class="w-full rounded-xl border border-stone-200 bg-cream p-2.5 text-sm text-stone-900">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-bold text-stone-700">Stamp Reward</label>
                    <input type="text" name="stamp_reward" maxlength="120" value="<?= htmlspecialchars($cur_rew, ENT_QUOTES, 'UTF-8') ?>" class="w-full rounded-xl border border-stone-200 bg-cream p-2.5 text-sm text-stone-900">
                </div>
            </div>
        </section>

        <!-- Sticky Bottom Save Bar -->
        <div class="sticky bottom-[64px] z-30 flex items-center justify-between gap-3 rounded-2xl border border-stone-200 bg-white/95 px-4 py-3 shadow-lg backdrop-blur lg:bottom-4">
            <div class="flex items-center gap-2 min-w-0">
                <span id="unsaved-badge" class="hidden inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-bold text-amber-700">
                    <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span> Unsaved changes
                </span>
                <span id="saved-hint" class="text-xs text-stone-400 truncate">All changes synced</span>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <a href="/queue/index.php" class="rounded-full border border-stone-200 px-4 py-2 text-xs font-bold text-stone-600 hover:bg-stone-50">Cancel</a>
                <button type="submit" id="save-profile-btn"
                        class="rounded-full bg-accent px-5 py-2 text-xs font-bold text-white shadow-sm hover:opacity-95 active:scale-[0.99] transition disabled:opacity-60">
                    Save Changes
                </button>
            </div>
        </div>
    </form>
</div>

<script src="/includes/image_upload.js"></script>
<script src="/includes/location.js"></script>
<script>
(function () {
    const form         = document.getElementById('cafe-profile-form');
    const saveBtn      = document.getElementById('save-profile-btn');
    const unsavedBadge = document.getElementById('unsaved-badge');
    const savedHint    = document.getElementById('saved-hint');
    const descInput    = document.getElementById('cafe-desc-input');
    const descCount    = document.getElementById('desc-char-count');

    let isDirty = false;
    let isSubmitting = false;

    function markDirty() {
        if (isDirty) return;
        isDirty = true;
        unsavedBadge.classList.remove('hidden');
        savedHint.classList.add('hidden');
    }

    function updateDescCount() {
        if (!descInput || !descCount) return;
        descCount.textContent = descInput.value.length + '/500';
    }
    updateDescCount();
    descInput?.addEventListener('input', updateDescCount);

    form.querySelectorAll('input, textarea').forEach(el => {
        if (el.id === 'location-search') return;
        el.addEventListener('input', markDirty);
        el.addEventListener('change', markDirty);
    });

    // Media remove buttons + hook into upload completion
    document.querySelectorAll('[data-media-field]').forEach(box => {
        const urlInput  = box.querySelector('.url-input');
        const preview   = box.querySelector('.preview-img');
        const statusTxt = box.querySelector('.status-text');
        const removeBtn = box.querySelector('.remove-media-btn');

        const observer = new MutationObserver(() => {
            const hasUrl = urlInput.value.trim() !== '';
            removeBtn.classList.toggle('hidden', !hasUrl);
            if (hasUrl) markDirty();
        });
        observer.observe(urlInput, { attributes: true, attributeFilter: ['value'] });
        box.querySelector('.file-input')?.addEventListener('change', () => setTimeout(() => {
            removeBtn.classList.toggle('hidden', urlInput.value.trim() === '');
        }, 400));

        removeBtn.addEventListener('click', () => {
            urlInput.value = '';
            if (preview) { preview.src = ''; preview.classList.add('hidden'); }
            if (statusTxt) statusTxt.textContent = '';
            removeBtn.classList.add('hidden');
            markDirty();
        });
    });

    window.addEventListener('beforeunload', function (e) {
        if (isDirty && !isSubmitting) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    form.addEventListener('submit', function () {
        isSubmitting = true;
        isDirty = false;
        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving…';
    });

    // ── Map + Single Address Autocomplete + Reverse Geocoding ─────────────
    const addrInput   = document.getElementById('input-address');
    const latInput    = document.getElementById('input-lat');
    const lngInput    = document.getElementById('input-lng');
    const addrText    = document.getElementById('selected-address-text');
    const coordsText  = document.getElementById('selected-coords-text');
    const searchInput = document.getElementById('location-search');
    const spinner     = document.getElementById('location-search-spinner');
    const dropdown    = document.getElementById('location-suggestions');

    const hasInitialCoords = latInput.value !== '' && lngInput.value !== '';
    const startLat = parseFloat(latInput.value) || 10.3157;
    const startLng = parseFloat(lngInput.value) || 123.8854;

    const map = L.map('pin-map').setView([startLat, startLng], hasInitialCoords ? 16 : 12);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);
    const marker = L.marker([startLat, startLng], { draggable: true }).addTo(map);

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    function updateSelectedLocation(lat, lng, formattedAddress, zoomLevel) {
        latInput.value = Number(lat).toFixed(6);
        lngInput.value = Number(lng).toFixed(6);
        marker.setLatLng([lat, lng]);
        map.setView([lat, lng], zoomLevel || Math.max(map.getZoom(), 16));
        coordsText.textContent = `${Number(lat).toFixed(5)}, ${Number(lng).toFixed(5)}`;
        if (formattedAddress !== undefined) {
            addrInput.value = formattedAddress;
            addrText.textContent = formattedAddress || 'Coordinates selected — address unavailable.';
        }
        markDirty();
    }

    async function reverseGeocode(lat, lng) {
        addrText.textContent = 'Refreshing address…';
        try {
            const res = await fetch('/cafes/geocode.php?lat=' + encodeURIComponent(lat) + '&lng=' + encodeURIComponent(lng), { cache: 'no-store' });
            const data = await res.json();
            if (data.ok && data.display_name) {
                addrInput.value = data.display_name;
                addrText.textContent = data.display_name;
            } else {
                addrInput.value = '';
                addrText.textContent = 'Coordinates updated — could not refresh street address.';
            }
        } catch (err) {
            addrInput.value = '';
            addrText.textContent = 'Coordinates updated — could not refresh street address.';
        }
    }

    marker.on('dragend', function () {
        const pos = marker.getLatLng();
        updateSelectedLocation(pos.lat, pos.lng, undefined);
        reverseGeocode(pos.lat, pos.lng);
    });

    map.on('click', function (e) {
        updateSelectedLocation(e.latlng.lat, e.latlng.lng, undefined);
        reverseGeocode(e.latlng.lat, e.latlng.lng);
    });

    // Autocomplete search (debounced)
    let debounceTimer = null;
    let searchAbort = null;

    function closeDropdown() {
        dropdown.classList.add('hidden');
        dropdown.innerHTML = '';
    }

    searchInput.addEventListener('input', function () {
        const q = searchInput.value.trim();
        clearTimeout(debounceTimer);
        if (q.length < 2) {
            closeDropdown();
            return;
        }
        debounceTimer = setTimeout(async () => {
            if (searchAbort) searchAbort.abort();
            searchAbort = new AbortController();
            spinner.classList.remove('hidden');
            try {
                const res = await fetch('/cafes/geocode.php?q=' + encodeURIComponent(q), {
                    signal: searchAbort.signal,
                    cache: 'no-store'
                });
                const data = await res.json();
                spinner.classList.add('hidden');

                if (!data.ok) {
                    dropdown.innerHTML = '<p class="px-4 py-3 text-xs text-red-500">Location service unavailable — try again or click the map.</p>';
                    dropdown.classList.remove('hidden');
                    return;
                }
                const results = data.results || [];
                if (!results.length) {
                    dropdown.innerHTML = '<p class="px-4 py-3 text-xs text-stone-400">No matching places found. Try a broader street or city.</p>';
                    dropdown.classList.remove('hidden');
                    return;
                }
                dropdown.innerHTML = results.map((r, idx) =>
                    `<button type="button" data-idx="${idx}" class="loc-suggestion flex w-full items-start gap-2.5 px-4 py-2.5 text-left hover:bg-cream transition">
                        <span class="mt-0.5 shrink-0 text-accent">&#x1F4CD;</span>
                        <span class="min-w-0 flex-1">
                            ${r.name ? `<span class="block truncate text-xs font-bold text-stone-900">${esc(r.name)}</span>` : ''}
                            <span class="block text-xs text-stone-500 line-clamp-2">${esc(r.display_name)}</span>
                        </span>
                    </button>`
                ).join('');
                dropdown.classList.remove('hidden');

                dropdown.querySelectorAll('.loc-suggestion').forEach(btn => {
                    btn.addEventListener('click', () => {
                        const r = results[parseInt(btn.dataset.idx, 10)];
                        if (!r) return;
                        searchInput.value = r.display_name;
                        closeDropdown();
                        updateSelectedLocation(r.lat, r.lng, r.display_name, 16);
                        window.higoffeToast && window.higoffeToast('Location selected. Drag the pin if you need to fine-tune.', 'success');
                    });
                });
            } catch (err) {
                spinner.classList.add('hidden');
            }
        }, 320);
    });

    document.addEventListener('click', e => {
        if (!dropdown.contains(e.target) && e.target !== searchInput) {
            closeDropdown();
        }
    });

    // Current location button
    document.getElementById('btn-use-location')?.addEventListener('click', function () {
        const btn = this;
        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.textContent = 'Detecting…';
        window.higoffeGetLocation(function (lat, lng) {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
            const latNum = parseFloat(lat);
            const lngNum = parseFloat(lng);
            if (Number.isNaN(latNum) || Number.isNaN(lngNum)) {
                window.higoffeToast && window.higoffeToast('Could not detect your current location.', 'error');
                return;
            }
            updateSelectedLocation(latNum, lngNum, undefined, 16);
            reverseGeocode(latNum, lngNum);
            window.higoffeToast && window.higoffeToast('Current location pinned.', 'success');
        });
    });
})();
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
