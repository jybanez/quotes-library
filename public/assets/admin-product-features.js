import { el } from './office-form.js';

export function mountAdminProductFeatures(section, loader, createModal, refresh = destination => location.assign(destination)) {
    const endpoint = new URL(section.dataset.adminProductFeatures, location.origin);
    const edit = section.querySelector('[data-edit-features]');
    const retry = section.querySelector('[data-retry-features]');
    const status = section.querySelector('[data-feature-status]');
    const storage = section.querySelector('[data-feature-storage]');
    const assignments = section.querySelector('[data-feature-assignments]');
    const empty = section.querySelector('[data-feature-empty]');
    const items = section.querySelector('[data-feature-items]');
    let model;
    let loading = false;
    let opening = false;

    async function request(body) {
        const response = await fetch(endpoint, {
            method: body ? 'POST' : 'GET',
            headers: { Accept: 'application/json' },
            cache: 'no-store',
            body,
        });
        if (response.redirected) throw new Error('Your session changed. Reload the page and sign in again.');
        const result = await response.json().catch(() => null);
        if (!response.ok) {
            throw new Error(result?.error || 'Plan features request failed (HTTP ' + response.status + ').');
        }
        if (!Array.isArray(result?.groups) || !Array.isArray(result?.assigned) || result.version == null
            || result.storage_gb == null) {
            throw new Error('The plan features response is incomplete.');
        }
        return result;
    }

    async function load() {
        if (loading || opening) return;
        loading = true;
        edit.hidden = retry.hidden = true;
        status.textContent = 'Loading plan features…';
        section.setAttribute('aria-busy', 'true');
        try {
            model = await request();
            storage.textContent = model.storage_gb + ' GB';
            storage.hidden = assignments.hidden = false;
            const assigned = new Set(model.assigned);
            items.replaceChildren();
            for (const group of model.groups) {
                for (const reference of group.references) {
                    if (!assigned.has(reference.key)) continue;
                    const item = el('li');
                    item.append(el('strong', reference.label),
                        el('small', group.label + (reference.retired ? ' · Retired' : '')));
                    items.append(item);
                }
            }
            items.hidden = !items.childElementCount;
            empty.hidden = !items.hidden;
            status.textContent = '';
            edit.hidden = false;
        } catch (error) {
            storage.hidden = assignments.hidden = true;
            status.textContent = error.message;
            retry.hidden = false;
        } finally {
            section.removeAttribute('aria-busy');
            loading = false;
        }
    }

    async function open() {
        if (opening || !model) return;
        opening = true;
        edit.disabled = true;
        let modal;
        try {
            const [current, createSearch, createToggle] = await Promise.all([
                request(), loader.get('ui.search'), loader.get('ui.toggle.button'),
            ]);
            status.textContent = '';
            const content = el('div', null, 'admin-feature-editor');
            const allowance = el('input', null, 'ui-input');
            allowance.type = 'number';
            allowance.min = '0';
            allowance.max = '1000000';
            allowance.step = '1';
            allowance.required = true;
            allowance.value = current.storage_gb;
            const label = el('label', 'Included storage (GB)', 'admin-feature-allowance');
            label.append(allowance);

            const list = el('div', null, 'admin-feature-picker');
            const noMatches = el('p');
            noMatches.setAttribute('role', 'status');
            const selected = new Set(current.assigned);
            const groups = [];
            for (const group of current.groups) {
                const fieldset = el('fieldset');
                fieldset.append(el('legend', group.label));
                const options = [];
                for (const reference of group.references) {
                    if (reference.retired && !selected.has(reference.key)) continue;
                    const row = el('div');
                    createToggle(row, {
                        label: reference.label + (reference.retired ? ' (retired)' : ''),
                        pressed: selected.has(reference.key),
                        variant: 'ghost',
                        leadingDot: true,
                        className: 'admin-feature-toggle',
                        onChange({ pressed }) {
                            if (pressed) selected.add(reference.key);
                            else selected.delete(reference.key);
                        },
                    });
                    fieldset.append(row);
                    options.push({ node: row, name: reference.label.toLocaleLowerCase() });
                }
                list.append(fieldset);
                groups.push({ node: fieldset, name: group.label.toLocaleLowerCase(), options });
            }

            function filter(value) {
                const term = value.trim().toLocaleLowerCase();
                let matchCount = 0;
                for (const group of groups) {
                    const matchGroup = group.name.includes(term);
                    let visible = false;
                    for (const option of group.options) {
                        option.node.hidden = !matchGroup && !option.name.includes(term);
                        if (!option.node.hidden) {
                            visible = true;
                            matchCount++;
                        }
                    }
                    group.node.hidden = !visible;
                }
                noMatches.textContent = matchCount ? '' : term ? 'No matching features.' : 'No features are available.';
            }

            const search = createSearch({ placeholder: 'Search the Feature Library', onChange: filter });
            search.input.setAttribute('aria-label', 'Search the Feature Library');
            search.bind({ on: (target, event, listener) => target.addEventListener(event, listener) });
            filter('');
            const error = el('p', '', 'form-error admin-feature-save-error');
            error.setAttribute('role', 'alert');
            content.append(label, search.wrap, noMatches, list, error);
            let saved = false;
            modal = createModal({
                title: 'Edit plan features',
                content,
                size: 'md',
                initialFocus: allowance,
                workspaceBridge: false,
                actions: [
                    { id: 'cancel', label: 'Cancel', variant: 'secondary' },
                    { id: 'save', label: 'Save', variant: 'primary', busyMessage: 'Saving plan features…', async onClick() {
                        if (!allowance.reportValidity()) return false;
                        const body = new FormData();
                        body.set('csrf', document.querySelector('meta[name="csrf-token"]').content);
                        body.set('version', current.version);
                        body.set('storage_gb', allowance.value);
                        body.set('assigned', JSON.stringify([...selected]));
                        error.textContent = '';
                        try {
                            await request(body);
                            saved = true;
                            return true;
                        } catch (failure) {
                            error.textContent = failure.message;
                            return false;
                        }
                    } },
                ],
                onClose() {
                    modal.destroy();
                    opening = false;
                    edit.disabled = false;
                    if (saved) {
                        const destination = new URL(endpoint);
                        destination.searchParams.delete('features');
                        destination.searchParams.set('tab', 'features');
                        refresh(destination, '[data-edit-features]');
                    } else {
                        edit.focus({ preventScroll: true });
                    }
                },
            });
            if (modal.open() === false) throw new Error('The plan features editor could not open.');
        } catch (error) {
            modal?.destroy();
            opening = false;
            edit.disabled = false;
            status.textContent = error.message;
        }
    }

    retry.addEventListener('click', load);
    edit.addEventListener('click', open);
    return load;
}
