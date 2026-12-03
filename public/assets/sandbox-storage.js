import { reloadWhenSandboxPlanMatches } from './sandbox-activation.js?v=3';

async function storageRequest(csrf, fields) {
    const response = await fetch('/sandbox-billing/?change=storage&modal=1', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf },
        body: new URLSearchParams(fields),
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'Paddle Sandbox could not complete this request.');
    return result;
}

function openStorageModal(createModal, options, submit, totals) {
    return new Promise((resolve, reject) => {
        let result = null;
        const modal = createModal({
            ...options,
            size: 'sm',
            workspaceBridge: false,
            onChange(values, context) {
                options.onChange?.(values, context, modal);
            },
            async onSubmit(values, context) {
                try {
                    result = await submit(values);
                    return true;
                } catch (error) {
                    context.setFormError(error.message);
                    return false;
                }
            },
            onClose() { resolve(result); },
        });
        if (totals) {
            const list = document.createElement('dl');
            list.className = 'sandbox-upgrade-totals';
            for (const [label, value] of Object.entries(totals)) {
                const row = document.createElement('div');
                const term = document.createElement('dt');
                const detail = document.createElement('dd');
                term.textContent = label;
                detail.textContent = value;
                row.append(term, detail);
                list.append(row);
            }
            modal.refs.form.prepend(list);
        }
        if (!modal.open()) {
            modal.destroy();
            reject(new Error('The storage checkout could not open. Try again.'));
        }
    });
}

function storageForm(offers) {
    const sizes = {
        type: 'ui.select', name: 'offer', label: 'Storage size', required: true, searchable: false, clearable: false,
        items: offers.map(offer => ({ value: String(offer.id), label: offer.gb + ' GB · ' + offer.price })),
    };
    let maximum = offers[0].maximum;
    const rows = () => [
        [{ type: 'text', content: 'Test mode. Storage renews monthly with your subscription.' }],
        [sizes],
        [{ type: 'number-stepper', name: 'quantity', label: 'Extra storage units', required: true,
            min: 1, max: maximum, step: 1, decimals: 0 }],
    ];
    return {
        rows: rows(),
        initialValues: { offer: String(offers[0].id), quantity: 1 },
        onChange({ offer, quantity }, { changedFieldName }, modal) {
            if (changedFieldName !== 'offer') return;
            const selected = offers.find(option => String(option.id) === offer);
            if (!selected || selected.maximum === maximum) return;
            maximum = selected.maximum;
            modal.update({ rows: rows(), initialValues: { offer, quantity: Math.min(quantity ?? 1, maximum) } });
            modal.refs.form.querySelector('.ui-form-modal-select-host button')?.focus();
        },
    };
}

export function mountStorageCheckout(trigger, { csrf, uiLoader }) {
    const status = trigger.parentElement.querySelector('[data-media-purchase-status]');
    trigger.addEventListener('click', async () => {
        trigger.disabled = true;
        status.textContent = '';
        let accepted = false;
        try {
            const createModal = await uiLoader.get('ui.form.modal');
            const offers = JSON.parse(trigger.dataset.storageOffers);
            const preview = await openStorageModal(createModal, {
                title: 'Add More Storage',
                ...storageForm(offers),
                submitLabel: 'Review price',
                busyMessage: 'Checking storage price…',
            }, ({ quantity, offer }) => storageRequest(csrf, { intent: 'preview', quantity, offer }));
            if (!preview) return;

            const confirmation = await openStorageModal(createModal, {
                title: 'Confirm Extra Storage',
                rows: [[{ type: 'text', content: preview.scheduled
                    ? `Add ${preview.additionalGB} GB until the scheduled cancellation date.`
                    : `Add ${preview.additionalGB} GB to your subscription.` }]],
                submitLabel: 'Confirm purchase',
                busyMessage: 'Confirming storage purchase…',
            }, () => storageRequest(csrf, { intent: 'confirm', quote: preview.token }), preview.rows);
            if (!confirmation?.ok) return;

            accepted = true;
            status.textContent = 'Purchase accepted. Waiting for your storage allowance to update…';
            if (await reloadWhenSandboxPlanMatches(trigger.dataset.plan, csrf, preview.storageGB)) return;
            status.textContent = 'Purchase accepted. Refresh this page to check your storage allowance.';
        } catch (error) {
            status.textContent = error.message || 'Paddle Sandbox could not open storage checkout.';
        } finally {
            if (!accepted) {
                trigger.disabled = false;
                trigger.focus({ preventScroll: true });
            }
        }
    });
}
