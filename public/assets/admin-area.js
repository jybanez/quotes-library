import { showAuthFeedback } from './auth-modals.js?v=0.21.343-navbar';
import { prepareHelpers } from './helpers-ui.js?v=0.21.343-navbar';
import { mountAdminProductCards } from './admin-product-cards.js?v=1';
import { createAdminProductOverlay } from './admin-product-overlay.js?v=2';
import { mountAdminProductFeatures } from './admin-product-features.js?v=2';
import { mountAdminPlanAddons } from './admin-plan-addons.js?v=10';
import { mountAdminAddonSubscriptionPlans } from './admin-addon-subscription-plans.js?v=9';
import { mountAdminCountryPrices } from './admin-country-prices.js?v=2';
import { mountAdminProductCopy, refreshAdminProductCopyRevisions } from './admin-product-copy.js?v=3';
import { mountAdminPlanCapabilities } from './admin-plan-capabilities.js?v=3';
import { mountAdminDiscountMembers } from './admin-discount-members.js?v=complimentary-targeting';

async function withAdminSaveBusy(loader, text, save) {
    const createBusy = await loader.get('ui.busy.overlay');
    const busy = createBusy({ fullscreen: true, visible: false, ariaLabel: text, text: text + '…' });
    try {
        busy.show();
        return await save();
    } finally {
        busy.destroy();
    }
}

async function showDiscountSaveAlert(loader, reportError, message, title, variant) {
    try {
        const alert = await loader.get('ui.dialog.alert');
        await alert(message, { title, variant, workspaceBridge: false });
    } catch (error) {
        reportError(message + ' ' + error.message);
    }
}

function mountDiscountTargetingSave(form, loader, reportError) {
    let saving = false;
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving) return;
        saving = true;
        const button = event.submitter;
        if (button) button.disabled = true;
        try {
            await withAdminSaveBusy(loader, 'Saving targeting', async () => {
                const body = new FormData(form);
                body.set('intent', 'targets');
                const response = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json' }, body });
                if (response.redirected) throw new Error('Your session changed. Reload the page and sign in again.');
                const result = await response.json();
                if (!response.ok || !result.ok) throw new Error(result.error || 'Campaign targeting could not be saved.');
                const destination = new URL(result.location, location.origin);
                if (destination.origin !== location.origin || destination.pathname !== '/dashboard/') {
                    throw new Error('Targeting was saved. Reload the page to see it.');
                }
                location.assign(destination);
            });
        } catch (error) {
            await showDiscountSaveAlert(loader, reportError, error.message, 'Could not save targeting', 'danger');
        } finally {
            if (button) button.disabled = false;
            saving = false;
        }
    });
}

export async function mountAdminEditors(workspace, loader, reportError) {
    const createModal = await loader.get('ui.action.modal');
    const editSettings = workspace.querySelector('[data-admin-settings-edit]');
    if (editSettings) {
        const { createIcon } = await loader.get('ui.icons');
        editSettings.append(createIcon('actions.edit', { size: 18, decorative: true }));
    }
    let opening = false;
    let modal = null;
    let toaster;

    async function notifySaved(message) {
        toaster ??= (await loader.get('ui.toast'))({ position: 'top-right', max: 1, workspaceBridge: false });
        toaster.success(message);
    }

    const notice = workspace.querySelector('[data-admin-settings-notice]');
    if (notice) {
        void notifySaved(notice.content.textContent).then(() => notice.remove()).catch(error => reportError(error.message));
    }

    async function confirmAdministrator(form) {
        const createPasswordField = await loader.get('ui.password');
        return new Promise((resolve, reject) => {
            const prompt = document.createElement('form');
            prompt.className = 'office-form';
            const label = document.createElement('label');
            label.htmlFor = 'server-configuration-password';
            label.textContent = 'Current administrator password';
            const fieldHost = document.createElement('div');
            const feedback = document.createElement('p');
            feedback.className = 'form-error';
            feedback.setAttribute('role', 'alert');
            feedback.hidden = true;
            const nativeSubmit = document.createElement('button');
            nativeSubmit.type = 'submit';
            nativeSubmit.hidden = true;
            prompt.append(label, fieldHost, feedback, nativeSubmit);
            const password = createPasswordField(fieldHost, {
                id: label.htmlFor,
                name: 'confirm_password',
                ariaLabel: label.textContent,
                autocomplete: 'current-password',
                required: true,
            });
            let token = null;
            let submitting = false;

            async function unlock() {
                if (submitting || !prompt.reportValidity()) return false;
                submitting = true;
                showAuthFeedback(feedback, '');
                try {
                    const url = new URL(form.action);
                    url.searchParams.set('unlock', '1');
                    const response = await fetch(url, {
                        method: 'POST', headers: { Accept: 'application/json' },
                        body: new URLSearchParams({
                            csrf: form.elements.namedItem('csrf').value,
                            confirm_password: password.getValue(),
                        }),
                    });
                    if (response.redirected) throw new Error('Your session changed. Reload the page and sign in again.');
                    const result = await response.json();
                    if (!response.ok || typeof result.token !== 'string') {
                        throw new Error(result.error || 'The password could not be verified.');
                    }
                    token = result.token;
                    return true;
                } catch (error) {
                    showAuthFeedback(feedback, error.message);
                    return false;
                } finally {
                    password.setValue('');
                    password.setVisible(false);
                    submitting = false;
                }
            }

            const confirmation = createModal({
                title: 'Confirm administrator password',
                size: 'sm',
                content: prompt,
                workspaceBridge: false,
                initialFocus: () => password.input,
                actions: [
                    { id: 'cancel', label: 'Cancel', variant: 'secondary' },
                    { id: 'unlock', label: 'Continue', variant: 'primary', className: 'admin-unlock-button', onClick: unlock },
                ],
                onClose() {
                    password.setValue('');
                    password.destroy();
                    confirmation.destroy();
                    resolve(token);
                },
            });
            prompt.addEventListener('submit', event => {
                event.preventDefault();
                // Use the modal action so pending verification uses its busy state.
                confirmation.refs.footer.querySelector('.admin-unlock-button')?.click();
            });
            if (confirmation.open() === false) {
                password.destroy();
                confirmation.destroy();
                reject(new Error('The administrator password modal could not open.'));
            }
        });
    }

    async function openEditor(template, createEditorModal = createModal, onSaved) {
        if (!template) throw new Error('The editor could not load.');
        const content = document.createElement('div');
        content.append(template.content.cloneNode(true));
        const form = content.querySelector('form:not([data-admin-paddle-form])');
        const occurrence = form?.querySelector('[data-discount-occurrence]');
        if (occurrence) {
            const intervals = form.elements.namedItem('intervals');
            const intervalLabel = intervals.closest('label');
            occurrence.addEventListener('change', () => {
                const recurring = occurrence.value === '1';
                intervals.disabled = !recurring;
                intervalLabel.hidden = !recurring;
            });
        }
        const paddleForms = content.querySelectorAll('[data-admin-paddle-form]');
        for (const paddleForm of paddleForms) {
            paddleForm.addEventListener('submit', async event => {
                event.preventDefault();
                const button = paddleForm.querySelector('button[type="submit"]');
                const errorMessage = paddleForm.querySelector('[data-admin-paddle-error]');
                button.disabled = true;
                showAuthFeedback(errorMessage, '');
                try {
                    const response = await fetch(paddleForm.action, {
                        method: 'POST', headers: { Accept: 'application/json' }, body: new FormData(paddleForm),
                    });
                    if (response.redirected || !response.headers.get('content-type')?.includes('application/json')) {
                        throw new Error('Your session changed. Reload the page and sign in again.');
                    }
                    const result = await response.json();
                    if (!response.ok || !result.ok) throw new Error(result.error || 'Paddle linkage could not be saved.');
                    location.assign(paddleForm.action);
                } catch (error) {
                    showAuthFeedback(errorMessage, error.message);
                } finally {
                    button.disabled = false;
                }
            });
        }
        const productPricing = form?.hasAttribute('data-product-pricing');
        const addonTypePicker = form?.querySelector('[data-addon-type-picker]');
        const createSelect = addonTypePicker ? await loader.get('ui.select') : null;
        const feedback = document.createElement('p');
        feedback.className = 'form-error';
        feedback.setAttribute('role', 'alert');
        feedback.hidden = true;
        form?.append(feedback);
        const tabHost = content.querySelector('[data-admin-editor-tabs]');
        const unlockToken = tabHost ? await confirmAdministrator(form) : null;
        if (tabHost && !unlockToken) return;
        const tabs = tabHost ? await mountServerTabs(tabHost, form, feedback, loader, unlockToken) : null;
        let saving = false;
        let refreshOnClose = null;
        let confirmation;

        async function submit(keepOpen = false) {
            if (saving) return false;
            if (!form.reportValidity()) return false;
            saving = true;
            showAuthFeedback(feedback, '');
            try {
                const body = new FormData(form);
                if (onSaved) body.set('product_overlay', '1');
                if (unlockToken) body.set('unlock_token', unlockToken);
                if (keepOpen) body.set('keep_open', '1');
                const save = async () => {
                    const response = await fetch(form.action, {
                        method: 'POST', headers: { Accept: 'application/json' }, body,
                    });
                    if (response.redirected) throw new Error('Your session changed. Reload the page and sign in again.');
                    const result = await response.json();
                    if (!response.ok || !result.ok) throw new Error(result.error || 'The changes could not be saved.');
                    return result;
                };
                const result = form.hasAttribute('data-admin-discount-save')
                    ? await withAdminSaveBusy(loader, 'Saving campaign', save) : await save();
                const destination = new URL(result.location, location.origin);
                if (destination.origin !== location.origin || destination.pathname !== '/dashboard/') {
                    throw new Error('The changes were saved. Reload the page to see them.');
                }
                if (keepOpen) {
                    form.elements.namedItem('version').value = result.version;
                    form.elements.namedItem('runtime_version').value = result.runtime_version;
                    tabs.resetAfterSave(body);
                    refreshOnClose = destination;
                    void notifySaved(result.notice).catch(error => reportError(error.message));
                    return true;
                }
                refreshOnClose = onSaved ? destination : null;
                confirmation = result.notice;
                if (!onSaved) location.assign(destination);
                return true;
            } catch (error) {
                const cadenceError = form.querySelector('[data-addon-cadence-error]:not([hidden])');
                if (form.hasAttribute('data-admin-discount-save')) {
                    await showDiscountSaveAlert(loader, reportError, error.message, 'Could not save campaign', 'danger');
                } else if (cadenceError?.textContent.trim() === error.message) {
                    cadenceError.focus();
                } else {
                    showAuthFeedback(feedback, error.message);
                }
                return false;
            } finally {
                saving = false;
            }
        }

        const editor = createEditorModal({
            title: template.dataset.title,
            size: tabs || paddleForms.length || template.dataset.size === 'lg' ? 'lg' : 'md',
            content,
            workspaceBridge: false,
            actions: tabs ? [
                { id: 'close', label: 'Close', variant: 'secondary' },
                { id: 'save', label: 'Save', variant: 'primary', className: 'admin-save-in-place',
                    closeOnClick: false, onClick: () => submit(true) },
                { id: 'save-close', label: 'Save and Close', variant: 'secondary', onClick: () => submit() },
            ] : form ? [
                { id: 'cancel', label: 'Cancel', variant: 'secondary' },
                { id: 'save', label: template.dataset.saveLabel, variant: 'primary', className: 'admin-editor-save', onClick: () => submit() },
            ] : [{ id: 'close', label: 'Close', variant: 'secondary' }],
            onClose() {
                tabs?.destroy();
                addonType?.destroy();
                editor.destroy();
                if (modal === editor) modal = null;
                if (refreshOnClose) {
                    if (onSaved) onSaved(refreshOnClose, confirmation);
                    else location.assign(refreshOnClose);
                }
            },
        });
        const addonType = productPricing
            ? mountProductPricing(form, createSelect, () => showAuthFeedback(feedback, ''))
            : null;
        const testMail = content.querySelector('[data-admin-test-mail]');
        let openingTestMail = false;
        testMail?.addEventListener('click', async () => {
            if (openingTestMail) return;
            openingTestMail = true;
            try {
                const alert = await loader.get('ui.dialog.alert');
                if (editor.getState().open) openTestMail(createModal, alert, content, form, unlockToken);
            } catch (error) {
                showAuthFeedback(feedback, error.message);
            } finally {
                openingTestMail = false;
            }
        });
        modal = editor;
        if (form) {
            const nativeSubmit = document.createElement('button');
            nativeSubmit.type = 'submit';
            nativeSubmit.hidden = true;
            form.append(nativeSubmit);
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (tabs) {
                    editor.refs.footer.querySelector('.admin-save-in-place')?.click();
                    return;
                }
                if (onSaved) {
                    editor.refs.footer.querySelector('.admin-editor-save')?.click();
                    return;
                }
                if (await submit()) await editor.close();
            });
        }
        if (editor.open() === false) {
            tabs?.destroy();
            addonType?.destroy();
            editor.destroy();
            modal = null;
            throw new Error('The Helper editor modal could not open.');
        }
    }

    async function openEditorLink(event, { createEditorModal, onSaved, signal, onError = reportError } = {}) {
        const link = event.target.closest('a[data-admin-open]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (opening || modal) return;
        opening = true;
        onError('');
        try {
            const response = await fetch(link.href, { signal });
            if (response.redirected) throw new Error('Your session changed. Reload the page and sign in again.');
            if (!response.ok) throw new Error('The editor could not load (HTTP ' + response.status + ').');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (signal?.aborted) return;
            const focus = '[data-admin-open][href="' + CSS.escape(link.getAttribute('href')) + '"]';
            await openEditor(page.querySelector('template[data-admin-editor]'), createEditorModal,
                onSaved && ((destination, message) => onSaved(destination, focus, message)));
        } catch (error) {
            if (!signal?.aborted) onError(error.message);
        } finally {
            opening = false;
        }
    }
    workspace.addEventListener('click', openEditorLink);

    const discountDetails = workspace.querySelector('[data-admin-discount-splitter]');
    if (discountDetails) {
        const targeting = workspace.querySelector('#discount-targeting');
        if (targeting) mountDiscountTargetingSave(targeting, loader, reportError);
        const [{ createIcon }] = await Promise.all([loader.get('ui.icons'), mountAdminDiscountDetails(discountDetails, loader)]);
        mountAdminDiscountMembers(discountDetails.querySelector('[data-discount-members-pane]'),
            workspace.querySelector('[data-discount-member-selection]'), loader, createModal, createIcon);
    }

    const productTabs = workspace.querySelector('[data-admin-products-tabs]');
    const productDetails = workspace.querySelector('[data-admin-product-splitter]');
    if (productDetails) {
        await mountAdminProductDetails(workspace, productDetails, loader, createModal, new URLSearchParams(location.search).get('tab'));
    }
    if (productTabs) {
        const showProduct = createAdminProductOverlay(createModal,
            (root, host, factory, tab, refresh) => mountAdminProductDetails(root, host, loader, factory, tab, refresh),
            openEditorLink, reportError, () => loader.get('ui.dialog.alert'));
        const [createTabs, reorderLoader] = await Promise.all([loader.get('ui.tabs'), prepareHelpers('ui.reorder.groups')]);
        const createReorderGroups = await reorderLoader.get('ui.reorder.groups');
        const channels = [...productTabs.querySelectorAll('[data-admin-products-channel]')].map(template => ({
            id: template.dataset.adminProductsChannel,
            label: template.dataset.label,
            content: template.content.firstElementChild,
        }));
        const actions = workspace.querySelectorAll('[data-admin-product-action]');
        const lists = new Map();
        const activeId = productTabs.dataset.activeChannel;
        function activate(channel, id) {
            for (const action of actions) action.hidden = action.dataset.adminProductAction !== id;
            const url = new URL(location.href);
            url.searchParams.set('tab', id);
            history.replaceState(history.state, '', url);
            if (!channel.content.hasAttribute('data-catalog-url')) return;
            if (!lists.has(id)) {
                lists.set(id, mountAdminProductCards(channel.content, channel.label, createReorderGroups, showProduct));
            }
            requestAnimationFrame(lists.get(id));
        }
        createTabs(productTabs, {
            variant: 'attached',
            ariaLabel: 'Product channels',
            activeId,
            tabs: channels,
            onChange: activate,
        });
        activate(channels.find(channel => channel.id === activeId), activeId);
    }
    const initialEditor = workspace.querySelector('template[data-admin-editor]');
    if (initialEditor) await openEditor(initialEditor);
    const discountFeedback = workspace.querySelector('template[data-admin-discount-feedback]');
    if (discountFeedback) {
        const { title, variant } = discountFeedback.dataset;
        const message = discountFeedback.content.textContent.trim();
        discountFeedback.remove();
        await showDiscountSaveAlert(loader, reportError, message, title, variant);
    }
}

async function mountAdminDiscountDetails(host, loader) {
    const [createSplitter, createToggle] = await Promise.all(['ui.splitter', 'ui.toggle.button'].map(name => loader.get(name)));
    const details = host.querySelector('[data-discount-details-pane]');
    const offers = host.querySelector('[data-discount-offers-pane]');
    const members = host.querySelector('[data-discount-members-pane]');
    const readonly = offers.querySelector('.admin-discount-offers')?.hasAttribute('data-readonly');
    for (const item of offers.querySelectorAll('[data-discount-offer]')) {
        const input = item.querySelector('input');
        createToggle(item.querySelector('[data-discount-offer-toggle]'), {
            label: item.dataset.label,
            pressed: item.dataset.pressed === 'true',
            disabled: readonly,
            leadingDot: true,
            className: 'admin-discount-offer-toggle',
            onChange({ pressed }) { input.disabled = readonly || !pressed; },
        });
    }

    const narrow = matchMedia('(max-width: 760px)');
    const layout = () => ({ orientation: narrow.matches ? 'vertical' : 'horizontal' });
    const settings = { chrome: false, panePadding: 0, minRatio: .22, maxRatio: .72 };
    const targeting = members ? document.createElement('div') : offers;
    if (members) targeting.className = 'admin-discount-splitter';
    const detailsLayout = () => ({ ...layout(), initialRatio: members ? (narrow.matches ? .40 : .37) : .52 });
    const targetingLayout = () => ({ ...layout(), initialRatio: narrow.matches ? .50 : .40 });
    const splitter = createSplitter(host, { ...settings, ...detailsLayout(), paneA: details, paneB: targeting });
    const targetSplitter = members && createSplitter(targeting, {
        ...settings, ...targetingLayout(), paneA: offers, paneB: members,
    });
    narrow.addEventListener('change', () => {
        splitter.update(detailsLayout());
        targetSplitter?.update(targetingLayout());
    });
}

async function mountAdminProductDetails(workspace, host, loader, createModal, requestedTab, refresh) {
    const [createSplitter, createTabs, createInlineTextarea, createToggle] = await Promise.all(
        ['ui.splitter', 'ui.tabs', 'ui.inline.textarea', 'ui.toggle.button'].map(name => loader.get(name))
    );
    const summary = workspace.querySelector('[data-admin-product-summary]').content.firstElementChild;
    const tabs = [...workspace.querySelectorAll('[data-admin-product-tab]')].map(template => ({
        id: template.dataset.adminProductTab,
        label: template.dataset.label,
        content: template.content,
    }));
    const details = document.createElement('div');
    details.className = 'admin-product-detail-tabs';
    const copyContent = tabs.find(tab => tab.id === 'details').content.querySelector('[data-admin-product-copy]');
    const mountCopy = () => {
        const copy = details.querySelector('[data-admin-product-copy]:not([data-copy-mounted])');
        if (copy) {
            mountAdminProductCopy(copy, createInlineTextarea);
            copy.dataset.copyMounted = '';
        }
    };
    const pricing = tabs.find(tab => tab.id === 'pricing').content;
    if (pricing.querySelector('[data-admin-country-pricing]')) mountAdminCountryPrices(pricing, createModal, refresh);
    const addonPlans = tabs.find(tab => tab.id === 'subscription-plans')?.content.querySelector('[data-admin-addon-plans]');
    if (addonPlans) mountAdminAddonSubscriptionPlans(addonPlans, loader, createModal);
    const tabLoaders = new Map();
    for (const [id, selector, mount] of [
        ['features', '[data-admin-product-features]', mountAdminProductFeatures],
        ['addons', '[data-admin-plan-addons]', mountAdminPlanAddons],
    ]) {
        const content = tabs.find(tab => tab.id === id)?.content.querySelector(selector);
        if (content) tabLoaders.set(id, mount(content, loader, createModal, refresh));
    }
    const activeId = tabs.some(tab => tab.id === requestedTab) ? requestedTab : 'details';
    workspace.dataset.activeProductTab = activeId;
    const tabControl = createTabs(details, {
        variant: 'attached',
        ariaLabel: 'Product details sections',
        activeId,
        tabs,
        onChange(_tab, id) {
            workspace.dataset.activeProductTab = id;
            details.querySelector('[aria-selected="true"]')?.focus({ preventScroll: true });
            if (id === 'details') mountCopy();
            void tabLoaders.get(id)?.();
        },
    });
    const narrow = matchMedia('(max-width: 700px)');
    const layoutOptions = () => ({
        orientation: narrow.matches ? 'vertical' : 'horizontal',
        initialRatio: narrow.matches ? .38 : .36,
    });
    const splitter = createSplitter(host, {
        paneA: summary, paneB: details, chrome: false, panePadding: 0,
        minRatio: .26, maxRatio: .65, ...layoutOptions(),
    });
    const capabilities = summary.querySelector('[data-admin-plan-capabilities]');
    if (capabilities) {
        mountAdminPlanCapabilities(capabilities, createToggle,
            fields => refreshAdminProductCopyRevisions(copyContent, fields),
            refresh && (() => refresh(location.href, '[data-retry-capabilities]')));
    }
    if (activeId === 'details') mountCopy();
    const resize = () => splitter.update(layoutOptions());
    narrow.addEventListener('change', resize);
    void tabLoaders.get(activeId)?.();
    return () => {
        narrow.removeEventListener('change', resize);
        tabControl.destroy();
        splitter.destroy();
    };
}

function mountProductPricing(form, createSelect, onTypeChange) {
    const storage = form.elements.namedItem('storage_gb');
    if (!storage) return;
    const storageField = form.querySelector('[data-addon-storage]');
    const subtype = form.elements.namedItem('sub_kind');
    const picker = form.querySelector('[data-addon-type-picker]');
    const cadenceError = form.querySelector('[data-addon-cadence-error]');
    function updateStorage() {
        const isStorage = subtype.value === 'storage';
        storage.required = isStorage;
        storage.min = isStorage ? '1' : '0';
        storageField.querySelector('span').textContent = isStorage ? 'Storage (GB)' : 'Storage (GB, optional)';
        if (cadenceError) cadenceError.hidden = !isStorage;
    }

    updateStorage();
    if (!picker) return null;
    const items = [
        { value: 'storage', label: 'Storage' },
    ];
    return createSelect(picker, items, {
        ariaLabel: 'Add-on type',
        searchable: false,
        clearable: false,
        placeholder: 'Unclassified',
        selected: subtype.value || [],
        onChange(value) {
            subtype.value = value;
            updateStorage();
            onTypeChange();
        },
    });
}

function openTestMail(createModal, alert, content, settingsForm, unlockToken) {
    const form = content.querySelector('[data-admin-mail-form]').content.firstElementChild.cloneNode(true);
    let sent = false;

    async function send() {
        if (!form.reportValidity()) return false;
        try {
            const url = new URL(settingsForm.action);
            url.searchParams.set('test_mail', '1');
            const body = new FormData(form);
            body.set('csrf', settingsForm.elements.namedItem('csrf').value);
            body.set('version', settingsForm.elements.namedItem('version').value);
            body.set('unlock_token', unlockToken);
            const response = await fetch(url, { method: 'POST', headers: { Accept: 'application/json' }, body });
            if (response.redirected) throw new Error('Your session changed. Reload the page and sign in again.');
            const result = await response.json();
            if (!response.ok || !result.ok) throw new Error(result.error || 'The test message could not be sent.');
            sent = true;
            return true;
        } catch (error) {
            await alert(error.message, { title: 'Test email failed', variant: 'error', workspaceBridge: false });
            return false;
        }
    }

    const modal = createModal({
        title: 'Send Test Mail',
        size: 'md',
        content: form,
        workspaceBridge: false,
        initialFocus: () => form.elements.namedItem('recipient'),
        actions: [
            { id: 'cancel', label: 'Cancel', variant: 'secondary' },
            { id: 'send', label: 'Send', variant: 'primary', className: 'admin-send-test-mail', busyMessage: 'Sending test email…', onClick: send },
        ],
        onClose() {
            modal.destroy();
            if (sent) {
                void alert('The SMTP server accepted the test email.', {
                    title: 'Test email sent', variant: 'success', workspaceBridge: false,
                });
            }
        },
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        modal.refs.footer.querySelector('.admin-send-test-mail')?.click();
    });
    if (modal.open() === false) {
        modal.destroy();
        throw new Error('The test mail dialog could not open.');
    }
}

async function mountServerTabs(host, form, feedback, loader, unlockToken) {
    const [createTabs, createPasswordField] = await Promise.all([loader.get('ui.tabs'), loader.get('ui.password')]);
    const sections = Array.from(host.children);
    const fields = Array.from(host.querySelectorAll('[data-admin-secret]'), container => {
        const { adminSecret: name, label } = container.dataset;
        const id = 'server-' + name;
        const caption = document.createElement('label');
        caption.htmlFor = id;
        caption.textContent = label;
        let revealed = '';
        let attempt = 0;
        const field = createPasswordField(container, {
            id, name, ariaLabel: label, autocomplete: 'off',
            placeholder: container.hasAttribute('data-saved') ? 'Saved' : '',
            showLabel: 'Show ' + label,
            hideLabel: 'Hide ' + label,
            async onToggle(visible, control) {
                const current = ++attempt;
                if (!visible) {
                    if (revealed && control.getValue() === revealed) control.setValue('');
                    revealed = '';
                    return;
                }
                if (control.getValue() || !container.hasAttribute('data-saved')) return;
                showAuthFeedback(feedback, '');
                try {
                    const url = new URL(form.action);
                    url.searchParams.set('reveal', name);
                    const response = await fetch(url, {
                        method: 'POST', headers: { Accept: 'application/json' },
                        body: new URLSearchParams({
                            csrf: form.elements.namedItem('csrf').value,
                            version: form.elements.namedItem('version').value,
                            unlock_token: unlockToken,
                        }),
                    });
                    const result = await response.json();
                    if (current !== attempt || !form.isConnected || control.getValue()) return;
                    if (!response.ok || typeof result.value !== 'string') throw new Error(result.error || 'The saved value could not be loaded.');
                    revealed = result.value;
                    control.setValue(revealed);
                } catch (error) {
                    if (current !== attempt || !form.isConnected) return;
                    control.update({ visible: false });
                    showAuthFeedback(feedback, error.message);
                }
            },
        });
        field.input.maxLength = name === 'google_client_secret' ? 512 : 1024;
        field.input.spellcheck = false;
        container.prepend(caption);
        form.addEventListener('formdata', ({ formData }) => {
            if (revealed && formData.get(name) === revealed) formData.set(name, '');
        });
        return { field, container, name };
    });
    const tabs = createTabs(host, {
        variant: 'attached',
        ariaLabel: 'System settings sections',
        tabs: sections.map(section => ({
            id: section.dataset.adminTab,
            label: section.dataset.adminTab,
            render(panel) {
                for (const item of sections) item.hidden = item !== section;
                panel.append(...sections);
            },
        })),
        onChange() {
            for (const { field } of fields) {
                if (field.isVisible()) field.setVisible(false);
            }
            host.querySelector('[role="tab"][aria-selected="true"]')?.focus({ preventScroll: true });
        },
    });
    return {
        resetAfterSave(body) {
            const removePassword = form.elements.namedItem('smtp_remove_password');
            const smtpRemove = form.querySelector('[data-smtp-remove]');
            const removeSaved = body.get('smtp_remove_password') === '1';
            for (const { field, container, name } of fields) {
                const saved = (name !== 'smtp_password' || !removeSaved)
                    && (Boolean(body.get(name)) || container.hasAttribute('data-saved'));
                container.toggleAttribute('data-saved', saved);
                field.setVisible(false);
                field.update({ value: '', placeholder: saved ? 'Saved' : '' });
                if (name === 'smtp_password') smtpRemove.hidden = !saved;
            }
            removePassword.checked = false;
            form.elements.namedItem('catalog_file').value = '';
        },
        destroy() {
            for (const { field } of fields) {
                field.setValue('');
                field.destroy();
            }
            tabs.destroy();
        },
    };
}
