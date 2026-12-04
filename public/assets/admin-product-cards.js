export function mountAdminProductCards(panel, label, createReorderGroups, showProduct) {
    const viewport = panel.querySelector('[data-product-scroll]');
    const host = panel.querySelector('[data-product-cards]');
    const search = panel.querySelector('[data-product-search]');
    const status = panel.querySelector('[data-product-status]');
    const feedback = panel.querySelector('[data-product-feedback]');
    const retry = panel.querySelector('[data-product-retry]');
    const more = panel.querySelector('[data-product-more]');
    const endpoint = new URL(panel.dataset.catalogUrl, location.origin);
    const productUrl = new URL(endpoint);
    productUrl.searchParams.delete('catalog');
    const tab = productUrl.searchParams.get('kind') === 'addon' ? 'addons' : 'subscriptions';
    productUrl.searchParams.delete('kind');
    const rows = new Map();
    let next = null;
    let revision = null;
    let request;
    let saving = false;
    let needsReload = false;
    let debounce;
    let filterVersion = 0;

    function rowButton(id) {
        return host.querySelector('[data-item-id="' + CSS.escape(id) + '"] .admin-product-card-details');
    }

    function openProduct(id) {
        if (saving) return;
        const url = new URL(productUrl);
        url.searchParams.set('product', id);
        const scrollTop = viewport.scrollTop;
        showProduct(url, {
            restoreFocus() {
                (rowButton(id) || viewport).focus({ preventScroll: true });
                viewport.scrollTop = scrollTop;
            },
            refresh: () => refreshRow(id),
        });
    }

    function detail(text, style) {
        const span = document.createElement('span');
        span.className = style;
        span.textContent = text;
        return span;
    }

    const group = () => [{ id: tab, label, items: [...rows.values()].map(row => ({ id: row.id, label: row.name })) }];
    const list = createReorderGroups(host, group(), {
        renderGroupHeader() {},
        emptyText: ' ',
        renderItem(target, item) {
            const row = rows.get(item.id);
            const details = document.createElement('button');
            details.type = 'button';
            details.className = 'admin-product-card-details';
            details.setAttribute('aria-haspopup', 'dialog');
            details.append(detail(row.name, 'admin-product-card-name'),
                detail(row.status, 'admin-product-card-status'),
                detail(row.price === '—' ? 'No current offering' : row.price, 'admin-product-card-price'));
            details.addEventListener('click', () => openProduct(row.id));
            target.append(details);
        },
        onReorder: saveOrder,
    });
    host.querySelector('.ui-reorder-help').textContent = 'Drag a grip, or press Space to pick up a card, use Up or Down, then press Space to drop. Escape cancels.';

    function catalogUrl(filters = {}) {
        const url = new URL(endpoint);
        for (const [key, value] of Object.entries({ search: search.value.trim(), status: status.value, ...filters })) {
            if (value) url.searchParams.set(key, value);
        }
        return url;
    }

    function render(keepPosition) {
        const scrollTop = keepPosition ? viewport.scrollTop : 0;
        const focused = document.activeElement;
        const id = host.contains(focused) ? focused.closest('[data-item-id]')?.dataset.itemId : null;
        const grip = focused.matches('.ui-reorder-handle');
        list.update(group());
        viewport.scrollTop = scrollTop;
        if (id) {
            const button = grip ? host.querySelector('[data-item-id="' + CSS.escape(id) + '"] .ui-reorder-handle') : rowButton(id);
            (button || viewport).focus({ preventScroll: true });
        }
    }

    function setControls() {
        const busy = Boolean(request || saving || debounce);
        host.setAttribute('aria-busy', String(busy));
        list.setInteractionLocked(busy || needsReload || rows.size < 2);
        more.hidden = !next || !retry.hidden;
        more.disabled = busy;
        search.disabled = saving;
        status.disabled = saving;
    }

    async function saveOrder({ itemId, orderedIdsByGroup, previousGroups }) {
        if (saving || request || needsReload || revision === null) {
            list.update(previousGroups);
            return;
        }
        const scrollTop = viewport.scrollTop;
        saving = true;
        setControls();
        feedback.textContent = 'Saving order…';
        try {
            const ordered = orderedIdsByGroup[tab];
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: new URLSearchParams({
                    csrf: document.querySelector('meta[name="csrf-token"]').content,
                    revision,
                    ids: JSON.stringify(ordered),
                }),
            });
            const result = await response.json().catch(() => null);
            if (response.redirected || !response.ok || !result?.ok || typeof result.revision !== 'string') {
                throw new Error(result?.error || 'Could not confirm the save. Reload the list before trying again.');
            }
            const orderedRows = ordered.map(id => [id, rows.get(id)]);
            rows.clear();
            for (const [id, row] of orderedRows) rows.set(id, row);
            revision = result.revision;
            if (next) {
                const [kind, , position] = next.split(':');
                next = kind + ':' + revision + ':' + position;
            }
            feedback.textContent = 'Order saved.';
        } catch (error) {
            list.update(previousGroups);
            feedback.textContent = error.message || 'Could not save the order.';
            needsReload = true;
            retry.hidden = false;
            retry.textContent = 'Reload list';
        } finally {
            saving = false;
            setControls();
            viewport.scrollTop = scrollTop;
            const grip = host.querySelector('[data-item-id="' + CSS.escape(itemId) + '"] .ui-reorder-handle');
            if (panel.isConnected && document.activeElement === document.body) {
                (needsReload ? retry : grip)?.focus({ preventScroll: true });
            }
            requestAnimationFrame(checkBottom);
        }
    }

    async function refreshRow(id) {
        if (!rows.has(id)) return;
        const filter = filterVersion;
        const response = await fetch(catalogUrl({ row: id }), { cache: 'no-store', headers: { Accept: 'application/json' } });
        if (!response.ok || response.redirected) throw new Error('The saved product card could not be refreshed.');
        const result = await response.json();
        if (filter !== filterVersion || !rows.has(id)) return;
        if (!Array.isArray(result.rows) || result.rows.length > 1 || result.rows.some(row => row?.id !== id)) {
            throw new Error('The saved product card could not be refreshed.');
        }
        if (result.rows.length) rows.set(id, result.rows[0]);
        else rows.delete(id);
        render(true);
        setControls();
        requestAnimationFrame(checkBottom);
    }

    function checkBottom() {
        if (saving || request || needsReload || !next || !retry.hidden) return;
        if (viewport.clientHeight && viewport.scrollHeight - viewport.scrollTop - viewport.clientHeight <= 60) void load();
    }

    async function load() {
        if (saving || request || needsReload) return;
        const pending = new AbortController();
        request = pending;
        retry.hidden = true;
        setControls();
        feedback.textContent = next ? 'Loading more products…' : 'Loading products…';
        try {
            const response = await fetch(catalogUrl({ after: next }), {
                cache: 'no-store', signal: pending.signal, headers: { Accept: 'application/json' },
            });
            const batch = await response.json().catch(() => null);
            if (request !== pending) return;
            if (response.status === 409) needsReload = true;
            if (!response.ok || response.redirected) throw new Error(batch?.error || 'Could not load products.');
            if (!Array.isArray(batch?.rows) || batch.rows.some(row => typeof row?.id !== 'string' || !/^[1-9][0-9]*$/.test(row.id))
                || typeof batch.revision !== 'string' || (batch.next !== null && (typeof batch.next !== 'string' || batch.next === next))) {
                throw new Error('Could not load products.');
            }
            for (const row of batch.rows) rows.set(row.id, row);
            render(next !== null);
            next = batch.next;
            revision = batch.revision;
            feedback.textContent = rows.size ? '' : 'No products match these filters.';
        } catch (error) {
            if (request !== pending) return;
            feedback.textContent = error.message || 'Could not load products.';
            retry.hidden = false;
            retry.textContent = needsReload ? 'Reload list' : 'Retry';
        } finally {
            if (request === pending) {
                request = undefined;
                setControls();
                requestAnimationFrame(checkBottom);
            }
        }
    }

    function reset(delay = 0) {
        filterVersion++;
        clearTimeout(debounce);
        debounce = undefined;
        request?.abort();
        request = undefined;
        rows.clear();
        next = revision = null;
        needsReload = false;
        retry.hidden = true;
        feedback.textContent = 'Loading products…';
        render(false);
        if (delay) {
            debounce = setTimeout(() => {
                debounce = undefined;
                void load();
            }, delay);
            setControls();
        } else void load();
    }

    viewport.addEventListener('scroll', checkBottom, { passive: true });
    search.addEventListener('input', () => reset(180));
    status.addEventListener('change', () => reset());
    more.addEventListener('click', () => {
        viewport.focus({ preventScroll: true });
        void load();
    });
    retry.addEventListener('click', () => {
        viewport.focus({ preventScroll: true });
        if (needsReload) reset();
        else void load();
    });
    reset();
    return checkBottom;
}
