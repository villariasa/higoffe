    </main>
</div><!-- /content column -->
</div><!-- /shell -->
<?php if (empty($hide_bottom_nav)) require_once __DIR__ . '/bottom_nav.php'; ?>
<?php if ($is_app_user) require_once __DIR__ . '/mini_messenger.php'; ?>
<?php if ($is_app_user): ?>
    <script>
    // Main "shell" tour — the app-wide orientation walkthrough. Fires once
    // ever per account (localStorage-gated in tour.js) on whichever page
    // the user happens to land on first, since this runs from the one
    // footer every app page shares.
    //
    // tour.js is loaded with `defer`, so it only runs AFTER the whole page
    // has finished parsing — this script tag (plain, inline, in the body)
    // would otherwise execute first and crash on window.HigoffeTour being
    // undefined. Deferring the call itself to DOMContentLoaded (which
    // always fires after every deferred script has run) fixes that.
    function higoffeRunShellTour() {
        if (!window.HigoffeTour) return;
        var role = <?= json_encode($current_role) ?>;
        var steps = [
            { selector: '[data-tour="nav-home"]', title: 'Home', description: role === 'seller' ? "This is your seller dashboard — new inquiries, active chats, and today's stats." : 'Your feed — posts from cafés and people you follow.' }
        ];
        if (role === 'customer') {
            steps.push({ selector: '[data-tour="nav-explore"]', title: 'Explore cafés', description: 'Discover nearby cafés and browse menus.' });
        } else {
            steps.push({ selector: '[data-tour="nav-feed"]', title: 'Social feed', description: 'See what customers and other cafés are posting.' });
        }
        steps.push({ selector: '[data-tour="nav-post"]', title: 'Share a post', description: 'Post a photo — tag a café or a menu item, or check in.' });
        if (role === 'customer') {
            steps.push({ selector: '[data-tour="nav-inbox"]', title: 'Inbox', description: 'Chat with cafés here once you message one.' });
        } else {
            steps.push({ selector: '[data-tour="nav-menu"]', title: 'Menu', description: 'Add products, sizes and add-ons customers can order.' });
        }
        steps.push({ selector: '[data-tour="nav-orders"]', title: 'Orders', description: role === 'seller' ? 'Track every order from Pending to Completed.' : 'Your order history and live order tracking.' });
        steps.push({ selector: '.location-chip', title: 'Set your location', description: 'Share your location to sort cafés by real distance.' });
        steps.push({ selector: '[data-tour="notif-bell"]', title: 'Notifications', description: 'Likes, comments, reviews and new chats show up here.' });
        steps.push({ selector: '[data-tour="nav-profile"]', title: 'Profile', description: 'Your profile, bio, and app settings — including restarting this tour.' });

        window.HigoffeTour.run('shell', steps);
    }
    document.addEventListener('DOMContentLoaded', higoffeRunShellTour);
    document.addEventListener('turbo:load', higoffeRunShellTour);
    </script>
<?php endif; ?>
<script>
// Global Sip video autoplay: plays the single .sip-video centered in the
// main viewport area when scrolled into view, pauses all others.
(function () {
    if (window.__higoffeSipAutoplayInit) return;
    window.__higoffeSipAutoplayInit = true;

    let rafId = 0;

    function bindVideo(v) {
        if (v.dataset.sipBound === '1') return;
        v.dataset.sipBound = '1';
        v.addEventListener('pause', function () {
            if (!v._autoPausing) v.dataset.userPaused = '1';
        });
        v.addEventListener('play', function () {
            delete v.dataset.userPaused;
        });
    }

    function autoPause(v) {
        if (v.paused) return;
        v._autoPausing = true;
        v.pause();
        v._autoPausing = false;
    }

    function syncSipPlayback() {
        rafId = 0;
        const videos = document.querySelectorAll('.sip-video');
        if (!videos.length) return;

        const viewer = document.getElementById('higoffe-post-viewer');
        if (viewer && !viewer.classList.contains('hidden')) {
            videos.forEach(autoPause);
            return;
        }

        const vh = window.innerHeight || document.documentElement.clientHeight;
        const vc = vh / 2;
        let best = null;
        let bestDist = Infinity;

        videos.forEach(function (v) {
            bindVideo(v);
            if (!v.isConnected || v.offsetParent === null) {
                autoPause(v);
                return;
            }
            const rect = v.getBoundingClientRect();
            const visH = Math.max(0, Math.min(rect.bottom, vh) - Math.max(rect.top, 0));
            const ratio = rect.height > 0 ? visH / rect.height : 0;

            if (ratio < 0.5 || rect.bottom < vc || rect.top > vc) {
                autoPause(v);
                delete v.dataset.userPaused;
                return;
            }

            const center = (rect.top + rect.bottom) / 2;
            const dist = Math.abs(center - vc);
            if (dist < bestDist) {
                bestDist = dist;
                best = v;
            }
        });

        videos.forEach(function (v) {
            if (v === best) {
                if (v.paused && v.dataset.userPaused !== '1') {
                    const p = v.play();
                    if (p && typeof p.catch === 'function') p.catch(function () {});
                }
            } else {
                autoPause(v);
            }
        });
    }

    function scheduleSync() {
        if (rafId) return;
        rafId = window.requestAnimationFrame(syncSipPlayback);
    }

    window.addEventListener('scroll', scheduleSync, { passive: true });
    window.addEventListener('resize', scheduleSync, { passive: true });
    document.addEventListener('DOMContentLoaded', scheduleSync);
    document.addEventListener('turbo:load', scheduleSync);

    document.addEventListener('click', function (e) {
        if (e.target.closest('#higoffe-post-viewer')) return;
        const muteBtn = e.target.closest('.sip-mute-btn');
        if (muteBtn) {
            const wrap = muteBtn.closest('.sip-media-wrap');
            const video = wrap ? wrap.querySelector('.sip-video') : null;
            if (!video) return;
            video.muted = !video.muted;
            const mutedIcon = muteBtn.querySelector('.sip-icon-muted');
            const unmutedIcon = muteBtn.querySelector('.sip-icon-unmuted');
            if (mutedIcon) mutedIcon.classList.toggle('hidden', !video.muted);
            if (unmutedIcon) unmutedIcon.classList.toggle('hidden', video.muted);
            if (video.paused) {
                const p = video.play();
                if (p && typeof p.catch === 'function') p.catch(function () {});
            }
            return;
        }
        const video = e.target.closest('.sip-video');
        if (video && !video.closest('.feed-post-card')) {
            if (video.paused) {
                const p = video.play();
                if (p && typeof p.catch === 'function') p.catch(function () {});
            } else {
                video.pause();
            }
        }
    });

    if ('MutationObserver' in window) {
        new MutationObserver(scheduleSync).observe(document.documentElement, {
            childList: true,
            subtree: true
        });
    }
})();
</script>
<script src="/includes/post_viewer.js" defer></script>
</body>
</html>
