import { el } from './office-form.js';

const historyKey = 'adminProductDetails';
const editorSelector = '[data-admin-open]';

export function createAdminProductOverlay(createModal, mountDetails, openEditorLink, reportError, getAlert) {
    let current = null;
    let lastOrigin = null;
    let restoringHistory = false;
    let queuedOpen;

    function openQueued() {
        const open = queuedOpen;
        queuedOpen = null;
        open?.();
    }

    function show(url, origin, fromHistory = false) {
        if (current || restoringHistory) {
            if (restoringHistory || current.closing()) queuedOpen = () => show(url, origin, fromHistory);
            return;
        }
        const lifetime = new AbortController();
        const content = el('div', null, 'admin-product-overlay');
        const status = el('p');
        status.setAttribute('role', 'status');
        const retry = el('button', 'Retry', 'ui-button');
        retry.type = 'button';
        retry.hidden = true;
        const host = el('div', null, 'admin-product-overlay-workspace');
        content.append(status, retry, host);
        let disposeDetails;
        let child = null;
        let childAction;
        let revision = 0;
        let retryLoad;
        let returning = false;

        function showError(message) {
            status.textContent = message;
            status.classList.toggle('form-error', Boolean(message));
        }

        function focusDetails(focus) {
            const target = host.inert ? retry : host.querySelector(focus) || host.querySelector('[role="tab"][aria-selected="true"]');
            target?.focus({ preventScroll: true });
        }

        function createChild(options) {
            const actions = options.actions?.map(action => {
                if (!action.onClick) return action;
                return {
                    ...action,
                    async onClick(...args) {
                        const pending = Promise.resolve(action.onClick(...args));
                        childAction = pending;
                        try {
                            return await pending;
                        } finally {
                            if (childAction === pending) childAction = null;
                        }
                    },
                };
            });
            const dialog = createModal({
                ...options,
                actions,
                onClose(result) {
                    if (child === dialog) child = null;
                    options.onClose?.(result);
                },
            });
            return {
                ...dialog,
                open() {
                    if (lifetime.signal.aborted || child) return false;
                    child = dialog;
                    const opened = dialog.open();
                    if (opened === false && child === dialog) child = null;
                    return opened;
                },
            };
        }

        async function load(destination, focus, updateRow = false) {
            const request = ++revision;
            retryLoad = () => load(destination, focus, updateRow);
            retry.hidden = true;
            status.classList.remove('form-error');
            status.textContent = 'Loading product details…';
            host.inert = true;
            const rowUpdate = updateRow && origin.refresh().catch(error => {
                if (lifetime.signal.aborted) reportError(error.message);
                return error;
            });
            try {
                const response = await fetch(destination, { cache: 'no-store', signal: lifetime.signal });
                if (response.redirected) throw new Error('Your session changed. Reload the page and sign in again.');
                if (!response.ok) throw new Error('Product details could not load (HTTP ' + response.status + ').');
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const source = page.querySelector('.workspace--product-details');
                const splitter = source?.querySelector('[data-admin-product-splitter]');
                if (!splitter) throw new Error('Product details could not load.');
                if (lifetime.signal.aborted || request !== revision) return;
                source.querySelector('.admin-product-title > a')?.remove();
                source.querySelector('[data-admin-product-notice]')?.remove();
                const replacement = el('div', null, 'admin-product-overlay-layout');
                replacement.append(...source.childNodes);
                disposeDetails?.();
                disposeDetails = null;
                host.replaceChildren(replacement);
                const dispose = await mountDetails(replacement, splitter, createChild, destination.searchParams.get('tab'), refresh);
                if (lifetime.signal.aborted || request !== revision) {
                    dispose();
                    return;
                }
                disposeDetails = dispose;
                status.textContent = '';
                host.inert = false;
                if (focus) focusDetails(focus);
                const rowError = await rowUpdate;
                if (rowError && !lifetime.signal.aborted && request === revision) {
                    showError(rowError.message);
                    retry.hidden = false;
                }
            } catch (error) {
                if (lifetime.signal.aborted || request !== revision) return;
                showError(error.message);
                retry.hidden = false;
            }
        }

        async function refresh(destination, focus, message) {
            if (lifetime.signal.aborted) {
                void origin.refresh().catch(error => reportError(error.message));
                return;
            }
            const next = new URL(destination, location.origin);
            const activeTab = host.firstElementChild?.dataset.activeProductTab;
            if (activeTab && !next.searchParams.has('tab')) next.searchParams.set('tab', activeTab);
            const refreshed = load(next, message ? null : focus, true);
            if (!message) return;
            try {
                const alert = await getAlert();
                if (!lifetime.signal.aborted) {
                    await alert(message, {
                        title: 'Product saved', variant: 'success', workspaceBridge: false, signal: lifetime.signal,
                    });
                }
            } catch (error) {
                if (!lifetime.signal.aborted) reportError(error.message);
            }
            await refreshed;
            if (!lifetime.signal.aborted) focusDetails(focus);
        }

        retry.addEventListener('click', () => void retryLoad?.());
        host.addEventListener('click', event => {
            if (!event.target.closest(editorSelector)) return;
            void openEditorLink(event, { createEditorModal: createChild, onSaved: refresh, signal: lifetime.signal, onError: showError });
        });

        const outer = createModal({
            title: 'Product details',
            content,
            size: 'lg',
            className: 'admin-product-overlay-modal',
            draggable: false,
            workspaceBridge: false,
            async onBeforeClose() {
                lifetime.abort();
                await childAction?.catch(() => {});
                await child?.close();
            },
            onClose() {
                disposeDetails?.();
                outer.destroy();
                current = null;
                origin.restoreFocus();
                if (!returning && history.state?.[historyKey] === url.href) {
                    restoringHistory = true;
                    history.back();
                } else {
                    openQueued();
                }
            },
        });
        if (outer.open() === false) {
            outer.destroy();
            reportError('The product details modal could not open.');
            return;
        }
        lastOrigin = origin;
        current = {
            closing: () => lifetime.signal.aborted || returning,
            close() {
                if (returning) return;
                returning = true;
                void outer.close();
            },
        };
        if (!fromHistory) history.pushState({ ...history.state, [historyKey]: url.href }, '', url);
        void load(url);
    }

    window.addEventListener('popstate', event => {
        const url = event.state?.[historyKey];
        restoringHistory = false;
        if (!url) {
            if (current) current.close();
            else openQueued();
        } else if (lastOrigin) {
            show(new URL(url), lastOrigin, true);
        }
    });
    return show;
}
