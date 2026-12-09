import { lockedFeatureUpgrade, upgradeModalOptions } from './locked-feature-upgrade.js?v=saved-cards';
import { prepareHelpers } from './helpers-ui.js?v=0.21.343-navbar';
import { el } from './office-form.js';

let pickerOpen = false;
let toaster;

async function collectionRequest(action, values, save = false) {
    const url = new URL('/', location.href);
    url.searchParams.set('action', action);
    const options = { headers: { Accept: 'application/json' } };
    if (save) {
        options.method = 'POST';
        options.headers['X-CSRF-Token'] = document.querySelector('meta[name="csrf-token"]').content;
        options.body = new URLSearchParams(values);
    } else {
        for (const [key, value] of Object.entries(values)) url.searchParams.set(key, value);
    }
    const response = await fetch(url, options);
    const result = await response.json().catch(() => null);
    if (!response.ok || !result) throw new Error(result?.error || 'The collection request could not be completed.');
    return result;
}

export async function openQuoteCollectionPicker(trigger) {
    if (pickerOpen || !trigger || trigger.hasAttribute('data-auth')) return;
    pickerOpen = true;
    trigger.setAttribute('aria-busy', 'true');
    const status = trigger.closest('.quote-controls').querySelector('[data-quote-save-status]');
    status.textContent = '';
    let modal;
    function close() {
        modal?.destroy();
        pickerOpen = false;
        trigger.focus({ preventScroll: true });
    }
    try {
        const loader = await prepareHelpers('ui.action.modal');
        const createModal = await loader.get('ui.action.modal');
        if (trigger.hasAttribute('data-collections-locked')) {
            modal = createModal({
                title: 'Save to collection',
                ...upgradeModalOptions(lockedFeatureUpgrade('collections'), await loader.get('ui.icons')),
                onClose: close,
            });
        } else {
            const quote_id = trigger.dataset.quoteSave;
            const countLabel = trigger.querySelector('[data-quote-collection-count]');
            const countDescription = document.getElementById('quote-collection-count');
            function showCount(count) {
                const formatted = count.toLocaleString('en-US');
                countLabel.textContent = formatted;
                countLabel.hidden = count === 0;
                countDescription.textContent = 'Saved in ' + formatted + (count === 1 ? ' collection' : ' collections');
            }
            const [{ collections }, createToggle] = await Promise.all([
                collectionRequest('quote-collection-list', { quote_id }),
                loader.get('ui.toggle.button'),
            ]);
            showCount(collections.filter(collection => collection.saved).length);
            if (!toaster) {
                const createToast = await loader.get('ui.toast');
                toaster = createToast({ position: 'top-right', max: 2, workspaceBridge: false });
            }
            const content = el('div', null, 'quote-collection-picker');
            const list = el('ul', null, 'quote-collection-options');
            const empty = el('p', 'No collections yet.');
            empty.hidden = collections.length > 0;
            const error = el('p', '', 'form-error');
            error.setAttribute('role', 'alert');
            content.append(list, empty, error);
            let saving = false;

            function renderOption(collection) {
                const row = el('li');
                let saved = Boolean(collection.saved);
                createToggle(row, {
                    label: collection.name, pressed: saved, variant: 'ghost', className: 'quote-collection-option',
                    onChange({ pressed, button }) {
                        button.setPressed(saved);
                        void save({ collection_id: collection.id, saved: pressed ? '1' : '0' }, updated => {
                            saved = updated.saved;
                            button.setPressed(saved);
                        });
                    },
                });
                return row;
            }

            async function save(values, onSaved, feedback = error) {
                if (saving) return false;
                saving = true;
                feedback.textContent = '';
                content.setAttribute('aria-busy', 'true');
                try {
                    const { collection, count } = await collectionRequest('quote-collection-save', { quote_id, ...values }, true);
                    showCount(count);
                    onSaved(collection);
                    toaster.success(collection.saved ? 'Quote saved to ' + collection.name + '.' : 'Quote removed from ' + collection.name + '.');
                    return true;
                } catch (failure) {
                    feedback.textContent = failure.message;
                    return false;
                } finally {
                    content.removeAttribute('aria-busy');
                    saving = false;
                }
            }

            function openCreate({ event }) {
                if (saving) return;
                const button = event.currentTarget;
                const picker = content.closest('.ui-modal');
                const form = el('form', null, 'quote-collection-create');
                const label = el('label', 'Collection name');
                const name = el('input', null, 'ui-input');
                name.type = 'text';
                name.required = true;
                name.maxLength = 100;
                label.append(name);
                const feedback = el('p', '', 'form-error');
                feedback.setAttribute('role', 'alert');
                form.append(label, feedback);

                const dialog = createModal({
                    title: 'New collection', size: 'sm', content: form, workspaceBridge: false,
                    initialFocus: name,
                    actions: [
                        { id: 'cancel', label: 'Cancel', variant: 'ghost' },
                        {
                            id: 'create', label: 'Create and save', variant: 'primary', className: 'quote-collection-create-submit',
                            onClick() {
                                if (!name.reportValidity()) return false;
                                return save({ name: name.value }, collection => {
                                    list.prepend(renderOption(collection));
                                    empty.hidden = true;
                                }, feedback).then(saved => {
                                    if (!saved) requestAnimationFrame(() => name.focus());
                                    return saved;
                                });
                            },
                        },
                    ],
                    onClose() {
                        dialog.destroy();
                        picker.inert = false;
                        button.focus({ preventScroll: true });
                    },
                });
                form.addEventListener('submit', event => {
                    event.preventDefault();
                    form.closest('.ui-modal').querySelector('.quote-collection-create-submit').click();
                });
                if (dialog.open() === false) {
                    dialog.destroy();
                    error.textContent = 'The new collection dialog could not open.';
                } else {
                    picker.inert = true;
                }
            }

            list.append(...collections.map(renderOption));
            modal = createModal({
                title: 'Save to collection', content, workspaceBridge: false,
                className: 'quote-collection-picker-modal',
                initialFocus: dialog => list.querySelector('button') ?? dialog.querySelector('.is-footer-split-start'),
                actions: [
                    { id: 'new', label: 'New collection', className: 'is-footer-split-start', closeOnClick: false, onClick: openCreate },
                    { id: 'close', label: 'Close' },
                ],
                onClose: close,
            });
        }
        if (modal.open() === false) throw new Error('The collection picker could not open.');
    } catch (error) {
        close();
        status.textContent = error.message;
    } finally {
        trigger.removeAttribute('aria-busy');
    }
}
