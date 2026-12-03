export function mountAdminPlanCapabilities(root, createToggle, onSaved, reload = () => location.reload()) {
    const readonly = root.hasAttribute('data-readonly');
    const list = root.querySelector('ul');
    const retry = root.querySelector('[data-retry-capabilities]');
    const status = root.querySelector('[data-capabilities-status]');
    const error = root.querySelector('[data-capabilities-error]');
    const controls = new Map();
    let confirmed;
    let desired;
    let saving = false;
    let failed = null;
    let lastChanged;

    for (const card of list.children) {
        const { capability: key, label, enabled } = card.dataset;
        const host = card.querySelector('[data-capability-control]');
        const toggle = createToggle(host, {
            label: enabled === 'true' ? 'On' : 'Off',
            ariaLabel: label, pressed: enabled === 'true', disabled: readonly,
            size: 'sm', leadingDot: true,
            onChange({ pressed }) {
                if (failed) {
                    render(confirmed);
                    return;
                }
                if (pressed) desired.add(key);
                else desired.delete(key);
                lastChanged = controls.get(key).button;
                render(desired);
                void save();
            },
        });
        const button = host.querySelector('button');
        controls.set(key, { toggle, button, label: button.querySelector('.ui-toggle-button__label') });
    }
    if (readonly) return;
    confirmed = new Set([...controls].filter(([, control]) => control.toggle.getPressed()).map(([key]) => key));
    desired = new Set(confirmed);

    function render(selection) {
        for (const [key, { toggle, button, label }] of controls) {
            toggle.setPressed(selection.has(key));
            label.textContent = selection.has(key) ? 'On' : 'Off';
            if (failed) button.setAttribute('aria-disabled', 'true');
            else button.removeAttribute('aria-disabled');
        }
    }

    function sameSelection() {
        return confirmed.size === desired.size && [...confirmed].every(key => desired.has(key));
    }

    async function save() {
        if (saving || (!failed && sameSelection())) return;
        const requested = failed?.selection ?? new Set(desired);
        saving = true;
        failed = null;
        retry.hidden = true;
        render(desired);
        status.textContent = 'Saving capabilities…';
        error.textContent = '';
        try {
            const form = new FormData();
            form.set('csrf', document.querySelector('meta[name="csrf-token"]').content);
            form.set('capabilities', JSON.stringify([...controls.keys()].filter(key => requested.has(key))));
            form.set('version', root.dataset.planVersion);
            const response = await fetch(root.dataset.adminPlanCapabilities, {
                method: 'POST', headers: { Accept: 'application/json' }, body: form,
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || !result?.ok || !Number.isInteger(result.version)) {
                failed = { selection: requested, reload: result?.reload === true };
                throw new Error(result?.error || 'Could not save capabilities. Try again.');
            }
            root.dataset.planVersion = result.version;
            confirmed = requested;
            onSaved(result.copy);
            if (sameSelection()) status.textContent = 'Capabilities saved.';
        } catch (failure) {
            failed ??= { selection: requested, reload: false };
            render(confirmed);
            error.textContent = failure.message;
            status.textContent = '';
            retry.textContent = failed.reload ? 'Reload Product Details' : 'Retry';
            retry.hidden = false;
        } finally {
            saving = false;
        }
        if (!failed && !sameSelection()) void save();
    }

    retry.addEventListener('click', () => {
        if (failed?.reload) {
            reload();
            return;
        }
        if (document.activeElement === retry) lastChanged?.focus({ preventScroll: true });
        void save();
    });
}
