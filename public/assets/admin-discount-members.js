export function mountAdminDiscountMembers(pane, selection, loader, createModal, createIcon) {
    const environment = pane.querySelector('[data-discount-members-environment]');
    const list = pane.querySelector('[data-discount-member-list]');
    const feedback = pane.querySelector('[data-discount-members-feedback]');
    const sentinel = pane.querySelector('[data-discount-members-sentinel]');
    const retry = pane.querySelector('[data-discount-members-retry]');
    const addMember = pane.querySelector('[data-discount-add-member]');
    const additions = pane.querySelector('[data-discount-member-additions]');
    const assigned = new Set(selection?.value.match(/\d+/g) ?? []);
    const original = new Set(assigned);
    const staged = new Map();
    const loaded = new Map();
    const endpoint = new URL(pane.dataset.membersUrl, location.origin);
    let after = '';
    let pending;
    const observer = new IntersectionObserver(([entry]) => {
        if (entry.isIntersecting) void load();
    }, { root: pane, rootMargin: '0px 0px 70px' });

    async function request(view, params, signal) {
        const url = new URL(endpoint);
        url.searchParams.set('member_view', view);
        for (const [key, value] of Object.entries(params)) {
            if (value) url.searchParams.set(key, value);
        }
        const response = await fetch(url, { signal, headers: { Accept: 'application/json' } });
        if (response.redirected) throw new Error('Your session changed. Reload the page and sign in again.');
        const result = await response.json();
        if (!response.ok || !Array.isArray(result.rows)) throw new Error(result.error || 'Could not load campaign members.');
        return result;
    }

    function memberRow(member, type) {
        const picker = type === 'picker';
        const row = document.createElement(picker ? 'div' : 'li');
        if (picker) row.className = 'admin-discount-picker-row';
        const identity = document.createElement('div');
        const name = document.createElement('strong');
        name.textContent = member.name || member.email;
        identity.append(name);
        if (member.name) {
            const email = document.createElement('small');
            email.textContent = member.email;
            identity.append(email);
        }
        if (!picker) {
            const status = document.createElement('small');
            status.textContent = member.redeemed ? 'Redeemed' : 'Not used';
            if (member.redemptions > 1) status.textContent += ' ×' + member.redemptions;
            if (member.redeemedAt) status.textContent += ' · ' + member.redeemedAt.slice(0, 16) + ' UTC';
            if (type === 'addition') status.textContent += ' · Unsaved';
            if (type === 'list' && member.selected && !assigned.has(member.id)) status.textContent += ' · Removal pending';
            identity.append(status);
        }
        row.append(identity);

        if (selection && (type !== 'list' || member.selected || assigned.has(member.id))) {
            const button = document.createElement('button');
            button.type = 'button';
            const updateButton = () => {
                const active = assigned.has(member.id);
                button.className = active ? 'ui-button' : 'ui-button ui-button-primary';
                const label = active ? 'Remove' : 'Add';
                button.setAttribute('aria-label', label + ' ' + name.textContent);
                if (active && !picker) {
                    button.classList.add('ui-button-icon', 'admin-discount-member-remove');
                    button.title = label;
                    button.replaceChildren(createIcon('actions.close', { size: 16, decorative: true }));
                } else {
                    button.textContent = label;
                }
            };
            updateButton();
            button.addEventListener('click', () => {
                const status = picker ? row.closest('.admin-discount-member-picker').querySelector('[data-discount-picker-feedback]') : feedback;
                if (assigned.has(member.id)) {
                    assigned.delete(member.id);
                    staged.delete(member.id);
                } else {
                    if (assigned.size >= 500) {
                        status.textContent = 'Choose up to 500 members for this campaign.';
                        return;
                    }
                    assigned.add(member.id);
                    if (!original.has(member.id)) staged.set(member.id, member);
                }
                selection.value = [...assigned].join(', ');
                if (picker) status.textContent = '';
                renderSelection();
                if (picker) updateButton();
            });
            row.append(button);
        }
        return row;
    }

    function renderAdditions() {
        additions?.replaceChildren(...[...staged.values()].filter(member => !loaded.has(member.id)).map(member => memberRow(member, 'addition')));
    }

    function renderSelection() {
        list.replaceChildren(...[...loaded.values()].map(member => memberRow(member, 'list')));
        renderAdditions();
        if (!pending && retry.hidden) renderEmptyMessage();
    }

    function renderEmptyMessage() {
        feedback.textContent = loaded.size || staged.size ? '' : pane.dataset.selectedEligibility === 'true'
            ? 'No members have been added.' : 'No redemptions yet.';
    }

    async function load() {
        if (pending || after === null) return;
        const job = new AbortController();
        pending = job;
        observer.unobserve(sentinel);
        retry.hidden = true;
        feedback.textContent = 'Loading members…';
        try {
            const batch = await request('list', { environment: environment?.value, after }, job.signal);
            if (pending !== job) return;
            for (const member of batch.rows) {
                if (!loaded.has(member.id)) list.append(memberRow(member, 'list'));
                loaded.set(member.id, member);
            }
            after = batch.next;
            renderAdditions();
            renderEmptyMessage();
            if (after) observer.observe(sentinel);
        } catch (error) {
            if (pending !== job) return;
            feedback.textContent = error.message;
            retry.hidden = false;
        } finally {
            if (pending === job) pending = null;
        }
    }

    addMember?.addEventListener('click', async () => {
        addMember.disabled = true;
        try {
            const createVirtualList = await loader.get('ui.virtual.list');
            const content = pane.querySelector('[data-discount-member-picker]').content.firstElementChild.cloneNode(true);
            openDiscountMemberPicker(content, createModal, createVirtualList, request, member => memberRow(member, 'picker'), addMember);
        } catch (error) {
            feedback.textContent = error.message;
            addMember.disabled = false;
        }
    });

    environment?.addEventListener('change', () => {
        pending?.abort();
        pending = null;
        after = '';
        loaded.clear();
        list.replaceChildren();
        renderAdditions();
        void load();
    });
    retry.addEventListener('click', () => void load());
    void load();
}

function openDiscountMemberPicker(content, createModal, createVirtualList, request, renderItem, opener) {
    const form = content.querySelector('form');
    const input = form.elements.namedItem('member_query');
    const feedback = content.querySelector('[data-discount-picker-feedback]');
    const retry = content.querySelector('[data-discount-picker-retry]');
    const host = content.querySelector('[data-discount-picker-list]');
    let term = '';
    let after = '';
    let pending;
    let closed = false;
    let rows = [];
    const nearEnd = ({ end }) => end >= rows.length - 7;
    const directory = createVirtualList(host, [], {
        ariaLabel: 'Member directory', chrome: false, rowHeight: 62,
        emptyText: '', renderItem,
        onRangeChange(range) {
            if (nearEnd(range) && retry.hidden) void load();
        },
    });
    const resize = new ResizeObserver(() => directory.update(rows, { height: host.clientHeight }));

    async function load() {
        if (closed || pending || after === null) return;
        const job = new AbortController();
        pending = job;
        retry.hidden = true;
        feedback.textContent = 'Loading members…';
        try {
            const batch = await request('search', { member_query: term, after }, job.signal);
            if (pending !== job) return;
            rows.push(...batch.rows);
            after = batch.next;
            directory.setItems(rows);
            feedback.textContent = rows.length ? '' : 'No matching members.';
        } catch (error) {
            if (pending !== job) return;
            feedback.textContent = error.message;
            retry.hidden = false;
        } finally {
            if (pending === job) {
                pending = null;
                if (after && retry.hidden && nearEnd(directory.getState().range)) queueMicrotask(load);
            }
        }
    }

    function search() {
        const value = input.value.trim();
        if (value === term) return;
        pending?.abort();
        pending = null;
        term = value;
        after = '';
        rows = [];
        directory.setItems(rows);
        void load();
    }
    form.addEventListener('submit', event => { event.preventDefault(); search(); });
    input.addEventListener('search', search);
    retry.addEventListener('click', () => void load());

    function dispose() {
        closed = true;
        pending?.abort();
        pending = null;
        resize.disconnect();
        directory.destroy();
    }

    const modal = createModal({
        title: 'Add Member', content, size: 'lg', className: 'admin-discount-picker-modal', workspaceBridge: false,
        actions: [{ id: 'done', label: 'Done', variant: 'primary' }],
        onClose() {
            dispose();
            modal.destroy();
            opener.disabled = false;
            opener.focus({ preventScroll: true });
        },
    });
    if (modal.open() === false) {
        dispose();
        modal.destroy();
        throw new Error('The member picker could not open.');
    }
    resize.observe(host);
    input.focus();
    void load();
}
