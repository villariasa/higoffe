<?php
// Reusable Higoffe Composer ("Moments + Sips + Daily Brew")
// Expects in scope: $all_cafes, $own_cafe, $post_as_cafe, $tag_product, $tag_product_id, $upload_auth, $sip_upload_auth.
// Optional: $composer_is_modal (bool).
$composer_is_modal = $composer_is_modal ?? false;
$brew_prompts = [
    ['label' => 'Morning Brew', 'icon' => 'sun'],
    ['label' => 'Study Spot',   'icon' => 'academic-cap'],
    ['label' => 'New Drop',     'icon' => 'sparkles'],
    ['label' => 'Matcha Mood',  'icon' => 'beaker'],
    ['label' => 'Hidden Gem',   'icon' => 'map-pin'],
];
?>
<form method="post" action="/feed/create_post.php" class="higoffe-composer-form space-y-3.5" data-ajax="<?= $composer_is_modal ? '1' : '0' ?>">
    <input type="hidden" name="post_type" value="moment" class="composer-post-type">
    <input type="hidden" name="brew_tag" value="" class="composer-brew-tag">

    <!-- Format Switcher: Moment vs Sip (15s Video) -->
    <div class="flex items-center gap-2 rounded-2xl border border-line bg-surface2 p-1">
        <button type="button" class="composer-type-btn flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-accent py-2 text-xs font-extrabold text-white transition" data-type="moment">
            <?php icon('photo', 'w-4 h-4'); ?>
            <span>Moment <span class="font-normal opacity-85">(Photos)</span></span>
        </button>
        <button type="button" class="composer-type-btn flex flex-1 items-center justify-center gap-1.5 rounded-xl py-2 text-xs font-extrabold text-muted transition hover:text-ink" data-type="sip">
            <?php icon('video-camera', 'w-4 h-4'); ?>
            <span>Sip <span class="font-normal opacity-85">(15s Video)</span></span>
        </button>
    </div>

    <!-- Daily Brew Prompt Chips -->
    <div>
        <p class="mb-1.5 text-[11px] font-bold uppercase tracking-wider text-muted">Daily Brew (optional)</p>
        <div class="no-scrollbar flex gap-1.5 overflow-x-auto pb-0.5">
            <?php foreach ($brew_prompts as $bp): ?>
                <button type="button"
                        class="brew-chip inline-flex shrink-0 items-center gap-1.5 rounded-full border border-line bg-surface px-3 py-1 text-[11px] font-bold text-muted transition hover:border-accent hover:text-ink"
                        data-brew="<?= htmlspecialchars($bp['label'], ENT_QUOTES, 'UTF-8') ?>">
                    <?php icon($bp['icon'], 'w-3.5 h-3.5'); ?>
                    <span><?= htmlspecialchars($bp['label'], ENT_QUOTES, 'UTF-8') ?></span>
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Caption -->
    <textarea name="caption" rows="3" placeholder="Share a coffee moment, café review, or quick sip…"
              class="w-full rounded-2xl border border-line bg-surface2 p-3.5 text-sm text-ink placeholder:text-muted focus:border-accent focus:outline-none"></textarea>

    <?php if (!empty($tag_product)): ?>
        <input type="hidden" name="product_id" value="<?= (string) $tag_product['product_id'] ?>">
        <div class="flex items-center gap-2.5 rounded-2xl border border-accent/40 bg-surface2 p-3">
            <div class="h-11 w-11 shrink-0 overflow-hidden rounded-lg bg-surface">
                <?php if (!empty($tag_product['image_url'])): ?>
                    <img src="<?= htmlspecialchars($tag_product['image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-full w-full object-cover">
                <?php else: ?>
                    <div class="flex h-full w-full items-center justify-center text-muted"><?php icon('beaker', 'w-5 h-5'); ?></div>
                <?php endif; ?>
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-[10px] font-bold uppercase tracking-wide text-accent">Tagged drink</p>
                <p class="truncate text-xs font-bold text-ink"><?= htmlspecialchars($tag_product['product_name'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        </div>
    <?php endif; ?>

    <!-- Moment Photos Field -->
    <div class="composer-moment-box rounded-2xl border border-line bg-surface p-3.5">
        <label class="mb-1.5 block text-xs font-bold text-muted">Photos (up to 10, full height)</label>
        <?php render_image_upload_multi_field($upload_auth, 'image_urls'); ?>
    </div>

    <!-- Sip 15s Video Field -->
    <div class="composer-sip-box hidden rounded-2xl border border-line bg-surface p-3.5">
        <div class="sip-video-field"
             data-worker-url="<?= htmlspecialchars($sip_upload_auth['worker_url'], ENT_QUOTES, 'UTF-8') ?>"
             data-token="<?= htmlspecialchars($sip_upload_auth['token'], ENT_QUOTES, 'UTF-8') ?>"
             data-expiry="<?= (int) $sip_upload_auth['expiry'] ?>"
             data-user-id="<?= (string) $sip_upload_auth['user_id'] ?>"
             data-scope="sip"
             data-max-mb="25"
             data-max-secs="15.5">
            <input type="hidden" name="video_url" value="">
            <input type="hidden" name="video_duration" value="">

            <div class="sip-pick-label flex gap-2">
                <label class="flex flex-1 cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-line bg-surface2/60 px-3 py-5 text-center transition hover:border-accent">
                    <span class="mb-1 text-accent"><?php icon('video-camera', 'w-6 h-6'); ?></span>
                    <span class="text-xs font-extrabold text-ink">Choose video</span>
                    <span class="mt-0.5 text-[10px] text-muted">Max 15s &middot; 25 MB</span>
                    <input type="file" class="sip-video-input hidden" accept="video/mp4,video/webm,video/quicktime">
                </label>
                <button type="button" class="sip-record-btn flex flex-1 cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-line bg-surface2/60 px-3 py-5 text-center transition hover:border-accent">
                    <span class="mb-1 text-accent"><?php icon('camera', 'w-6 h-6'); ?></span>
                    <span class="text-xs font-extrabold text-ink">Record 15s Sip</span>
                    <span class="mt-0.5 text-[10px] text-muted">Auto-stops at 15s</span>
                </button>
                <input type="file" class="sip-camera-input hidden" accept="video/*" capture="environment">
            </div>

            <div class="sip-preview-box relative hidden overflow-hidden rounded-2xl bg-black">
                <video class="sip-preview-video max-h-72 w-full object-contain" controls playsinline loop muted></video>
                <span class="sip-dur-badge absolute left-2.5 top-2.5 rounded-full bg-black/70 px-2.5 py-0.5 text-[10px] font-extrabold text-white"></span>
                <button type="button" class="sip-remove-btn absolute right-2.5 top-2.5 rounded-full bg-black/70 px-2.5 py-1 text-xs font-bold text-white hover:bg-red-600">&times; Remove</button>
            </div>
            <p class="sip-upload-status mt-2 text-xs font-semibold text-accent empty:hidden"></p>
        </div>
    </div>

    <!-- Café Check-in & Visibility -->
    <div class="space-y-2.5 rounded-2xl border border-line bg-surface p-3.5">
        <div>
            <label class="mb-1 flex items-center gap-1 text-xs font-bold text-muted">
                <?php icon('map-pin', 'w-3.5 h-3.5 text-accent'); ?> Check in at a café (optional)
            </label>
            <select name="tagged_cafe_id" class="w-full rounded-xl border border-line bg-surface2 p-2.5 text-xs text-ink focus:border-accent focus:outline-none">
                <option value="">-- No check-in --</option>
                <?php foreach ($all_cafes as $c): ?>
                    <option value="<?= (string) $c['cafe_id'] ?>" <?= ($tag_product && (string) $tag_product['cafe_id'] === (string) $c['cafe_id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['cafe_name'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="flex gap-2">
            <label class="flex flex-1 cursor-pointer items-center gap-2 rounded-xl border border-line bg-surface2 p-2 text-xs font-semibold text-ink">
                <input type="radio" name="visibility" value="public" checked class="accent-accent"> Public feed
            </label>
            <label class="flex flex-1 cursor-pointer items-center gap-2 rounded-xl border border-line bg-surface2 p-2 text-xs font-semibold text-ink">
                <input type="radio" name="visibility" value="cafe_only" class="accent-accent"> Café page only
            </label>
        </div>

        <?php if ($own_cafe !== null): ?>
            <label class="flex items-center gap-2 text-xs font-semibold text-ink">
                <input type="checkbox" name="post_as_cafe" <?= $post_as_cafe ? 'checked' : '' ?> class="accent-accent">
                Post as <span class="font-bold text-accent"><?= htmlspecialchars($own_cafe['cafe_name'], ENT_QUOTES, 'UTF-8') ?></span>
            </label>
        <?php endif; ?>
    </div>

    <button type="submit" class="composer-submit-btn w-full rounded-xl bg-accent py-3 text-sm font-extrabold text-white shadow-sm transition hover:opacity-95 disabled:opacity-50">
        Share Moment
    </button>
</form>

<script>
(function () {
    document.querySelectorAll('.higoffe-composer-form').forEach(function (form) {
        if (form.dataset.bound === '1') return;
        form.dataset.bound = '1';

        const typeInput   = form.querySelector('.composer-post-type');
        const brewInput   = form.querySelector('.composer-brew-tag');
        const momentBox   = form.querySelector('.composer-moment-box');
        const sipBox      = form.querySelector('.composer-sip-box');
        const submitBtn   = form.querySelector('.composer-submit-btn');

        form.querySelectorAll('.composer-type-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const t = btn.dataset.type === 'sip' ? 'sip' : 'moment';
                typeInput.value = t;
                form.querySelectorAll('.composer-type-btn').forEach(function (b) {
                    const on = b.dataset.type === t;
                    b.className = 'composer-type-btn flex flex-1 items-center justify-center gap-1.5 rounded-xl py-2 text-xs font-extrabold transition ' +
                        (on ? 'bg-accent text-white' : 'text-muted hover:text-ink');
                });
                momentBox.classList.toggle('hidden', t !== 'moment');
                sipBox.classList.toggle('hidden', t !== 'sip');
                submitBtn.textContent = t === 'sip' ? 'Share Sip' : 'Share Moment';
            });
        });

        form.querySelectorAll('.brew-chip').forEach(function (chip) {
            chip.addEventListener('click', function () {
                const val = chip.dataset.brew;
                const already = brewInput.value === val;
                brewInput.value = already ? '' : val;
                form.querySelectorAll('.brew-chip').forEach(function (c) {
                    const on = !already && c === chip;
                    c.className = 'brew-chip inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1 text-[11px] font-bold transition ' +
                        (on ? 'border-accent bg-accent text-white' : 'border-line bg-surface text-muted hover:border-accent hover:text-ink');
                });
            });
        });
    });
})();
</script>
