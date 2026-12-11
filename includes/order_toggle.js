// Expand-in-place order details + live WebSocket-style status updates.
// Polls orders/status_poll.php every 2.5s on customer_history.php to update
// row status pills & payment badges immediately when the seller advances or
// resolves an order, and refreshes any open detail panel only when changed.
(function () {
    let refreshTimer = null;

    const STATUS_PILL_CLASSES = {
        'Pending': 'bg-amber-100 text-amber-700',
        'Confirmed': 'bg-blue-100 text-blue-700',
        'Preparing': 'bg-indigo-100 text-indigo-700',
        'Ready for Pickup': 'bg-green-100 text-green-700',
        'Out for Delivery': 'bg-green-100 text-green-700',
        'Completed': 'bg-stone-100 text-stone-500',
        'Cancelled': 'bg-red-100 text-red-600'
    };

    async function refreshOpenPanel(force) {
        const panel = document.querySelector('.order-detail-panel[data-open="1"]');
        if (!panel || !document.body.contains(panel)) return;
        try {
            const res = await fetch('/orders/detail_fragment.php?id=' + panel.dataset.orderId, { cache: 'no-store' });
            if (!res.ok) return;
            const nextStatus = res.headers.get('X-Order-Status') || '';
            const nextPay = res.headers.get('X-Payment-Status') || '';
            const sig = nextStatus + '|' + nextPay;
            if (!force && panel.dataset.sig === sig) return;
            panel.dataset.sig = sig;
            panel.innerHTML = await res.text();
        } catch (err) { /* next tick retries */ }
    }

    async function pollCustomerRowStatuses() {
        const pills = document.querySelectorAll('.order-status-pill[data-order-id]');
        if (!pills.length) {
            await refreshOpenPanel(false);
            return;
        }
        try {
            const res = await fetch('/orders/status_poll.php', { cache: 'no-store' });
            if (!res.ok) return;
            const data = await res.json();
            if (!data.ok || !Array.isArray(data.orders)) return;

            const map = {};
            data.orders.forEach(function (o) { map[String(o.order_id)] = o; });

            let openChanged = false;
            const openPanel = document.querySelector('.order-detail-panel[data-open="1"]');
            const openId = openPanel ? String(openPanel.dataset.orderId) : null;

            pills.forEach(function (pill) {
                const oid = String(pill.dataset.orderId);
                const latest = map[oid];
                if (!latest) return;

                const prevStatus = pill.dataset.status || '';
                const nextStatus = latest.status_label || '';
                if (prevStatus !== nextStatus) {
                    pill.dataset.status = nextStatus;
                    pill.textContent = nextStatus;
                    pill.className = 'order-status-pill rounded-full px-2 py-0.5 text-[9px] font-bold uppercase ' +
                        (STATUS_PILL_CLASSES[nextStatus] || 'bg-stone-100 text-stone-500');
                    if (window.higoffeToast) {
                        window.higoffeToast('Order #' + oid + ' is now ' + nextStatus, 'success');
                    }
                    if (oid === openId) openChanged = true;
                }

                const payEl = document.querySelector('.order-payment-pill[data-order-id="' + oid + '"]');
                if (payEl) {
                    const prevPay = payEl.dataset.payment || '';
                    const nextPay = latest.payment_status || 'unpaid';
                    if (prevPay !== nextPay || prevStatus !== nextStatus) {
                        payEl.dataset.payment = nextPay;
                        if (nextPay === 'confirmed') {
                            payEl.textContent = 'PAID';
                            payEl.className = 'order-payment-pill mt-0.5 text-[10px] font-bold text-green-600';
                        } else if (nextPay === 'proof_submitted') {
                            payEl.textContent = 'PROOF SENT';
                            payEl.className = 'order-payment-pill mt-0.5 text-[10px] font-bold text-amber-600';
                        } else if (nextStatus === 'Cancelled') {
                            payEl.className = 'order-payment-pill hidden';
                        } else {
                            payEl.textContent = 'UNPAID';
                            payEl.className = 'order-payment-pill mt-0.5 text-[10px] font-bold text-red-500';
                        }
                        if (oid === openId) openChanged = true;
                    }
                }
            });

            if (openChanged) {
                await refreshOpenPanel(true);
            }
        } catch (err) { /* next tick retries */ }
    }

    function ensureRefreshLoop() {
        if (refreshTimer) return;
        refreshTimer = setInterval(function () {
            if (!document.querySelector('.order-row-toggle')) { clearInterval(refreshTimer); refreshTimer = null; return; }
            if (document.hidden) return;
            pollCustomerRowStatuses();
        }, 2500);
    }

    function wire() {
        ensureRefreshLoop();
        document.querySelectorAll('.order-row-toggle').forEach(function (btn) {
            if (btn.dataset.toggleBound) return;
            btn.dataset.toggleBound = '1';
            btn.addEventListener('click', async function () {
                const id = btn.dataset.orderId;
                const panel = document.querySelector('.order-detail-panel[data-order-id="' + id + '"]');
                if (!panel) return;
                const isOpen = panel.dataset.open === '1';

                document.querySelectorAll('.order-detail-panel[data-open="1"]').forEach(function (p) {
                    if (p !== panel) { p.dataset.open = '0'; p.style.maxHeight = '0px'; }
                });

                if (isOpen) {
                    panel.dataset.open = '0';
                    panel.style.maxHeight = '0px';
                    return;
                }

                if (!panel.dataset.loaded) {
                    panel.innerHTML = '<p class="p-4 text-xs text-stone-400">Loading order details…</p>';
                    panel.dataset.open = '1';
                    panel.style.maxHeight = '2000px';
                    try {
                        const res = await fetch('/orders/detail_fragment.php?id=' + id, { cache: 'no-store' });
                        panel.innerHTML = res.ok ? await res.text() : '<p class="p-4 text-xs text-red-500">Could not load this order.</p>';
                        if (res.ok) {
                            panel.dataset.loaded = '1';
                            panel.dataset.sig = (res.headers.get('X-Order-Status') || '') + '|' + (res.headers.get('X-Payment-Status') || '');
                        }
                    } catch (err) {
                        panel.innerHTML = '<p class="p-4 text-xs text-red-500">Network error — tap to retry.</p>';
                    }
                } else {
                    panel.dataset.open = '1';
                    panel.style.maxHeight = '2000px';
                }
            });
        });
    }
    document.addEventListener('DOMContentLoaded', wire);
    document.addEventListener('turbo:load', wire);
})();
