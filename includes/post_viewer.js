// Full-screen Instagram Reels-style vertical snap viewer for feed posts & Sips.
// Clicking any Sip video or Moment image inside a .feed-post-card opens this
// viewer at that post and lets the user scroll vertically through all posts.
(function () {
    if (window.__higoffePostViewerInit) return;
    window.__higoffePostViewerInit = true;

    let overlay = null;
    let scroller = null;
    let commentDrawer = null;
    let commentInput = null;
    let commentForm = null;
    let activePostId = 0;
    let globalMuted = true;
    let syncTimer = 0;
    let loadingMore = false;
    let seenPostIds = new Set();

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function extractPostData(card) {
        const postId = Number(card.dataset.postId || 0);
        const headerLink = card.querySelector('a[href*="/cafes/view.php"], a[href*="/profile/view.php"]');
        const authorUrl = headerLink ? headerLink.getAttribute('href') : ('/feed/post.php?id=' + postId);
        const avatarImg = card.querySelector('a img');
        const avatarSrc = avatarImg ? avatarImg.getAttribute('src') : '';
        const nameEl = card.querySelector('a p.font-bold');
        const authorName = nameEl ? nameEl.textContent.trim() : 'Higoffe';
        const captionFull = card.querySelector('.caption-full');
        const captionShort = card.querySelector('.caption-short');
        const captionPlain = !captionFull && !captionShort ? card.querySelector('.mt-2\\.5.text-sm p') : null;
        let caption = '';
        if (captionFull) {
            caption = captionFull.childNodes[0] ? captionFull.childNodes[0].textContent.trim() : captionFull.textContent.trim();
        } else if (captionPlain) {
            caption = captionPlain.textContent.trim();
        }

        const sipVideo = card.querySelector('.sip-video');
        const videoSrc = sipVideo ? sipVideo.getAttribute('src') : '';
        const imgs = Array.from(card.querySelectorAll('.lightbox-img')).map(i => i.getAttribute('src')).filter(Boolean);

        const likeBtn = card.querySelector('.like-btn');
        const likeCount = Number(likeBtn?.querySelector('.like-count')?.textContent || 0);
        const liked = likeBtn ? !likeBtn.querySelector('.heart-solid')?.classList.contains('hidden') : false;

        const commentCount = Number(card.querySelector('.comment-toggle .comment-count')?.textContent || 0);
        const saveBtn = card.querySelector('.save-btn');
        const saved = saveBtn ? !saveBtn.querySelector('.bookmark-solid')?.classList.contains('hidden') : false;

        return {
            postId, authorUrl, avatarSrc, authorName, caption,
            videoSrc, imgs, likeCount, liked, commentCount, saved, card
        };
    }

    function buildOverlay() {
        overlay = document.createElement('div');
        overlay.id = 'higoffe-post-viewer';
        overlay.className = 'fixed inset-0 z-[120] hidden flex-col bg-black text-white select-none';
        overlay.innerHTML =
            '<div class="pointer-events-none fixed inset-x-0 top-0 z-30 flex items-center justify-between bg-gradient-to-b from-black/75 via-black/30 to-transparent px-3 py-3">' +
            '  <button type="button" id="pv-close-btn" aria-label="Back" class="pointer-events-auto flex h-10 w-10 items-center justify-center rounded-full bg-black/35 text-white backdrop-blur-sm hover:bg-black/60">' +
            '    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg>' +
            '  </button>' +
            '  <span class="text-sm font-extrabold tracking-wide drop-shadow">Sips &amp; Moments</span>' +
            '  <button type="button" id="pv-mute-btn" aria-label="Toggle sound" class="pointer-events-auto flex h-10 w-10 items-center justify-center rounded-full bg-black/35 text-white backdrop-blur-sm hover:bg-black/60">' +
            '    <svg id="pv-icon-muted" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17.25 9.75 19.5 12m0 0 2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25m-10.5-6 4.72-4.72a.75.75 0 0 1 1.28.53v15.88a.75.75 0 0 1-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.009 9.009 0 0 1 2.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75Z"/></svg>' +
            '    <svg id="pv-icon-unmuted" class="hidden h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.114 5.636a9 9 0 0 1 0 12.728M16.463 8.288a5.25 5.25 0 0 1 0 7.424M6.75 8.25l4.72-4.72a.75.75 0 0 1 1.28.53v15.88a.75.75 0 0 1-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.009 9.009 0 0 1 2.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75Z"/></svg>' +
            '  </button>' +
            '</div>' +
            '<div id="pv-scroller" class="no-scrollbar flex-1 snap-y snap-mandatory overflow-y-auto overscroll-contain"></div>' +
            '<div id="pv-comment-drawer" class="fixed inset-x-0 bottom-16 z-40 hidden max-h-[48dvh] flex-col rounded-t-3xl border-t border-white/15 bg-neutral-900/95 backdrop-blur-md">' +
            '  <div class="flex items-center justify-between border-b border-white/10 px-4 py-2.5">' +
            '    <span class="text-xs font-extrabold">Comments</span>' +
            '    <button type="button" id="pv-drawer-close" class="text-xs font-bold text-white/70 hover:text-white">Close</button>' +
            '  </div>' +
            '  <div id="pv-drawer-list" class="flex-1 space-y-2.5 overflow-y-auto p-4 text-xs"></div>' +
            '</div>' +
            '<form id="pv-comment-form" class="fixed inset-x-0 bottom-0 z-30 flex items-center gap-2 bg-gradient-to-t from-black via-black/85 to-transparent px-3 pb-3.5 pt-3">' +
            '  <input type="text" id="pv-comment-input" placeholder="Add comment..." class="min-w-0 flex-1 rounded-full border border-white/20 bg-white/10 px-4 py-2.5 text-xs text-white placeholder:text-white/60 focus:border-white/50 focus:outline-none">' +
            '  <button type="submit" class="rounded-full bg-accent px-4 py-2 text-xs font-bold text-white hover:opacity-90">Post</button>' +
            '</form>';

        document.body.appendChild(overlay);
        scroller = overlay.querySelector('#pv-scroller');
        commentDrawer = overlay.querySelector('#pv-comment-drawer');
        commentInput = overlay.querySelector('#pv-comment-input');
        commentForm = overlay.querySelector('#pv-comment-form');

        overlay.querySelector('#pv-close-btn').addEventListener('click', closeViewer);
        overlay.querySelector('#pv-drawer-close').addEventListener('click', function () {
            commentDrawer.classList.add('hidden');
            commentDrawer.classList.remove('flex');
        });
        overlay.querySelector('#pv-mute-btn').addEventListener('click', function () {
            globalMuted = !globalMuted;
            syncMuteUI();
            scroller.querySelectorAll('video').forEach(v => { v.muted = globalMuted; });
        });

        scroller.addEventListener('scroll', function () {
            clearTimeout(syncTimer);
            syncTimer = setTimeout(syncActiveSlide, 60);
        }, { passive: true });

        overlay.addEventListener('click', function (e) {
            const slide = e.target.closest('.pv-slide');
            if (!slide) return;
            const pid = Number(slide.dataset.postId || 0);

            if (e.target.closest('.pv-like-btn')) {
                toggleLike(pid, slide);
                return;
            }
            if (e.target.closest('.pv-save-btn')) {
                toggleSave(pid, slide);
                return;
            }
            if (e.target.closest('.pv-comment-btn')) {
                openCommentsFor(pid);
                return;
            }
            if (e.target.closest('.pv-share-btn')) {
                const url = window.location.origin + '/feed/post.php?id=' + pid;
                if (navigator.share) {
                    navigator.share({ url }).catch(() => {});
                } else if (navigator.clipboard) {
                    navigator.clipboard.writeText(url).then(() => {
                        window.higoffeToast && window.higoffeToast('Post link copied!', 'info');
                    });
                }
                return;
            }
            if (e.target.closest('.pv-caption')) {
                e.target.closest('.pv-caption').classList.toggle('line-clamp-2');
                return;
            }
            const vid = e.target.closest('.pv-video');
            if (vid) {
                if (vid.paused) vid.play().catch(() => {});
                else vid.pause();
            }
        });

        commentForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            const text = commentInput.value.trim();
            if (!text || !activePostId) return;
            const btn = commentForm.querySelector('button[type="submit"]');
            if (btn) btn.disabled = true;
            try {
                const res = await fetch('/feed/comment.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'post_id=' + encodeURIComponent(activePostId) + '&comment_text=' + encodeURIComponent(text)
                });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error('Comment failed');
                commentInput.value = '';
                const slide = scroller.querySelector('.pv-slide[data-post-id="' + activePostId + '"]');
                if (slide) {
                    const cntEl = slide.querySelector('.pv-comment-count');
                    if (cntEl) cntEl.textContent = String((Number(cntEl.textContent) || 0) + 1);
                }
                const card = document.querySelector('.feed-post-card[data-post-id="' + activePostId + '"]');
                if (card) {
                    const cardCnt = card.querySelector('.comment-toggle .comment-count');
                    if (cardCnt) cardCnt.textContent = String((Number(cardCnt.textContent) || 0) + 1);
                    const cardList = card.querySelector('.comment-list');
                    if (cardList) {
                        const row = document.createElement('div');
                        row.className = 'flex items-start gap-2';
                        row.innerHTML = `<div class="w-6 h-6 shrink-0 rounded-full bg-accent/15 flex items-center justify-center text-[11px] font-bold text-accent">${esc((data.commenter_name || '?').charAt(0).toUpperCase())}</div><p class="rounded-xl bg-surface2 px-3 py-1.5 text-xs text-ink"><span class="font-bold">${esc(data.commenter_name || 'You')} </span>${esc(text)}</p>`;
                        cardList.appendChild(row);
                    }
                }
                if (!commentDrawer.classList.contains('hidden')) openCommentsFor(activePostId);
                window.higoffeToast && window.higoffeToast('Comment posted', 'success');
            } catch (err) {
                window.higoffeToast && window.higoffeToast('Could not post comment.', 'error');
            } finally {
                if (btn) btn.disabled = false;
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && overlay && !overlay.classList.contains('hidden')) {
                closeViewer();
            }
        });
    }

    function syncMuteUI() {
        if (!overlay) return;
        overlay.querySelector('#pv-icon-muted')?.classList.toggle('hidden', !globalMuted);
        overlay.querySelector('#pv-icon-unmuted')?.classList.toggle('hidden', globalMuted);
    }

    function openCommentsFor(postId) {
        const card = document.querySelector('.feed-post-card[data-post-id="' + postId + '"]');
        const listEl = overlay.querySelector('#pv-drawer-list');
        if (!card || !listEl) return;
        const rows = Array.from(card.querySelectorAll('.comment-list > div'));
        if (!rows.length) {
            listEl.innerHTML = '<p class="py-4 text-center text-white/60">No comments yet. Be the first!</p>';
        } else {
            listEl.innerHTML = rows.map(r => '<div class="rounded-xl bg-white/10 px-3 py-2 text-white/90">' + esc(r.textContent.trim()) + '</div>').join('');
        }
        commentDrawer.classList.remove('hidden');
        commentDrawer.classList.add('flex');
        commentInput.focus();
    }

    async function toggleLike(postId, slide) {
        const btn = slide.querySelector('.pv-like-btn');
        const cntEl = slide.querySelector('.pv-like-count');
        const svg = btn.querySelector('svg');
        const wasLiked = btn.dataset.liked === '1';
        const prev = Number(cntEl.textContent || 0);
        const apply = (liked, count) => {
            btn.dataset.liked = liked ? '1' : '0';
            cntEl.textContent = String(count);
            svg.classList.toggle('text-rose-500', liked);
            svg.setAttribute('fill', liked ? 'currentColor' : 'none');
            const cardBtn = document.querySelector('.feed-post-card[data-post-id="' + postId + '"] .like-btn');
            if (cardBtn) {
                cardBtn.querySelector('.like-count').textContent = String(count);
                cardBtn.classList.toggle('text-accent', liked);
                cardBtn.classList.toggle('text-muted', !liked);
                cardBtn.querySelector('.heart-outline')?.classList.toggle('hidden', liked);
                cardBtn.querySelector('.heart-solid')?.classList.toggle('hidden', !liked);
            }
        };
        apply(!wasLiked, wasLiked ? Math.max(0, prev - 1) : prev + 1);
        try {
            const res = await fetch('/feed/like.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'post_id=' + encodeURIComponent(postId)
            });
            const data = await res.json();
            if (!res.ok) throw new Error();
            apply(Boolean(data.liked), Number(data.like_count || 0));
        } catch (e) {
            apply(wasLiked, prev);
        }
    }

    async function toggleSave(postId, slide) {
        const btn = slide.querySelector('.pv-save-btn');
        const svg = btn.querySelector('svg');
        const wasSaved = btn.dataset.saved === '1';
        const apply = (saved) => {
            btn.dataset.saved = saved ? '1' : '0';
            svg.classList.toggle('text-amber-400', saved);
            svg.setAttribute('fill', saved ? 'currentColor' : 'none');
            const cardBtn = document.querySelector('.feed-post-card[data-post-id="' + postId + '"] .save-btn');
            if (cardBtn) {
                cardBtn.classList.toggle('text-accent', saved);
                cardBtn.classList.toggle('text-muted', !saved);
                cardBtn.querySelector('.bookmark-outline')?.classList.toggle('hidden', saved);
                cardBtn.querySelector('.bookmark-solid')?.classList.toggle('hidden', !saved);
            }
        };
        apply(!wasSaved);
        try {
            const res = await fetch('/feed/save.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'post_id=' + encodeURIComponent(postId)
            });
            const data = await res.json();
            if (!res.ok) throw new Error();
            apply(Boolean(data.saved));
        } catch (e) {
            apply(wasSaved);
        }
    }

    async function maybeLoadMore() {
        if (loadingMore || typeof window.higoffeLoadMoreFeed !== 'function') return;
        const loadBtn = document.getElementById('feed-load-more-btn');
        if (loadBtn && loadBtn.textContent.trim() === 'No more posts') return;
        loadingMore = true;
        try {
            await window.higoffeLoadMoreFeed();
            document.querySelectorAll('.feed-post-card').forEach(card => {
                const pid = Number(card.dataset.postId || 0);
                if (!pid || seenPostIds.has(pid)) return;
                seenPostIds.add(pid);
                scroller.appendChild(buildSlide(extractPostData(card)));
            });
        } finally {
            loadingMore = false;
        }
    }

    function syncActiveSlide() {
        if (!scroller) return;
        const vh = scroller.clientHeight || window.innerHeight;
        const idx = Math.round(scroller.scrollTop / vh);
        const slides = scroller.querySelectorAll('.pv-slide');
        slides.forEach((s, i) => {
            const v = s.querySelector('.pv-video');
            if (i === idx) {
                activePostId = Number(s.dataset.postId || 0);
                if (v) {
                    v.muted = globalMuted;
                    v.play().catch(() => {});
                }
            } else if (v && !v.paused) {
                v.pause();
            }
        });
        if (slides.length > 0 && idx >= slides.length - 3) {
            maybeLoadMore();
        }
    }

    function buildSlide(p) {
        let mediaHtml = '';
        if (p.videoSrc) {
            mediaHtml = `<video src="${esc(p.videoSrc)}" playsinline loop ${globalMuted ? 'muted' : ''} preload="metadata" class="pv-video max-h-full w-full object-contain"></video>`;
        } else if (p.imgs.length === 1) {
            mediaHtml = `<img src="${esc(p.imgs[0])}" alt="" class="max-h-full w-full object-contain">`;
        } else if (p.imgs.length > 1) {
            mediaHtml = `<div class="no-scrollbar flex h-full w-full snap-x snap-mandatory overflow-x-auto">` +
                p.imgs.map(src => `<img src="${esc(src)}" alt="" class="h-full w-full shrink-0 snap-center object-contain">`).join('') +
                `</div>`;
        } else {
            mediaHtml = `<div class="max-w-md px-6 text-center text-base font-medium leading-relaxed text-white/90">${esc(p.caption || 'Higoffe post')}</div>`;
        }

        const avatarHtml = p.avatarSrc
            ? `<img src="${esc(p.avatarSrc)}" alt="" class="h-9 w-9 shrink-0 rounded-full object-cover ring-2 ring-white/40">`
            : `<div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white/20 text-xs font-bold">${esc(p.authorName.charAt(0).toUpperCase())}</div>`;

        const slide = document.createElement('section');
        slide.className = 'pv-slide relative flex h-[100dvh] w-full snap-start snap-always items-center justify-center overflow-hidden bg-black';
        slide.dataset.postId = String(p.postId);
        slide.innerHTML = `
            <div class="flex h-full w-full items-center justify-center">${mediaHtml}</div>
            <div class="pointer-events-none absolute inset-x-0 bottom-0 h-56 bg-gradient-to-t from-black/85 via-black/35 to-transparent"></div>
            <div class="absolute bottom-24 right-3 z-20 flex flex-col items-center gap-5">
                <button type="button" class="pv-like-btn flex flex-col items-center gap-1" data-liked="${p.liked ? '1' : '0'}">
                    <svg class="h-7 w-7 drop-shadow ${p.liked ? 'text-rose-500' : 'text-white'}" fill="${p.liked ? 'currentColor' : 'none'}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z"/></svg>
                    <span class="pv-like-count text-[11px] font-bold drop-shadow">${p.likeCount}</span>
                </button>
                <button type="button" class="pv-comment-btn flex flex-col items-center gap-1">
                    <svg class="h-7 w-7 text-white drop-shadow" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 20.25c4.97 0 9-3.694 9-8.25s-4.03-8.25-9-8.25S3 7.444 3 12c0 2.104.859 4.023 2.273 5.48.432.447.74 1.04.586 1.641a4.483 4.483 0 0 1-.923 1.785A5.969 5.969 0 0 0 6 21c1.282 0 2.47-.402 3.445-1.087.81.22 1.668.337 2.555.337Z"/></svg>
                    <span class="pv-comment-count text-[11px] font-bold drop-shadow">${p.commentCount}</span>
                </button>
                <button type="button" class="pv-share-btn flex flex-col items-center gap-1">
                    <svg class="h-7 w-7 text-white drop-shadow" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5"/></svg>
                </button>
                <button type="button" class="pv-save-btn flex flex-col items-center gap-1" data-saved="${p.saved ? '1' : '0'}">
                    <svg class="h-7 w-7 drop-shadow ${p.saved ? 'text-amber-400' : 'text-white'}" fill="${p.saved ? 'currentColor' : 'none'}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17.593 3.322c1.1.128 1.907 1.077 1.907 2.185V21L12 17.25 4.5 21V5.507c0-1.108.806-2.057 1.907-2.185a48.507 48.507 0 0 1 11.186 0Z"/></svg>
                </button>
            </div>
            <div class="absolute bottom-20 left-4 right-16 z-20 space-y-2">
                <a href="${esc(p.authorUrl)}" class="inline-flex items-center gap-2.5">
                    ${avatarHtml}
                    <span class="text-sm font-extrabold drop-shadow">${esc(p.authorName)}</span>
                </a>
                ${p.caption ? `<p class="pv-caption line-clamp-2 cursor-pointer text-xs leading-relaxed text-white/95 drop-shadow">${esc(p.caption)}</p>` : ''}
            </div>`;
        return slide;
    }

    function openAtPost(postId) {
        const cards = Array.from(document.querySelectorAll('.feed-post-card'));
        if (!cards.length) return;
        if (!overlay) buildOverlay();

        // Pause any feed background videos before entering full-screen viewer.
        document.querySelectorAll('.feed-post-card .sip-video').forEach(v => {
            if (!v.paused) v.pause();
        });

        scroller.innerHTML = '';
        seenPostIds = new Set();
        let targetIdx = 0;
        cards.forEach((card, i) => {
            const p = extractPostData(card);
            if (p.postId) seenPostIds.add(p.postId);
            if (p.postId === postId) targetIdx = i;
            scroller.appendChild(buildSlide(p));
        });

        commentDrawer.classList.add('hidden');
        commentDrawer.classList.remove('flex');
        overlay.classList.remove('hidden');
        overlay.classList.add('flex');
        document.body.style.overflow = 'hidden';
        syncMuteUI();

        requestAnimationFrame(function () {
            const vh = scroller.clientHeight || window.innerHeight;
            scroller.scrollTop = targetIdx * vh;
            syncActiveSlide();
        });
    }

    function closeViewer() {
        if (!overlay) return;
        scroller.querySelectorAll('video').forEach(v => { if (!v.paused) v.pause(); });
        overlay.classList.add('hidden');
        overlay.classList.remove('flex');
        document.body.style.overflow = '';
    }

    window.HigoffePostViewer = { openAtPost, closeViewer };

    // Capture phase so clicking a feed post's .lightbox-img opens the vertical
    // Reels/Moments viewer instead of the static single-image lightbox.
    document.addEventListener('click', function (e) {
        if (e.target.closest('#higoffe-post-viewer')) return;
        const card = e.target.closest('.feed-post-card');
        if (!card) return;
        const media = e.target.closest('.sip-video, .lightbox-img');
        if (!media) return;
        e.preventDefault();
        e.stopPropagation();
        openAtPost(Number(card.dataset.postId || 0));
    }, true);
})();
