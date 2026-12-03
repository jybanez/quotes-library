import { el } from './office-form.js';

export function addonCadenceIssue(cadence) {
    return ['conflict', 'unavailable'].includes(cadence?.state) ? cadence.message : '';
}

function addonDescription(addon) {
    const status = addon.status.replaceAll('-', ' ');
    const availability = addon.available ? 'Available for purchase' : 'Unavailable for purchase';
    const limits = addon.minimum != null && addon.maximum != null
        ? ' · Quantity ' + addon.minimum + '–' + addon.maximum
        : '';
    const issue = addonCadenceIssue(addon.cadence);
    return status.charAt(0).toUpperCase() + status.slice(1) + ' · ' + availability + limits + (issue ? '. ' + issue : '');
}

export function createAdminAssignmentPicker(options, assigned, labels, createSearch, createToggle) {
    const content = el('div', null, 'admin-plan-addon-editor');
    const active = options.filter(option => option.status === 'active');
    const activeKeys = new Set(active.map(option => option.key));
    const selected = new Set(assigned.filter(key => activeKeys.has(key)));
    const hiddenAssignments = assigned.filter(key => !activeKeys.has(key));
    const emptyList = el('p');
    emptyList.setAttribute('role', 'status');
    const list = el('ul', null, 'admin-plan-toggle-choices admin-plan-addon-choices');
    list.setAttribute('aria-label', labels.list);
    const clear = el('button', 'Clear selection', 'ui-button ui-button-borderless');
    clear.type = 'button';
    clear.disabled = !selected.size;
    const choices = active.map(option => {
        const item = el('li');
        const toggle = createToggle(item, {
            label: option.label,
            pressed: selected.has(option.key),
            variant: 'ghost',
            leadingDot: true,
            className: 'admin-plan-addon-toggle',
            onChange({ pressed }) {
                if (pressed) selected.add(option.key);
                else selected.delete(option.key);
                clear.disabled = !selected.size;
            },
        });
        list.append(item);
        const searchText = (option.label + ' ' + option.key).toLocaleLowerCase();
        return { item, toggle, searchText };
    });
    clear.addEventListener('click', () => {
        selected.clear();
        for (const choice of choices) choice.toggle.setPressed(false);
        clear.disabled = true;
        search.input.focus();
    });
    function filter(value) {
        const term = value.trim().toLocaleLowerCase();
        let matches = 0;
        for (const { item, searchText } of choices) {
            item.hidden = !searchText.includes(term);
            if (!item.hidden) matches++;
        }
        list.hidden = !matches;
        emptyList.textContent = matches ? '' : term ? labels.noMatch : labels.empty;
    }
    const search = createSearch({ placeholder: labels.search, onChange: filter });
    search.wrap.classList.add('admin-assignment-search');
    search.input.setAttribute('aria-label', labels.search);
    search.clearButton.classList.add('ui-button', 'ui-button-borderless');
    search.clearButton.setAttribute('aria-label', 'Clear search');
    search.bind({ on: (target, event, listener) => target.addEventListener(event, listener) });
    filter('');
    const error = el('p', '', 'form-error');
    error.setAttribute('role', 'alert');
    const tools = el('div', null, 'admin-plan-addon-tools');
    tools.append(search.wrap, clear);
    content.append(el('p', labels.note),
        tools, emptyList, list, error);
    return { content, search, error, assignments: () => [...hiddenAssignments, ...selected] };
}

export function mountAdminPlanAddons(section, loader, createModal, refresh = destination => location.assign(destination)) {
    const endpoint = new URL(section.dataset.adminPlanAddons, location.origin);
    const edit = section.querySelector('[data-edit-plan-addons]');
    const retry = section.querySelector('[data-retry-plan-addons]');
    const status = section.querySelector('[data-plan-addon-status]');
    const empty = section.querySelector('[data-empty-plan-addons]');
    const items = section.querySelector('[data-plan-addon-items]');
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
        const model = await response.json().catch(() => null);
        if (!response.ok) {
            const error = new Error(model?.error || 'The add-ons request failed (HTTP ' + response.status + ').');
            error.status = response.status;
            throw error;
        }
        if (!Array.isArray(model?.addons) || !Array.isArray(model?.assigned) || model.version == null) {
            throw new Error('The plan add-ons response is incomplete.');
        }
        const addons = model.addons.filter(addon => addon.status !== 'retired');
        const visible = new Set(addons.map(addon => addon.key));
        return { ...model, addons, assigned: model.assigned.filter(key => visible.has(key)) };
    }

    async function load() {
        if (loading || opening) return;
        loading = true;
        edit.hidden = retry.hidden = true;
        empty.hidden = items.hidden = true;
        status.textContent = 'Loading add-ons…';
        section.setAttribute('aria-busy', 'true');
        try {
            const { assigned, addons } = await request();
            const selected = new Set(assigned);
            items.replaceChildren();
            for (const addon of addons) {
                if (!selected.has(addon.key)) continue;
                const item = el('li');
                item.append(el('strong', addon.label), el('small', addonDescription(addon)));
                items.append(item);
            }
            items.hidden = items.childElementCount === 0;
            empty.hidden = !items.hidden;
            status.textContent = '';
            edit.hidden = false;
        } catch (error) {
            status.textContent = error.message;
            retry.hidden = false;
        } finally {
            section.removeAttribute('aria-busy');
            loading = false;
        }
    }

    async function open() {
        if (opening || loading) return;
        opening = true;
        edit.disabled = true;
        let modal;
        try {
            const [current, createSearch, createToggle] = await Promise.all([
                request(), loader.get('ui.search'), loader.get('ui.toggle.button'),
            ]);
            status.textContent = '';
            const { content, assignments, search, error } = createAdminAssignmentPicker(current.addons, current.assigned, {
                list: 'Subscription add-ons',
                search: 'Search add-ons',
                noMatch: 'No matching add-ons.',
                empty: 'No subscription add-ons are available to select.',
                note: 'Eligibility applies to new purchases. Catalog status also affects purchase availability.',
            }, createSearch, createToggle);
            let saved = false;
            let refreshAfterClose = false;
            modal = createModal({
                title: 'Edit add-ons',
                content,
                size: 'md',
                initialFocus: search.input,
                workspaceBridge: false,
                actions: [
                    { id: 'cancel', label: 'Cancel', variant: 'secondary' },
                    { id: 'save', label: 'Save', variant: 'primary', busyMessage: 'Saving add-ons…', async onClick() {
                        const body = new FormData();
                        body.set('csrf', document.querySelector('meta[name="csrf-token"]').content);
                        body.set('version', current.version);
                        body.set('assigned', JSON.stringify(assignments()));
                        error.textContent = '';
                        try {
                            await request(body);
                            saved = true;
                            return true;
                        } catch (failure) {
                            if (failure.status === 409 || failure.status === 422) refreshAfterClose = true;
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
                        destination.searchParams.delete('addons');
                        destination.searchParams.set('tab', 'addons');
                        refresh(destination, '[data-edit-plan-addons]');
                    } else if (refreshAfterClose) {
                        void load().then(() => (edit.hidden ? retry : edit).focus({ preventScroll: true }));
                    } else {
                        edit.focus({ preventScroll: true });
                    }
                },
            });
            if (modal.open() === false) throw new Error('The add-ons editor could not open.');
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
