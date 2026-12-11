(function () {
    const catalog = window.HIGOFFE_MENU_CATALOG || [];
    const overlay = document.getElementById('menu-sheet-overlay');
    if (!overlay) return;

    const listEl     = document.getElementById('menu-sheet-list');
    const searchEl   = document.getElementById('menu-sheet-search');
    const countEl    = document.getElementById('ms-cart-count');
    const totalEl    = document.getElementById('ms-cart-total');
    const placeBtn   = document.getElementById('ms-place-order-btn');
    const addrInput  = document.getElementById('menu-sheet-address');

    const custOverlay = document.getElementById('ms-custom-overlay');
    const custName    = document.getElementById('ms-cust-name');
    const custPrice   = document.getElementById('ms-cust-price');
    const custSizes   = document.getElementById('ms-cust-sizes');
    const custAddons  = document.getElementById('ms-cust-addons');
    const custQtyEl   = document.getElementById('ms-cust-qty');

    let cart = [];
    let fulfillmentType = 'pickup';
    let activeProduct = null;
    let custQty = 1;

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    function openSheet() {
        overlay.classList.remove('hidden');
        renderProducts();
    }

    function closeSheet() {
        overlay.classList.add('hidden');
    }

    function renderProducts() {
        const q = (searchEl ? searchEl.value : '').trim().toLowerCase();
        const filtered = catalog.filter(p => !q || p.product_name.toLowerCase().includes(q) || (p.description || '').toLowerCase().includes(q));
        if (!filtered.length) {
            listEl.innerHTML = '<p class="py-8 text-center text-xs text-muted">No matching items.</p>';
            return;
        }
        listEl.innerHTML = filtered.map(p => {
            const imgHtml = p.image_url
                ? `<img src="${esc(p.image_url)}" alt="" class="h-14 w-14 shrink-0 rounded-xl object-cover bg-surface2">`
                : `<div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-surface2 text-muted text-xs">☕</div>`;
            const inCartQty = cart.filter(c => c.product_id === p.product_id).reduce((s, c) => s + c.quantity, 0);
            return `
                <div class="flex items-center gap-3 rounded-2xl border border-line bg-surface2/40 p-2.5">
                    ${imgHtml}
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xs font-bold text-ink">${esc(p.product_name)}</p>
                        <p class="text-[11px] font-extrabold text-accent">&#8369;${Number(p.base_price).toFixed(2)}</p>
                    </div>
                    <button type="button" class="ms-add-btn shrink-0 rounded-xl bg-accent px-3 py-1.5 text-[11px] font-bold text-white hover:opacity-95" data-pid="${p.product_id}">
                        ${inCartQty > 0 ? `+ (${inCartQty})` : '+ Add'}
                    </button>
                </div>
            `;
        }).join('');
    }

    function updateCartUI() {
        const totalQty = cart.reduce((s, c) => s + c.quantity, 0);
        const totalAmt = cart.reduce((s, c) => s + c.unit_price * c.quantity, 0);
        countEl.textContent = totalQty;
        totalEl.textContent = totalAmt.toFixed(2);
        placeBtn.disabled = totalQty === 0;
        renderProducts();
    }

    function addToCart(product, sizeId, addonIds, unitPrice, qty) {
        const key = `${product.product_id}:${sizeId || 0}:${addonIds.slice().sort().join(',')}`;
        const existing = cart.find(c => c.key === key);
        if (existing) {
            existing.quantity += qty;
        } else {
            cart.push({
                key,
                product_id: product.product_id,
                size_id: sizeId || null,
                addon_ids: addonIds,
                unit_price: unitPrice,
                quantity: qty,
            });
        }
        updateCartUI();
    }

    function openCustomizer(product) {
        activeProduct = product;
        custQty = 1;
        custQtyEl.textContent = '1';
        custName.textContent = product.product_name;
        custPrice.textContent = '₱' + Number(product.base_price).toFixed(2);

        if (product.sizes && product.sizes.length) {
            custSizes.innerHTML = '<p class="text-[11px] font-bold uppercase text-muted">Size</p>' +
                product.sizes.map((s, idx) => `
                    <label class="flex items-center justify-between rounded-xl border border-line px-3 py-2 text-xs cursor-pointer">
                        <span class="flex items-center gap-2">
                            <input type="radio" name="ms-size" value="${s.size_id}" data-delta="${s.price_addon}" ${idx === 0 ? 'checked' : ''}>
                            <span>${esc(s.size_label)}</span>
                        </span>
                        <span class="font-bold text-muted">+&#8369;${Number(s.price_addon).toFixed(2)}</span>
                    </label>
                `).join('');
        } else {
            custSizes.innerHTML = '';
        }

        if (product.addons && product.addons.length) {
            custAddons.innerHTML = '<p class="text-[11px] font-bold uppercase text-muted">Add-ons</p>' +
                product.addons.map(a => `
                    <label class="flex items-center justify-between rounded-xl border border-line px-3 py-2 text-xs cursor-pointer">
                        <span class="flex items-center gap-2">
                            <input type="checkbox" class="ms-addon-cb" value="${a.addon_id}" data-price="${a.addon_price}">
                            <span>${esc(a.addon_label)}</span>
                        </span>
                        <span class="font-bold text-muted">+&#8369;${Number(a.addon_price).toFixed(2)}</span>
                    </label>
                `).join('');
        } else {
            custAddons.innerHTML = '';
        }

        custOverlay.classList.remove('hidden');
        custOverlay.classList.add('flex');
    }

    function closeCustomizer() {
        custOverlay.classList.add('hidden');
        custOverlay.classList.remove('flex');
        activeProduct = null;
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('.open-menu-sheet-btn')) {
            openSheet();
            return;
        }
        if (e.target.closest('#close-menu-sheet-btn') || e.target === overlay) {
            closeSheet();
            return;
        }
        if (e.target.closest('#ms-cust-close') || e.target === custOverlay) {
            closeCustomizer();
            return;
        }
        const addBtn = e.target.closest('.ms-add-btn');
        if (addBtn) {
            const pid = String(addBtn.dataset.pid || '');
            const prod = catalog.find(p => p.product_id === pid);
            if (!prod) return;
            if ((prod.sizes && prod.sizes.length) || (prod.addons && prod.addons.length)) {
                openCustomizer(prod);
            } else {
                addToCart(prod, null, [], Number(prod.base_price), 1);
                window.higoffeToast && window.higoffeToast('Added ' + prod.product_name, 'success');
            }
            return;
        }
        const fulBtn = e.target.closest('.ms-fulfill-btn');
        if (fulBtn) {
            fulfillmentType = fulBtn.dataset.type === 'delivery' ? 'delivery' : 'pickup';
            document.querySelectorAll('.ms-fulfill-btn').forEach(b => {
                const on = b.dataset.type === fulfillmentType;
                b.className = 'ms-fulfill-btn flex-1 rounded-xl py-1.5 text-xs font-bold ' +
                    (on ? 'bg-accent text-white' : 'border border-line bg-surface text-muted');
            });
            addrInput.classList.toggle('hidden', fulfillmentType !== 'delivery');
        }
    });

    document.getElementById('ms-cust-minus')?.addEventListener('click', () => {
        if (custQty > 1) { custQty--; custQtyEl.textContent = custQty; }
    });
    document.getElementById('ms-cust-plus')?.addEventListener('click', () => {
        if (custQty < 20) { custQty++; custQtyEl.textContent = custQty; }
    });
    document.getElementById('ms-cust-add')?.addEventListener('click', () => {
        if (!activeProduct) return;
        const sizeRadio = custSizes.querySelector('input[name="ms-size"]:checked');
        const sizeId = sizeRadio ? parseInt(sizeRadio.value, 10) : null;
        const sizeDelta = sizeRadio ? parseFloat(sizeRadio.dataset.delta || '0') : 0;
        const addonIds = [];
        let addonSum = 0;
        custAddons.querySelectorAll('.ms-addon-cb:checked').forEach(cb => {
            addonIds.push(parseInt(cb.value, 10));
            addonSum += parseFloat(cb.dataset.price || '0');
        });
        const unit = Number(activeProduct.base_price) + sizeDelta + addonSum;
        addToCart(activeProduct, sizeId, addonIds, unit, custQty);
        window.higoffeToast && window.higoffeToast('Added ' + activeProduct.product_name, 'success');
        closeCustomizer();
    });

    searchEl?.addEventListener('input', renderProducts);

    placeBtn?.addEventListener('click', async () => {
        if (!cart.length) return;
        if (fulfillmentType === 'delivery' && !addrInput.value.trim()) {
            window.higoffeToast && window.higoffeToast('Please enter your delivery address.', 'warning');
            addrInput.focus();
            return;
        }
        const msgList = document.getElementById('message-list');
        const cid = msgList ? String(msgList.dataset.conversationId || '') : '';
        placeBtn.disabled = true;
        placeBtn.textContent = 'Sending…';
        try {
            const res = await fetch('/chat/place_order_ajax.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    conversation_id: cid,
                    fulfillment_type: fulfillmentType,
                    delivery_address: addrInput.value.trim(),
                    items: cart,
                }),
            });
            const data = await res.json();
            if (!res.ok || !data.ok) throw new Error(data.error || 'Could not send order');
            cart = [];
            updateCartUI();
            closeSheet();
            window.dispatchEvent(new CustomEvent('higoffe:order-placed'));
            window.higoffeToast && window.higoffeToast('Order card sent!', 'success');
        } catch (err) {
            window.higoffeToast && window.higoffeToast(err.message || 'Order failed.', 'error');
        } finally {
            placeBtn.disabled = cart.length === 0;
            placeBtn.textContent = 'Send Order Card';
        }
    });
})();
