(function () {
    let listLoaded = false;
    let listHtmlCache = '';
    let activeConvId = '';
    let afterId = '';
    let pollTimer = 0;
    let pollInFlight = false;

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function linkify(s) {
        return esc(s).replace(/(https?:\/\/[^\s<>"']+?)([.,!?;:)\]]*(?:\s|$))/gi, function (_, url, trail) {
            return '<a href="' + url + '" target="_blank" rel="noopener noreferrer" class="underline break-all hover:opacity-80">' + url + '</a>' + trail;
        });
    }

    function getMyUserId() {
        const root = document.getElementById('mini-messenger-root');
        return root ? String(root.dataset.userId || '') : '';
    }

    function stopThreadPoll() {
        if (pollTimer) {
            clearInterval(pollTimer);
            pollTimer = 0;
        }
    }

    function renderBubbleHtml(m, myUid) {
        if (m.message_type === 'system') {
            return '<div class="my-1.5 flex justify-center"><span class="rounded-full bg-surface2 px-2.5 py-0.5 text-[10px] font-semibold text-muted">' + esc(m.body || '') + '</span></div>';
        }
        const mine = String(m.sender_user_id) === myUid;
        const deleted = !!m.is_deleted;
        let inner = '';
        if (deleted) {
            inner = '<span class="text-[11px] italic opacity-75">Message deleted</span>';
        } else if (m.message_type === 'order_card') {
            inner = '<a href="/orders/view.php?id=' + encodeURIComponent(m.order_id || '') + '" class="inline-flex items-center gap-1 text-xs font-bold underline">Order #' + esc(m.order_id || '') + ' &rarr;</a>';
        } else if (m.message_type === 'image' && m.image_url) {
            inner = '<img src="' + esc(m.image_url) + '" alt="" class="max-h-36 rounded-lg object-cover">' +
                (m.body ? '<p class="mt-1 whitespace-pre-wrap break-words">' + linkify(m.body) + '</p>' : '');
        } else {
            inner = '<p class="whitespace-pre-wrap break-words">' + linkify(m.body || '') + '</p>';
        }
        return '<div class="flex ' + (mine ? 'justify-end' : 'justify-start') + '">' +
            '<div class="max-w-[82%] rounded-2xl px-3 py-1.5 text-xs ' +
            (deleted ? 'border border-line bg-surface2 text-muted' : (mine ? 'rounded-br-sm bg-coffee text-white' : 'rounded-bl-sm border border-line bg-surface2 text-ink')) +
            '">' + inner + '</div></div>';
    }

    async function pollThread() {
        if (!activeConvId || pollInFlight || document.hidden) return;
        const msgWrap = document.getElementById('mini-thread-messages');
        if (!msgWrap) { stopThreadPoll(); return; }
        pollInFlight = true;
        try {
            const url = '/chat/poll_messages.php?conversation_id=' + encodeURIComponent(activeConvId) +
                '&after_id=' + encodeURIComponent(afterId) +
                '&my_read_id=' + encodeURIComponent(afterId);
            const res = await fetch(url, { cache: 'no-store' });
            const data = await res.json();
            const rows = data.messages || [];
            if (rows.length) {
                const myUid = getMyUserId();
                const emptyEl = document.getElementById('mini-thread-empty');
                if (emptyEl) emptyEl.remove();
                rows.forEach(function (m) {
                    if (m.message_id && msgWrap.querySelector('[data-mid="' + m.message_id + '"]')) {
                        afterId = String(m.message_id);
                        return;
                    }
                    const div = document.createElement('div');
                    if (m.message_id) {
                        div.dataset.mid = String(m.message_id);
                        afterId = String(m.message_id);
                    }
                    div.innerHTML = renderBubbleHtml(m, myUid);
                    msgWrap.appendChild(div.firstElementChild || div);
                });
                msgWrap.scrollTop = msgWrap.scrollHeight;
            }
        } catch (e) {
        } finally {
            pollInFlight = false;
        }
    }

    function showListView() {
        stopThreadPoll();
        activeConvId = '';
        afterId = '';
        const body = document.getElementById('mini-messenger-body');
        const backBtn = document.getElementById('mini-messenger-back');
        const titleEl = document.getElementById('mini-messenger-title');
        const orderBtn = document.getElementById('mini-messenger-order-btn');
        const fullLink = document.getElementById('mini-messenger-full-link');
        if (backBtn) { backBtn.classList.add('hidden'); backBtn.classList.remove('flex'); }
        if (orderBtn) { orderBtn.classList.add('hidden'); orderBtn.setAttribute('href', '#'); }
        if (titleEl) titleEl.textContent = 'Messages';
        if (fullLink) fullLink.setAttribute('href', '/chat/inbox.php');
        if (!body) return;

        if (listLoaded && listHtmlCache) {
            body.innerHTML = listHtmlCache;
            body.querySelectorAll('script').forEach(function (s) {
                const ns = document.createElement('script');
                ns.textContent = s.textContent;
                s.replaceWith(ns);
            });
            return;
        }

        body.innerHTML = '<div class="flex h-full items-center justify-center text-xs text-muted">Loading…</div>';
        fetch('/chat/list_fragment.php', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.text(); })
            .then(function (html) {
                listHtmlCache = html;
                listLoaded = true;
                if (!activeConvId) {
                    body.innerHTML = html;
                    body.querySelectorAll('script').forEach(function (s) {
                        const ns = document.createElement('script');
                        ns.textContent = s.textContent;
                        s.replaceWith(ns);
                    });
                }
            })
            .catch(function () {
                body.innerHTML = '<p class="p-4 text-center text-xs text-muted">Could not load messages.</p>';
            });
    }

    async function openThread(convId, title) {
        stopThreadPoll();
        activeConvId = convId;
        afterId = '';
        const body = document.getElementById('mini-messenger-body');
        const backBtn = document.getElementById('mini-messenger-back');
        const titleEl = document.getElementById('mini-messenger-title');
        const orderBtn = document.getElementById('mini-messenger-order-btn');
        const fullLink = document.getElementById('mini-messenger-full-link');
        if (backBtn) { backBtn.classList.remove('hidden'); backBtn.classList.add('flex'); }
        if (orderBtn) { orderBtn.classList.add('hidden'); }
        if (titleEl) titleEl.textContent = title || 'Chat';
        if (fullLink) fullLink.setAttribute('href', '/chat/conversation.php?id=' + encodeURIComponent(convId));
        if (!body) return;

        body.innerHTML =
            '<div id="mini-thread-messages" class="flex-1 space-y-1.5 overflow-y-auto px-3 py-2.5">' +
            '  <div class="flex h-full items-center justify-center text-xs text-muted">Loading chat…</div>' +
            '</div>' +
            '<form id="mini-thread-form" class="flex items-center gap-1.5 border-t border-line bg-surface px-2.5 py-2">' +
            '  <input type="text" id="mini-thread-input" placeholder="Message…" autocomplete="off"' +
            '         class="min-w-0 flex-1 rounded-full border border-line bg-surface2 px-3 py-1.5 text-xs text-ink placeholder:text-muted focus:border-accent focus:outline-none">' +
            '  <button type="submit" class="shrink-0 rounded-full bg-accent px-3 py-1.5 text-xs font-bold text-white hover:opacity-90">Send</button>' +
            '</form>';

        const msgWrap = document.getElementById('mini-thread-messages');
        try {
            const res = await fetch('/chat/poll_messages.php?conversation_id=' + encodeURIComponent(convId) + '&after_id=', { cache: 'no-store' });
            const data = await res.json();
            if (orderBtn && data.is_cafe && data.viewer_role === 'customer') {
                orderBtn.setAttribute('href', '/orders/create_order_card.php?conversation_id=' + encodeURIComponent(convId));
                orderBtn.classList.remove('hidden');
            }
            const rows = data.messages || [];
            const myUid = getMyUserId();
            msgWrap.innerHTML = '';
            if (!rows.length) {
                msgWrap.innerHTML = '<p id="mini-thread-empty" class="py-8 text-center text-xs text-muted">No messages yet. Say hello!</p>';
            } else {
                rows.forEach(function (m) {
                    const div = document.createElement('div');
                    if (m.message_id) {
                        div.dataset.mid = String(m.message_id);
                        afterId = String(m.message_id);
                    }
                    div.innerHTML = renderBubbleHtml(m, myUid);
                    msgWrap.appendChild(div.firstElementChild || div);
                });
                msgWrap.scrollTop = msgWrap.scrollHeight;
            }
            pollTimer = setInterval(pollThread, 3000);
        } catch (e) {
            msgWrap.innerHTML = '<p class="p-4 text-center text-xs text-muted">Could not load conversation.</p>';
        }
    }

    function openPanel() {
        const pill = document.getElementById('mini-messenger-pill');
        const panel = document.getElementById('mini-messenger-panel');
        if (!pill || !panel) return;

        pill.classList.add('hidden');
        panel.classList.remove('hidden');
        panel.classList.add('flex');
        panel.style.opacity = '0';
        panel.style.transform = 'translateY(12px) scale(0.96)';
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                panel.style.opacity = '1';
                panel.style.transform = 'translateY(0) scale(1)';
            });
        });

        if (!activeConvId) {
            showListView();
        }
    }

    function closePanel() {
        stopThreadPoll();
        const pill = document.getElementById('mini-messenger-pill');
        const panel = document.getElementById('mini-messenger-panel');
        if (!pill || !panel) return;
        panel.style.opacity = '0';
        panel.style.transform = 'translateY(12px) scale(0.96)';
        setTimeout(function () {
            panel.classList.add('hidden');
            panel.classList.remove('flex');
            pill.classList.remove('hidden');
        }, 180);
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('#mini-messenger-pill')) {
            openPanel();
        } else if (e.target.closest('#mini-messenger-close')) {
            closePanel();
        } else if (e.target.closest('#mini-messenger-back')) {
            showListView();
        } else {
            const convLink = e.target.closest('#mini-messenger-body a[href*="/chat/conversation.php"]');
            if (convLink) {
                e.preventDefault();
                try {
                    const u = new URL(convLink.getAttribute('href'), window.location.origin);
                    const cid = u.searchParams.get('id') || '';
                    const nameEl = convLink.querySelector('p.font-bold, p.font-semibold, span.font-bold');
                    const title = nameEl ? nameEl.textContent.trim() : 'Chat';
                    if (cid) openThread(cid, title);
                } catch (err) {}
            }
        }
    });

    document.addEventListener('submit', async function (e) {
        const form = e.target.closest('#mini-thread-form');
        if (!form || !activeConvId) return;
        e.preventDefault();
        const input = document.getElementById('mini-thread-input');
        const msgWrap = document.getElementById('mini-thread-messages');
        const text = input ? input.value.trim() : '';
        if (!text || !msgWrap) return;
        input.value = '';
        try {
            const res = await fetch('/chat/send_message.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ conversation_id: activeConvId, body: text }).toString()
            });
            const data = await res.json();
            if (data && data.success) {
                await pollThread();
            }
        } catch (err) {}
    });

    document.addEventListener('turbo:load', function () {
        stopThreadPoll();
        listLoaded = false;
        listHtmlCache = '';
        activeConvId = '';
    });
})();
