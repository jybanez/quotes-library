import { addonCadenceIssue, createAdminAssignmentPicker } from './admin-plan-addons.js?v=10';
import { el } from './office-form.js';

const pickerLabels = {
    list: 'Subscription plans',
    search: 'Search subscription plans',
    noMatch: 'No matching subscription plans.',
    empty: 'No subscription plans are available to select.',
    note: 'Assignments apply to new purchases. Plan and add-on availability still apply.',
};

export function mountAdminAddonSubscriptionPlans(section, loader, createModal) {
    const endpoint = new URL(section.dataset.adminAddonPlans, location.origin);
    const edit = section.querySelector('[data-edit-addon-plans]');
    const status = section.querySelector('[data-addon-plans-status]');
    const empty = section.querySelector('[data-addon-plans-empty]');
    const list = section.querySelector('[data-addon-plans-items]');
    let opening = false;

    async function request(body) {
        const response = await fetch(endpoint, {
            method: body ? 'POST' : 'GET', headers: { Accept: 'application/json' }, cache: 'no-store', body,
        });
        if (response.redirected) throw new Error('Your session changed. Reload the page and sign in again.');
        const model = await response.json().catch(() => null);
        if (!response.ok) {
            const error = new Error(model?.error || 'The subscription plans request failed.');
            error.status = response.status;
            throw error;
        }
        if (!Array.isArray(model?.plans) || !Array.isArray(model?.assigned)
            || (model.editable !== false && typeof model.revision !== 'string')) {
            throw new Error('The subscription plans response is incomplete.');
        }
        return model;
    }

    function render(model) {
        const assigned = new Set(model.assigned);
        const rows = model.plans.filter(plan => assigned.has(plan.key)).map(plan => {
            const row = el('li');
            row.append(el('strong', plan.label));
            return row;
        });
        list.replaceChildren(...rows);
        list.hidden = rows.length === 0;
        empty.hidden = rows.length !== 0;
        edit.hidden = model.editable === false;
        status.textContent = model.editable === false
            ? model.reason || 'This add-on is unavailable for editing.'
            : addonCadenceIssue(model.cadence);
    }

    function showFailure(failure) {
        if (failure.status === 404) {
            render({ plans: [], assigned: [], editable: false, reason: failure.message });
        } else {
            status.textContent = failure.message;
        }
    }

    async function refresh() {
        try {
            render(await request());
        } catch (failure) {
            showFailure(failure);
        }
    }

    edit?.addEventListener('click', async () => {
        if (opening) return;
        opening = true;
        edit.disabled = true;
        status.textContent = '';
        let modal;
        try {
            const [current, createSearch, createToggle] = await Promise.all([
                request(), loader.get('ui.search'), loader.get('ui.toggle.button'),
            ]);
            render(current);
            if (current.editable === false) {
                opening = false;
                edit.disabled = false;
                status.focus({ preventScroll: true });
                return;
            }
            const { content, assignments, search, error } = createAdminAssignmentPicker(
                current.plans, current.assigned, pickerLabels, createSearch, createToggle
            );
            const issue = addonCadenceIssue(current.cadence);
            if (issue) content.prepend(el('p', issue, 'form-error'));
            let stale = false;
            let saved = null;
            modal = createModal({
                title: 'Edit Subscription Plans',
                content,
                size: 'md',
                initialFocus: search.input,
                workspaceBridge: false,
                actions: [
                    { id: 'cancel', label: 'Cancel', variant: 'secondary' },
                    { id: 'save', label: 'Save', variant: 'primary', className: 'admin-addon-plans-save',
                        busyMessage: 'Saving subscription plans…', async onClick() {
                        if (stale) return false;
                        const body = new FormData();
                        body.set('csrf', document.querySelector('meta[name="csrf-token"]').content);
                        body.set('revision', current.revision);
                        body.set('assigned', JSON.stringify(assignments()));
                        error.textContent = '';
                        try {
                            saved = await request(body);
                            return true;
                        } catch (failure) {
                            stale = failure.status === 409;
                            error.textContent = failure.message;
                            if (stale) {
                                requestAnimationFrame(() => {
                                    const save = modal.refs.footer.querySelector('.admin-addon-plans-save');
                                    if (save) save.disabled = true;
                                });
                            }
                            return false;
                        }
                    } },
                ],
                async onClose() {
                    modal.destroy();
                    if (saved) render(saved);
                    else if (stale) await refresh();
                    opening = false;
                    edit.disabled = false;
                    (edit.hidden ? status : edit).focus({ preventScroll: true });
                },
            });
            if (modal.open() === false) throw new Error('The subscription plans editor could not open.');
        } catch (failure) {
            modal?.destroy();
            opening = false;
            edit.disabled = false;
            showFailure(failure);
            (edit.hidden ? status : edit).focus({ preventScroll: true });
        }
    });
}
