import { el } from './office-form.js';

function mountPriceRows(form, overrides) {
    const regions = form.querySelector('[data-price-overrides]');
    const template = form.querySelector('[data-price-override]');
    const empty = form.querySelector('[data-empty-country-prices]');
    const add = form.querySelector('[data-add-price-override]');
    let nextIndex = 0;

    function updateActions() {
        add.disabled = regions.childElementCount >= 250;
        empty.hidden = regions.childElementCount > 0;
    }

    function addRegion(saved) {
        const row = template.content.firstElementChild.cloneNode(true);
        const index = nextIndex++;
        row.setAttribute('aria-label', 'Country price ' + (index + 1));
        for (const field of row.querySelectorAll('[data-override-field]')) {
            field.name = 'overrides[' + index + '][' + field.dataset.overrideField + ']';
        }
        const country = row.querySelector('[data-override-field="countries"]');
        if (saved) {
            const currency = row.querySelector('[data-override-field="currency"]');
            currency.value = saved.unit_price.currency_code;
            const decimals = Number(currency.selectedOptions[0].dataset.decimals);
            row.querySelector('[data-override-field="amount"]').value =
                (Number(saved.unit_price.amount) / 10 ** decimals).toFixed(decimals);
            country.value = saved.country_codes.join(', ');
        }
        row.querySelector('[data-remove-price-override]').addEventListener('click', () => {
            row.remove();
            updateActions();
            add.focus();
        });
        regions.append(row);
        updateActions();
        if (!saved) country.focus();
    }

    add.addEventListener('click', () => addRegion());
    for (const override of overrides) addRegion(override);
    updateActions();
}

export function mountAdminCountryPrices(content, createModal, refresh = destination => location.assign(destination)) {
    const section = content.querySelector('[data-admin-country-pricing]');
    const endpoint = new URL(section.dataset.adminCountryPricing, location.origin);
    const template = section.querySelector('[data-country-price-form]');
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
            const error = new Error(result?.error || 'The country-prices request failed (HTTP ' + response.status + ').');
            error.status = response.status;
            throw error;
        }
        if (result?.version == null || typeof result.editable !== 'boolean') {
            throw new Error('The country-prices response is incomplete.');
        }
        return result;
    }

    for (const trigger of content.querySelectorAll('[data-edit-country-prices]')) {
        trigger.addEventListener('click', async () => {
            if (opening) return;
            opening = true;
            trigger.disabled = true;
            const feedback = trigger.closest('section').querySelector('[data-country-price-error]');
            feedback.hidden = true;
            let modal;
            let reload = false;
            try {
                const state = await request();
                const source = state[trigger.dataset.editCountryPrices];
                let form;
                let error;
                let message;
                if (!state.editable) {
                    message = state.reason || 'Country prices cannot be edited for this product.';
                } else if (!source) {
                    message = 'This pricing version is no longer available. Reload Product Details.';
                } else {
                    form = template.content.firstElementChild.cloneNode(true);
                    error = el('p', '', 'form-error');
                    error.setAttribute('role', 'alert');
                    error.tabIndex = -1;
                    error.hidden = true;
                    const submit = el('button');
                    submit.type = 'submit';
                    submit.hidden = true;
                    form.append(error, submit);
                    form.addEventListener('input', () => { error.hidden = true; });
                    form.addEventListener('click', event => {
                        if (event.target.closest('[data-add-price-override], [data-remove-price-override]')) error.hidden = true;
                    });
                    mountPriceRows(form, source.overrides);
                }
                modal = createModal({
                    title: trigger.dataset.editCountryPrices === 'draft' ? 'Review draft prices' : 'Edit country prices',
                    content: form || el('p', message),
                    size: 'md',
                    workspaceBridge: false,
                    actions: form ? [
                        { id: 'cancel', label: 'Cancel', variant: 'secondary' },
                        { id: 'save', label: 'Save', variant: 'primary', className: 'admin-country-price-save',
                            busyMessage: 'Saving country prices…', async onClick() {
                            if (!form.reportValidity()) return false;
                            const body = new FormData(form);
                            body.set('csrf', document.querySelector('meta[name="csrf-token"]').content);
                            body.set('version', state.version);
                            error.hidden = true;
                            try {
                                await request(body);
                                reload = true;
                                return true;
                            } catch (failure) {
                                reload ||= failure.status >= 500;
                                error.textContent = failure.message;
                                error.hidden = false;
                                error.scrollIntoView({ block: 'nearest' });
                                error.focus({ preventScroll: true });
                                return false;
                            }
                        } },
                    ] : [{ id: 'close', label: 'Close', variant: 'secondary' }],
                    onClose() {
                        modal.destroy();
                        opening = false;
                        trigger.disabled = false;
                        if (reload) {
                            const destination = new URL(endpoint);
                            destination.searchParams.delete('pricing');
                            destination.searchParams.set('tab', 'pricing');
                            refresh(destination, '[data-edit-country-prices="' + trigger.dataset.editCountryPrices + '"]');
                        } else {
                            trigger.focus({ preventScroll: true });
                        }
                    },
                });
                form?.addEventListener('submit', event => {
                    event.preventDefault();
                    modal.refs.footer.querySelector('.admin-country-price-save')?.click();
                });
                if (modal.open() === false) throw new Error('The country-prices editor could not open.');
            } catch (error) {
                modal?.destroy();
                opening = false;
                trigger.disabled = false;
                feedback.textContent = error.message;
                feedback.hidden = false;
            }
        });
    }
}
