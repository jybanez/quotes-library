export function mountAdminProductGrid(panel, label, createGrid, showProduct) {
    const host = panel.querySelector('[data-admin-products-grid]');
    const search = panel.querySelector('[data-product-search]');
    const status = panel.querySelector('[data-product-status]');
    const feedback = panel.querySelector('[data-product-feedback]');
    const retry = panel.querySelector('[data-product-retry]');
    const endpoint = new URL(panel.dataset.catalogUrl, location.origin);
    const productUrl = new URL(endpoint);
    productUrl.searchParams.delete('catalog');
    productUrl.searchParams.delete('kind');
    const rows = new Map();
    const rowSelector = '.ui-grid-row[data-row-key]';

    function openProduct(id) {
        const url = new URL(productUrl);
        url.searchParams.set('product', id);
        const { scrollTop, scrollLeft } = viewport();
        showProduct(url, {
            restoreFocus() {
                const current = viewport();
                const row = [...current.querySelectorAll(rowSelector)].find(item => item.dataset.rowKey === id);
                (row || current).focus({ preventScroll: true });
                current.scrollTo(scrollLeft, scrollTop);
            },
            refresh: () => refreshRow(id),
        });
    }

    const grid = createGrid(host, [], {
        mode: 'remote', chrome: false, enablePagination: false,
        enableSearch: false, enableSort: false, enableColumnResize: true,
        rowKey: 'id', emptyText: ' ',
        onRowClick({ id }) {
            const selection = window.getSelection();
            if (selection?.isCollapsed === false && host.contains(selection.anchorNode)) return;
            openProduct(id);
        },
        columns: [
            { key: 'name', label: 'Product', width: '220px' },
            { key: 'status', label: 'Status', width: '103px' },
            { key: 'price', label: 'Current offering', width: '145px' },
        ],
    });
    let next = null;
    let request = null;
    let debounce;
    let filterVersion = 0;
    const viewport = () => host.querySelector('.ui-grid-table-wrap');

    function catalogUrl(filters) {
        const url = new URL(endpoint);
        for (const [key, value] of Object.entries({ search: search.value.trim(), status: status.value, ...filters })) {
            if (value) url.searchParams.set(key, value);
        }
        return url;
    }

    async function refreshRow(id) {
        if (!rows.has(id)) return;
        const version = filterVersion;
        const response = await fetch(catalogUrl({ row: id }), { cache: 'no-store', headers: { Accept: 'application/json' } });
        if (!response.ok || response.redirected) throw new Error('The saved product row could not be refreshed.');
        const result = await response.json();
        if (version !== filterVersion || !rows.has(id)) return;
        if (!Array.isArray(result.rows) || result.rows.length > 1 || result.rows.some(row => row?.id !== id)) {
            throw new Error('The saved product row could not be refreshed.');
        }
        if (result.rows.length) rows.set(id, result.rows[0]);
        else rows.delete(id);
        render(true);
        if (!rows.size && !next && !request) feedback.textContent = 'No products match these filters.';
    }

    function render(keepPosition) {
        const previous = viewport();
        const scrollTop = keepPosition ? previous.scrollTop : 0;
        const scrollLeft = keepPosition ? previous.scrollLeft : 0;
        const focused = document.activeElement;
        const focusedId = previous.contains(focused) && focused.matches(rowSelector) ? focused.dataset.rowKey : null;
        grid.update([...rows.values()]);
        const updated = viewport();
        updated.tabIndex = 0;
        updated.setAttribute('role', 'region');
        updated.setAttribute('aria-label', label);
        let nextFocus = focused === previous || focusedId !== null ? updated : null;
        for (const row of updated.querySelectorAll(rowSelector)) {
            const id = row.dataset.rowKey;
            row.tabIndex = 0;
            row.setAttribute('aria-label', 'View details for ' + rows.get(id).name);
            row.setAttribute('aria-haspopup', 'dialog');
            if (id === focusedId) nextFocus = row;
        }
        updated.scrollTo(scrollLeft, scrollTop);
        nextFocus?.focus({ preventScroll: true });
    }

    function checkBottom() {
        if (request || !next || !retry.hidden) return;
        const scroll = viewport();
        if (scroll.clientHeight && scroll.scrollHeight - scroll.scrollTop - scroll.clientHeight <= 60) void load();
    }

    async function load() {
        if (request) return;
        const pending = new AbortController();
        request = pending;
        retry.hidden = true;
        host.setAttribute('aria-busy', 'true');
        feedback.textContent = next ? 'Loading more products…' : 'Loading products…';
        try {
            const response = await fetch(catalogUrl({ after: next }), { cache: 'no-store', signal: pending.signal, headers: { Accept: 'application/json' } });
            if (!response.ok || response.redirected) throw new Error();
            const batch = await response.json();
            if (request !== pending) return;
            if (!Array.isArray(batch.rows) || batch.rows.some(row => typeof row?.id !== 'string' || !/^[1-9][0-9]*$/.test(row.id))
                || (batch.next !== null && (typeof batch.next !== 'string' || batch.next === next))) {
                throw new Error();
            }
            for (const row of batch.rows) rows.set(row.id, row);
            render(next !== null);
            next = batch.next;
            feedback.textContent = next ? '' : rows.size ? 'All products loaded.' : 'No products match these filters.';
        } catch {
            if (request !== pending) return;
            feedback.textContent = next ? 'Could not load more products.' : 'Could not load products.';
            retry.hidden = false;
        } finally {
            if (request === pending) {
                request = null;
                host.removeAttribute('aria-busy');
                requestAnimationFrame(checkBottom);
            }
        }
    }

    function reset(delay = 0) {
        filterVersion++;
        clearTimeout(debounce);
        request?.abort();
        request = null;
        rows.clear();
        next = null;
        retry.hidden = true;
        host.setAttribute('aria-busy', 'true');
        feedback.textContent = 'Loading products…';
        render(false);
        if (delay) debounce = setTimeout(load, delay);
        else void load();
    }

    host.addEventListener('scroll', checkBottom, { capture: true, passive: true });
    host.addEventListener('keydown', event => {
        if (event.defaultPrevented || (event.key !== 'Enter' && event.key !== ' ')) return;
        const row = event.target;
        if (!row.matches(rowSelector)) return;
        event.preventDefault();
        if (!event.repeat) openProduct(row.dataset.rowKey);
    });
    search.addEventListener('input', () => reset(180));
    status.addEventListener('change', () => reset());
    retry.addEventListener('click', () => {
        viewport().focus({ preventScroll: true });
        void load();
    });
    reset();
    return checkBottom;
}
