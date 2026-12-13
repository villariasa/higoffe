// Full-screen vertical snap viewer for Higoffe Moments & Sips.
// Clicking any Sip video or Moment image inside a .feed-post-card opens this
// viewer at that post and lets the user scroll vertically through all posts.
(function () {
    if (window.__higoffePostViewerInit) return;
    window.__higoffePostViewerInit = true;

    let overlay = null;
    let scroller = null;
    let commentSheet = null;
    let sheetPreview = null;
    let sheetList = null;
    let sheetInput = null;
    let sheetForm = null;
    let quickInput = null;
    let activePostId = '';
    let globalMuted = true;
    let syncTimer = 0;
    let loadingMore = false;
    let seenPostIds = new Set();

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function syncVisualViewport() {
        if (!overlay || overlay.classList.contains('hidden')) return;
        const vv = window.visualViewport;
        const h = vv ? vv.height : window.innerHeight;
        const top = vv ? vv.offsetTop : 0;
        overlay.style.height = h + 'px';
        overlay.style.top = top + 'px';
        if (commentSheet && !commentSheet.classList.contains('hidden')) {
            commentSheet.style.height = h + 'px';
            commentSheet.style.top = top + 'px';
        }
    }

    function extractPostData(card) {
        const postId = String(card.dataset.postId || '');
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

        // Higoffe-unique metadata: Daily Brew tag + tagged café/product link
        const brewTagEl = card.querySelector('.bg-accent\\/15');
        const brewTag = brewTagEl ? brewTagEl.textContent.trim() : '';
        const productChip = card.querySelector('a[href*="/menu/view.php"]');
        const productUrl = productChip ? productChip.getAttribute('href') : '';
        const productName = productChip ? (productChip.querySelector('p.font-bold, p.font-semibold, .truncate')?.textContent.trim() || 'View item') : '';
        const productImg = productChip ? (productChip.querySelector('img')?.getAttribute('src') || '') : '';
        const productPrice = productChip ? (productChip.querySelector('p.text-muted, p:nth-of-type(2)')?.textContent.trim() || '') : '';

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
            brewTag, productUrl, productName, productImg, productPrice,
            videoSrc, imgs, likeCount, liked, commentCount, saved, card
        };
    }

    function extractCommentsFromCard(card) {
        const rows = Array.from(card.querySelectorAll('.comment-list > div'));
        return rows.map(r => {
            const img = r.querySelector('img');
            const avatar = img ? img.getAttribute('src') : '';
            const p = r.querySelector('p');
            const nameSpan = p ? p.querySelector('span.font-bold') : null;
            const author = nameSpan ? nameSpan.textContent.trim() : 'User';
            let text = '';
            if (p) {
                const clone = p.cloneNode(true);
                const firstSpan = clone.querySelector('span.font-bold');
                if (firstSpan) firstSpan.remove();
                text = clone.textContent.trim();
            }
            return { avatar, author, text };
        }).filter(c => c.text !== '');
    }

    function renderCommentRowHtml(c) {
        const avatarHtml = c.avatar
            ? `<img src="${esc(c.avatar)}" alt="" class="h-8 w-8 shrink-0 rounded-full object-cover">`
            : `<div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-white/15 text-xs font-bold text-white">${esc((c.author || '?').charAt(0).toUpperCase())}</div>`;
        return `<div class="flex items-start gap-3">
            ${avatarHtml}
            <div class="min-w-0 flex-1">
                <p class="text-xs font-bold text-white">${esc(c.author)}</p>
                <p class="mt-0.5 break-words text-[13px] leading-snug text-white/90">${esc(c.text)}</p>
            </div>
        </div>`;
    }

    function buildOverlay() {
        overlay = document.createElement('div');
        overlay.id = 'higoffe-post-viewer';
        overlay.className = 'fixed inset-0 z-[120] hidden flex-col bg-black text-white select-none overflow-hidden';
        overlay.innerHTML =
            '<div id="pv-top-bar" class="pointer-events-none absolute inset-x-0 top-0 z-30 flex items-center justify-between bg-gradient-to-b from-black/75 via-black/30 to-transparent px-3 py-3">' +
            '  <button type="button" id="pv-close-btn" aria-label="Back" class="pointer-events-auto flex h-10 w-10 items-center justify-center rounded-full bg-black/35 text-white backdrop-blur-sm hover:bg-black/60">' +
            '    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg>' +
            '  </button>' +
            '  <span class="text-sm font-extrabold tracking-wide drop-shadow">Sips &amp; Moments</span>' +
            '  <button type="button" id="pv-mute-btn" aria-label="Toggle sound" class="pointer-events-auto flex h-10 w-10 items-center justify-center rounded-full bg-black/35 text-white backdrop-blur-sm hover:bg-black/60">' +
            '    <svg id="pv-icon-muted" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17.25 9.75 19.5 12m0 0 2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25m-10.5-6 4.72-4.72a.75.75 0 0 1 1.28.53v15.88a.75.75 0 0 1-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.009 9.009 0 0 1 2.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75Z"/></svg>' +
            '    <svg id="pv-icon-unmuted" class="hidden h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.114 5.636a9 9 0 0 1 0 12.728M16.463 8.288a5.25 5.25 0 0 1 0 7.424M6.75 8.25l4.72-4.72a.75.75 0 0 1 1.28.53v15.88a.75.75 0 0 1-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.009 9.009 0 0 1 2.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75Z"/></svg>' +
            '  </button>' +
            '</div>' +
            '<div id="pv-scroller" class="no-scrollbar min-h-0 flex-1 snap-y snap-mandatory overflow-y-auto overscroll-contain"></div>' +
            '<div id="pv-main-bar" class="shrink-0 bg-black px-3 pb-3 pt-2">' +
            '  <button type="button" id="pv-open-comments-bar" class="flex w-full items-center rounded-full border border-white/15 bg-white/10 px-4 py-2.5 text-left text-xs text-white/65 hover:bg-white/15">' +
            '    Share a thought...' +
            '  </button>' +
            '</div>' +
            '<div id="pv-comment-sheet" class="fixed inset-x-0 top-0 z-40 hidden flex-col overflow-hidden bg-black">' +
            '  <div id="pv-sheet-preview" class="relative shrink-0 overflow-hidden bg-black px-3 py-2" style="max-height:26%;"></div>' +
            '  <div class="flex min-h-0 flex-1 flex-col rounded-t-3xl border-t border-white/10 bg-neutral-900">' +
            '    <div class="flex shrink-0 flex-col items-center pt-2">' +
            '      <span class="h-1 w-10 rounded-full bg-white/25"></span>' +
            '      <div class="flex w-full items-center justify-between px-4 py-2">' +
            '        <span class="text-sm font-extrabold text-white">Comments</span>' +
            '        <button type="button" id="pv-sheet-close" aria-label="Close comments" class="flex h-7 w-7 items-center justify-center rounded-full bg-white/10 text-sm text-white/80 hover:bg-white/20">&times;</button>' +
            '      </div>' +
            '    </div>' +
            '    <div id="pv-sheet-list" class="min-h-0 flex-1 space-y-3.5 overflow-y-auto border-t border-white/10 px-4 py-3"></div>' +
            '    <div class="no-scrollbar flex shrink-0 items-center gap-1.5 overflow-x-auto border-t border-white/10 bg-neutral-900 px-3 py-2">' +
            '      <button type="button" class="pv-quick-chip shrink-0 rounded-full border border-white/15 bg-white/5 px-3 py-1 text-[11px] font-semibold text-white/85 hover:bg-white/15" data-text="Looks delicious!">Looks delicious!</button>' +
            '      <button type="button" class="pv-quick-chip shrink-0 rounded-full border border-white/15 bg-white/5 px-3 py-1 text-[11px] font-semibold text-white/85 hover:bg-white/15" data-text="Must try this!">Must try!</button>' +
            '      <button type="button" class="pv-quick-chip shrink-0 rounded-full border border-white/15 bg-white/5 px-3 py-1 text-[11px] font-semibold text-white/85 hover:bg-white/15" data-text="Where is this café?">Where is this?</button>' +
            '      <button type="button" class="pv-quick-chip shrink-0 rounded-full border border-white/15 bg-white/5 px-3 py-1 text-[11px] font-semibold text-white/85 hover:bg-white/15" data-text="Great brew!">Great brew!</button>' +
            '    </div>' +
            '    <form id="pv-sheet-form" class="flex shrink-0 items-center gap-2 bg-neutral-950 px-3 py-2.5">' +
            '      <input type="text" id="pv-sheet-input" placeholder="Share a thought..." class="min-w-0 flex-1 rounded-full border border-white/15 bg-white/10 px-4 py-2 text-xs text-white placeholder:text-white/55 focus:border-white/40 focus:outline-none">' +
            '      <button type="submit" class="rounded-full bg-accent px-4 py-2 text-xs font-bold text-white hover:opacity-90">Post</button>' +
            '    </form>' +
            '  </div>' +
            '</div>';

        document.body.appendChild(overlay);
        scroller = overlay.querySelector('#pv-scroller');
        commentSheet = overlay.querySelector('#pv-comment-sheet');
        sheetPreview = overlay.querySelector('#pv-sheet-preview');
        sheetList = overlay.querySelector('#pv-sheet-list');
        sheetInput = overlay.querySelector('#pv-sheet-input');
        sheetForm = overlay.querySelector('#pv-sheet-form');
        quickInput = overlay.querySelector('#pv-open-comments-bar');

        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', syncVisualViewport);
            window.visualViewport.addEventListener('scroll', syncVisualViewport);
        }
        window.addEventListener('resize', syncVisualViewport);

        overlay.querySelector('#pv-close-btn').addEventListener('click', closeViewer);
        overlay.querySelector('#pv-sheet-close').addEventListener('click', closeCommentsSheet);
        quickInput.addEventListener('click', () => {
            if (activePostId) openCommentsFor(activePostId);
        });

        overlay.querySelector('#pv-mute-btn').addEventListener('click', function () {
            globalMuted = !globalMuted;
            syncMuteUI();
            overlay.querySelectorAll('video').forEach(v => { v.muted = globalMuted; });
        });

        commentSheet.addEventListener('click', function (e) {
            const chip = e.target.closest('.pv-quick-chip');
            if (chip) {
                sheetInput.value = (sheetInput.value ? sheetInput.value + ' ' : '') + chip.dataset.text;
                sheetInput.focus();
                return;
            }
            if (e.target.closest('#pv-sheet-preview-close')) {
                closeCommentsSheet();
            }
        });

        scroller.addEventListener('scroll', function () {
            const vh = scroller.clientHeight || window.innerHeight;
            const idx = Math.round(scroller.scrollTop / vh);
            scroller.querySelectorAll('.pv-slide').forEach((s, i) => {
                if (i !== idx) {
                    const v = s.querySelector('.pv-video');
                    if (v && !v.paused) v.pause();
                }
            });
            clearTimeout(syncTimer);
            syncTimer = setTimeout(syncActiveSlide, 60);
        }, { passive: true });

        overlay.addEventListener('click', function (e) {
            const slide = e.target.closest('.pv-slide');
            if (!slide) return;
            const pid = String(slide.dataset.postId || '');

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
            const prevBtn = e.target.closest('.pv-carousel-prev');
            const nextBtn = e.target.closest('.pv-carousel-next');
            if (prevBtn || nextBtn) {
                const car = (prevBtn || nextBtn).closest('.pv-carousel');
                const track = car?.querySelector('.pv-carousel-track');
                if (track) {
                    const step = track.clientWidth || window.innerWidth;
                    track.scrollBy({ left: prevBtn ? -step : step, behavior: 'smooth' });
                }
                return;
            }
            const vid = e.target.closest('.pv-video');
            if (vid) {
                if (vid.paused) vid.play().catch(() => {});
                else vid.pause();
            }
        });

        sheetForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            const text = sheetInput.value.trim();
            if (!text || !activePostId) return;
            const btn = sheetForm.querySelector('button[type="submit"]');
            if (btn) btn.disabled = true;
            try {
                const res = await fetch('/feed/comment.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'post_id=' + encodeURIComponent(activePostId) + '&comment_text=' + encodeURIComponent(text)
                });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error('Comment failed');
                sheetInput.value = '';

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
                        const avatarPart = data.commenter_avatar_url
                            ? `<img src="${esc(data.commenter_avatar_url)}" loading="lazy" decoding="async" class="w-6 h-6 shrink-0 rounded-full object-cover">`
                            : `<div class="w-6 h-6 shrink-0 rounded-full bg-accent/15 flex items-center justify-center text-[11px] font-bold text-accent">${esc((data.commenter_name || '?').charAt(0).toUpperCase())}</div>`;
                        row.innerHTML = `${avatarPart}<p class="rounded-xl bg-surface2 px-3 py-1.5 text-xs text-ink"><span class="font-bold">${esc(data.commenter_name || 'You')}</span> ${esc(text)}</p>`;
                        cardList.appendChild(row);
                    }
                }

                const emptyMsg = sheetList.querySelector('.pv-empty-comments');
                if (emptyMsg) emptyMsg.remove();
                sheetList.insertAdjacentHTML('beforeend', renderCommentRowHtml({
                    avatar: data.commenter_avatar_url || '',
                    author: data.commenter_name || 'You',
                    text: text
                }));
                sheetList.scrollTop = sheetList.scrollHeight;
            } catch (err) {
                window.higoffeToast && window.higoffeToast('Could not post comment.', 'error');
            } finally {
                if (btn) btn.disabled = false;
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape' || !overlay || overlay.classList.contains('hidden')) return;
            if (!commentSheet.classList.contains('hidden')) {
                closeCommentsSheet();
            } else {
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
        if (!card) return;
        const p = extractPostData(card);

        let previewMedia = '';
        if (p.videoSrc) {
            previewMedia = `<video src="${esc(p.videoSrc)}" playsinline loop autoplay ${globalMuted ? 'muted' : ''} class="mx-auto h-full max-h-36 w-full rounded-2xl bg-neutral-950 object-contain"></video>`;
        } else if (p.imgs.length) {
            previewMedia = `<img src="${esc(p.imgs[0])}" alt="" class="mx-auto h-full max-h-36 w-full rounded-2xl bg-neutral-950 object-contain">`;
        } else {
            previewMedia = `<div class="rounded-2xl bg-neutral-900 px-4 py-3 text-center text-xs text-white/85">${esc(p.caption || p.authorName)}</div>`;
        }
        sheetPreview.innerHTML = previewMedia +
            `<button type="button" id="pv-sheet-preview-close" aria-label="Back to post" class="absolute left-5 top-3.5 flex h-8 w-8 items-center justify-center rounded-full bg-black/55 text-white backdrop-blur-sm hover:bg-black/80">` +
            `  <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg>` +
            `</button>`;

        scroller.querySelectorAll('video').forEach(v => { if (!v.paused) v.pause(); });

        const comments = extractCommentsFromCard(card);
        if (!comments.length) {
            sheetList.innerHTML = '<p class="pv-empty-comments py-6 text-center text-xs text-white/50">No comments yet. Share the first thought!</p>';
        } else {
            sheetList.innerHTML = comments.map(renderCommentRowHtml).join('');
        }

        commentSheet.classList.remove('hidden');
        commentSheet.classList.add('flex');
        syncVisualViewport();
    }

    function closeCommentsSheet() {
        if (!commentSheet) return;
        sheetPreview.innerHTML = '';
        commentSheet.classList.add('hidden');
        commentSheet.classList.remove('flex');
        syncVisualViewport();
        syncActiveSlide();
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
                const pid = String(card.dataset.postId || '');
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
                activePostId = String(s.dataset.postId || '');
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

    function syncCarouselUI(car) {
        const track = car.querySelector('.pv-carousel-track');
        if (!track) return;
        const w = track.clientWidth || 1;
        const total = track.children.length;
        const idx = Math.max(0, Math.min(total - 1, Math.round(track.scrollLeft / w)));
        const counter = car.querySelector('.pv-carousel-counter');
        if (counter) counter.textContent = (idx + 1) + ' / ' + total;
        car.querySelectorAll('.pv-carousel-dot').forEach((d, i) => {
            d.className = 'pv-carousel-dot h-1.5 rounded-full transition-all ' + (i === idx ? 'w-4 bg-white' : 'w-1.5 bg-white/40');
        });
        const prev = car.querySelector('.pv-carousel-prev');
        const next = car.querySelector('.pv-carousel-next');
        if (prev) prev.classList.toggle('hidden', idx <= 0);
        if (next) next.classList.toggle('hidden', idx >= total - 1);
    }

    function buildSlide(p) {
        let mediaHtml = '';
        if (p.videoSrc) {
            mediaHtml = `<video src="${esc(p.videoSrc)}" playsinline loop ${globalMuted ? 'muted' : ''} preload="metadata" class="pv-video max-h-full w-full object-contain"></video>`;
        } else if (p.imgs.length === 1) {
            mediaHtml = `<img src="${esc(p.imgs[0])}" alt="" class="max-h-full w-full object-contain">`;
        } else if (p.imgs.length > 1) {
            const total = p.imgs.length;
            const dots = p.imgs.map((_, i) =>
                `<span class="pv-carousel-dot h-1.5 rounded-full transition-all ${i === 0 ? 'w-4 bg-white' : 'w-1.5 bg-white/40'}"></span>`
            ).join('');
            mediaHtml =
                `<div class="pv-carousel relative flex h-full w-full items-center justify-center">` +
                `  <div class="pv-carousel-track no-scrollbar flex h-full w-full snap-x snap-mandatory overflow-x-auto">` +
                p.imgs.map(src => `<img src="${esc(src)}" alt="" class="h-full w-full shrink-0 snap-center object-contain">`).join('') +
                `  </div>` +
                `  <span class="pv-carousel-counter pointer-events-none absolute right-4 top-16 z-20 rounded-full bg-black/60 px-2.5 py-1 text-[11px] font-bold text-white backdrop-blur-sm">1 / ${total}</span>` +
                `  <button type="button" aria-label="Previous image" class="pv-carousel-prev hidden absolute left-3 top-1/2 z-20 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-black/55 text-white backdrop-blur-sm transition hover:bg-black/80">` +
                `    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg>` +
                `  </button>` +
                `  <button type="button" aria-label="Next image" class="pv-carousel-next absolute right-3 top-1/2 z-20 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-black/55 text-white backdrop-blur-sm transition hover:bg-black/80">` +
                `    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/></svg>` +
                `  </button>` +
                `  <div class="pointer-events-none absolute bottom-24 left-1/2 z-20 flex -translate-x-1/2 items-center gap-1.5 rounded-full bg-black/40 px-2.5 py-1 backdrop-blur-sm">${dots}</div>` +
                `</div>`;
        } else {
            const productCardHtml = p.productUrl ? `
                <a href="${esc(p.productUrl)}" class="mt-5 block w-full max-w-sm overflow-hidden rounded-3xl border border-white/15 bg-white/10 text-left shadow-2xl backdrop-blur-md transition hover:border-white/30 hover:bg-white/15 sm:max-w-md">
                    <div class="h-56 w-full overflow-hidden bg-white/10 sm:h-64">
                        ${p.productImg
                            ? `<img src="${esc(p.productImg)}" alt="" class="h-full w-full object-cover">`
                            : `<div class="flex h-full w-full items-center justify-center text-white/50"><svg class="h-14 w-14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M9.75 3.104v5.714a2.25 2.25 0 0 1-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 0 1 4.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0 1 12 15a9.065 9.065 0 0 0-6.23-.693L5 14.5m14.8.8 1.402 1.402c1.232 1.232.65 3.318-1.067 3.611A48.309 48.309 0 0 1 12 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5"/></svg></div>`
                        }
                    </div>
                    <div class="p-5">
                        <p class="truncate text-lg font-extrabold text-white sm:text-xl">${esc(p.productName)}</p>
                        ${p.productPrice ? `<p class="mt-1 text-base font-extrabold text-amber-300">${esc(p.productPrice)}</p>` : ''}
                        <span class="mt-4 flex w-full items-center justify-center rounded-2xl bg-accent py-3 text-sm font-extrabold text-white shadow-lg">Order &rarr;</span>
                    </div>
                </a>` : '';
            mediaHtml = `<div class="flex w-full max-w-lg flex-col items-center px-6 text-center"><p class="text-xl font-bold leading-snug text-white sm:text-2xl">${esc(p.caption || 'Higoffe post')}</p>${productCardHtml}</div>`;
        }

        const avatarHtml = p.avatarSrc
            ? `<img src="${esc(p.avatarSrc)}" alt="" class="h-9 w-9 shrink-0 rounded-full object-cover ring-2 ring-white/40">`
            : `<div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white/20 text-xs font-bold">${esc(p.authorName.charAt(0).toUpperCase())}</div>`;

        const higoffeMeta = [];
        if (p.brewTag) {
            higoffeMeta.push(`<span class="inline-flex items-center rounded-full bg-accent/90 px-2.5 py-0.5 text-[10px] font-extrabold text-white">${esc(p.brewTag)}</span>`);
        }
        if (p.productUrl) {
            higoffeMeta.push(`<a href="${esc(p.productUrl)}" class="inline-flex items-center gap-1 rounded-full bg-white/15 px-2.5 py-0.5 text-[10px] font-bold text-white backdrop-blur-sm hover:bg-white/25">Order · ${esc(p.productName)}${p.productPrice ? ' · ' + esc(p.productPrice) : ''} &rarr;</a>`);
        }

        const slide = document.createElement('section');
        slide.className = 'pv-slide relative flex h-full w-full snap-start snap-always items-center justify-center overflow-hidden bg-black';
        slide.dataset.postId = String(p.postId);
        slide.innerHTML = `
            <div class="flex h-full w-full items-center justify-center">${mediaHtml}</div>
            <div class="pointer-events-none absolute inset-x-0 bottom-0 h-48 bg-gradient-to-t from-black/85 via-black/35 to-transparent"></div>
            <div class="absolute bottom-6 right-3 z-20 flex flex-col items-center gap-5">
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
            <div class="absolute bottom-5 left-4 right-16 z-20 space-y-2">
                ${higoffeMeta.length ? `<div class="flex flex-wrap items-center gap-1.5">${higoffeMeta.join('')}</div>` : ''}
                <a href="${esc(p.authorUrl)}" class="inline-flex items-center gap-2.5">
                    ${avatarHtml}
                    <span class="text-sm font-extrabold drop-shadow">${esc(p.authorName)}</span>
                </a>
                ${p.caption ? `<p class="pv-caption line-clamp-2 cursor-pointer text-xs leading-relaxed text-white/95 drop-shadow">${esc(p.caption)}</p>` : ''}
            </div>`;
        const car = slide.querySelector('.pv-carousel');
        const track = car?.querySelector('.pv-carousel-track');
        if (car && track) {
            track.addEventListener('scroll', () => syncCarouselUI(car), { passive: true });
        }
        return slide;
    }

    function openAtPost(postId, initialImgIdx = 0) {
        const cards = Array.from(document.querySelectorAll('.feed-post-card'));
        if (!cards.length) return;
        if (!overlay) buildOverlay();

        document.querySelectorAll('.feed-post-card .sip-video').forEach(v => {
            if (!v.paused) v.pause();
        });

        scroller.innerHTML = '';
        seenPostIds = new Set();
        let targetIdx = 0;
        let targetSlide = null;
        cards.forEach((card, i) => {
            const p = extractPostData(card);
            if (p.postId) seenPostIds.add(p.postId);
            const slide = buildSlide(p);
            if (p.postId === postId) {
                targetIdx = i;
                targetSlide = slide;
            }
            scroller.appendChild(slide);
        });

        commentSheet.classList.add('hidden');
        commentSheet.classList.remove('flex');
        overlay.classList.remove('hidden');
        overlay.classList.add('flex');
        document.body.style.overflow = 'hidden';
        syncVisualViewport();
        syncMuteUI();

        requestAnimationFrame(function () {
            const vh = scroller.clientHeight || window.innerHeight;
            scroller.scrollTop = targetIdx * vh;
            if (targetSlide && initialImgIdx > 0) {
                const car = targetSlide.querySelector('.pv-carousel');
                const track = car?.querySelector('.pv-carousel-track');
                if (car && track) {
                    track.scrollLeft = initialImgIdx * (track.clientWidth || window.innerWidth);
                    syncCarouselUI(car);
                }
            }
            syncActiveSlide();
        });
    }

    function closeViewer() {
        if (!overlay) return;
        closeCommentsSheet();
        scroller.querySelectorAll('video').forEach(v => { if (!v.paused) v.pause(); });
        overlay.classList.add('hidden');
        overlay.classList.remove('flex');
        document.body.style.overflow = '';
    }

    window.HigoffePostViewer = { openAtPost, closeViewer };

    // Capture phase so clicking a feed post's .lightbox-img opens the vertical
    // Moments & Sips viewer instead of the static single-image lightbox.
    document.addEventListener('click', function (e) {
        if (e.target.closest('#higoffe-post-viewer')) return;
        const card = e.target.closest('.feed-post-card');
        if (!card) return;
        const media = e.target.closest('.sip-video, .lightbox-img');
        if (!media) return;
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();
        const cardImgs = Array.from(card.querySelectorAll('.lightbox-img'));
        const imgIdx = Math.max(0, cardImgs.indexOf(media));
        openAtPost(String(card.dataset.postId || ''), imgIdx);
    }, true);
})();
