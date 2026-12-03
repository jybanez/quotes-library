import { el, enableSubmit } from './office-form.js';

export async function startCustomerKeys({ request, uiLoader, showError }) {
    const createModal = await uiLoader.get('ui.action.modal');
    const form = document.querySelector('#key-create');
    const list = document.querySelector('#key-list');
    const feedback = document.querySelector('#key-feedback');
    let reveal;

    function clearSecret() {
        if (reveal) reveal.value = '';
        reveal = undefined;
    }
    window.addEventListener('pagehide', clearSecret);

    function showSecret(key) {
        const content = el('div', null, 'office-form');
        const label = el('label', 'New API key');
        reveal = el('textarea');
        reveal.readOnly = true;
        reveal.autocomplete = 'off';
        reveal.spellcheck = false;
        reveal.rows = 3;
        reveal.value = key;
        label.append(reveal);
        content.append(el('p', 'Save this key securely. It is shown only once.'), label);
        try {
            const modal = createModal({
                title: 'API key created',
                content,
                actions: [{ id: 'done', label: 'Done', variant: 'primary' }],
                onClose() { clearSecret(); modal.destroy(); },
            });
            if (modal.open() === false) throw new Error('The Helper API key modal did not open.');
        } catch (error) {
            clearSecret();
            throw error;
        }
    }

    function confirmRevocation(item) {
        const content = el('div');
        const error = el('p', null, 'form-error');
        error.setAttribute('role', 'alert');
        content.append(el('p', 'Requests using ' + item.label + ' will be denied immediately.'), error);
        const modal = createModal({
            title: 'Revoke API key',
            content,
            autoBusy: true,
            actions: [
                { id: 'cancel', label: 'Cancel', variant: 'ghost' },
                { id: 'revoke', label: 'Confirm revoke', variant: 'danger', async onClick() {
                    try {
                        const body = new FormData();
                        body.set('id', item.id);
                        await request('key-revoke', { body });
                        feedback.textContent = 'API key revoked.';
                        await refresh().catch(showError);
                        return true;
                    } catch (failure) {
                        error.textContent = failure.message;
                        return false;
                    }
                } },
            ],
            onClose() { modal.destroy(); },
        });
        modal.open();
    }

    async function refresh() {
        const { keys } = await request('key-list');
        if (!keys.length) {
            list.replaceChildren(el('p', 'No API keys yet.'));
            return;
        }
        const table = el('table');
        const header = table.createTHead().insertRow();
        for (const title of ['Label', 'Prefix', 'Status', 'Created (UTC)', 'Expires (UTC)', 'Limit/min', 'Action']) {
            const cell = el('th', title);
            cell.scope = 'col';
            header.append(cell);
        }
        const rows = table.createTBody();
        for (const item of keys) {
            const row = rows.insertRow();
            for (const text of [item.label, item.prefix, item.status, item.created_at, item.expires_on || '—', item.rate_limit_per_minute]) {
                row.insertCell().textContent = text;
            }
            const actions = row.insertCell();
            if (!item.revoked_at) {
                const revoke = el('button', 'Revoke');
                revoke.type = 'button';
                revoke.addEventListener('click', () => {
                    try {
                        confirmRevocation(item);
                    } catch (error) {
                        showError(error);
                    }
                });
                actions.append(revoke);
            }
        }
        list.replaceChildren(table);
    }

    enableSubmit(form, async body => {
        const result = await request('key-create', { body });
        form.reset();
        try {
            showSecret(result.key);
        } finally {
            await refresh().catch(showError);
        }
    });
    form.querySelector('button').disabled = false;
    await refresh();
}
