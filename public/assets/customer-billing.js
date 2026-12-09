import { prepareHelpers } from './helpers-ui.js?v=0.21.343-navbar';

(() => {
    const billing = document.querySelector('[data-customer-billing]');
    if (!billing) return;

    const feedback = billing.querySelector('[data-billing-feedback]');
    const csrf = document.querySelector('meta[name="csrf-token"]');
    let invoiceOpen = false;
    let subscriptionBusy = false;
    let paymentButton = null;

    async function withBillingBusy(label, operation) {
        const loader = await prepareHelpers('ui.busy.overlay');
        const createBusyOverlay = await loader.get('ui.busy.overlay');
        const busy = createBusyOverlay({ fullscreen: true, visible: false, ariaLabel: label, text: label + '…' });
        try {
            busy.show();
            return await operation();
        } finally {
            busy.destroy();
        }
    }

    async function subscriptionAction(intent, busyLabel, token = '') {
        return withBillingBusy(busyLabel, async () => {
            const response = await fetch('/index.php?action=billing-subscription', {
                method: 'POST',
                headers: { 'X-CSRF-Token': csrf.content },
                body: new URLSearchParams({ intent, token }),
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.error || 'The billing action could not be completed. Try again.');
            return result;
        });
    }

    async function confirmBilling({ title, message, plainMessage = false, submitLabel, submitVariant, onConfirm }) {
        const loader = await prepareHelpers('ui.form.modal');
        const createModal = await loader.get('ui.form.modal');
        return new Promise((resolve, reject) => {
            let confirmed = false;
            const modal = createModal({
                title, submitLabel, submitVariant, workspaceBridge: false, size: 'sm',
                ...(plainMessage ? { rows: [[{ type: 'text', content: message }]] } : { context: { summary: message } }),
                async onSubmit(values, context) {
                    try {
                        await onConfirm();
                        confirmed = true;
                        return true;
                    } catch (error) {
                        context.setFormError(error.message);
                        return false;
                    }
                },
                onClose() { resolve(confirmed); },
            });
            if (!modal.open()) reject(new Error('The billing confirmation could not open. Try again.'));
        });
    }

    function handlePaymentMethodEvent(event) {
        if (!paymentButton) return;
        if (event.name === 'checkout.completed') {
            feedback.textContent = 'Payment method updated.';
        } else if (event.name === 'checkout.closed') {
            paymentButton.disabled = false;
            paymentButton.focus({ preventScroll: true });
            paymentButton = null;
            subscriptionBusy = false;
        } else if (event.name === 'checkout.error') {
            feedback.textContent = 'Paddle Sandbox could not open the payment method update. Try again.';
            paymentButton.disabled = false;
            paymentButton = null;
            subscriptionBusy = false;
        }
    }

    async function updatePaymentMethod(button) {
        const token = billing.dataset.billingPaddleToken;
        if (!token) throw new Error('Paddle Sandbox payment method updates are unavailable here.');
        const payment = await subscriptionAction('payment-method', 'Preparing payment method update');
        if (payment.amountDue !== null) {
            const confirmed = await confirmBilling({
                title: 'Update payment method',
                message: 'Paddle will collect the overdue balance of ' + payment.amountDue + ' when you confirm payment.',
                submitLabel: 'Continue to payment',
                onConfirm: async () => {},
            });
            if (!confirmed) return;
        }
        const { prepareSandboxPaddle } = await import('./paddle-sandbox-sdk.js?v=same-page-checkout');
        const sdk = await prepareSandboxPaddle(token, handlePaymentMethodEvent);
        paymentButton = button;
        try {
            sdk.Checkout.open({ transactionId: payment.transactionId, settings: { allowLogout: false } });
        } catch (error) {
            paymentButton = null;
            throw error;
        }
    }

    async function cancelSubscription(button) {
        const preview = await subscriptionAction('cancel-preview', 'Checking when your subscription ends');
        await confirmBilling({
            title: 'Cancel subscription?',
            message: 'Your subscription will end on ' + preview.date + ' at the end of your current billing period.',
            plainMessage: true,
            submitLabel: 'Confirm cancellation',
            submitVariant: 'danger',
            async onConfirm() {
                const result = await subscriptionAction('cancel', 'Scheduling cancellation', preview.token);
                const label = billing.querySelector('[data-billing-end-label]');
                const date = billing.querySelector('[data-billing-end-date]');
                if (label && date) {
                    label.textContent = 'Access ends';
                    date.textContent = result.date;
                }
                billing.querySelector('[data-billing-scheduled]').hidden = false;
                const requestDate = billing.querySelector('[data-billing-requested]');
                if (requestDate) {
                    requestDate.textContent = result.requested ?? 'Unavailable';
                    requestDate.hidden = false;
                    billing.querySelector('[data-billing-request-label]').hidden = false;
                }
                billing.querySelector('[data-billing-intent="keep"]').hidden = !result.canKeep;
                feedback.textContent = 'Cancellation scheduled. Access ends on ' + result.date + '.';
                button.hidden = true;
            },
        });
    }

    async function keepSubscription(button) {
        const preview = await subscriptionAction('keep-preview', 'Checking scheduled cancellation');
        await confirmBilling({
            title: 'Keep subscription?',
            message: 'Your subscription will continue and renew automatically. The cancellation scheduled for '
                + preview.date + ' will be removed.',
            submitLabel: 'Confirm keep subscription',
            async onConfirm() {
                const result = await subscriptionAction('keep', 'Restoring renewal', preview.token);
                billing.querySelector('[data-billing-end-label]').textContent = 'Next renewal';
                billing.querySelector('[data-billing-end-date]').textContent = result.date;
                billing.querySelector('[data-billing-request-label]').hidden = true;
                billing.querySelector('[data-billing-requested]').hidden = true;
                billing.querySelector('[data-billing-scheduled]').hidden = true;
                billing.querySelector('[data-billing-intent="cancel"]').hidden = false;
                button.hidden = true;
                feedback.textContent = 'Subscription kept. Next renewal is ' + result.date + '.';
            },
        });
    }

    async function mountStatementIcons() {
        const buttons = billing.querySelectorAll('[data-billing-intent="statement"]');
        if (!buttons.length) return;
        const loader = await prepareHelpers('ui.icons');
        const { createIcon, registerIconPack } = await loader.get('ui.icons');
        // The pinned Helper bundle defines this icon in the repository picker's file pack.
        registerIconPack({
            'files.text': {
                category: 'files',
                viewBox: '0 0 24 24',
                nodes: [
                    { tag: 'path', attrs: { d: 'M14 2H5v20h14V7z M14 2v5h5' } },
                    { tag: 'path', attrs: { d: 'M8 11h8 M8 15h8 M8 19h5' } },
                ],
            },
        });
        for (const button of buttons) {
            button.replaceChildren(createIcon('files.text', { size: 20, decorative: true }));
            button.disabled = false;
        }
    }

    async function showBillingDocument(button) {
        const statement = button.dataset.billingIntent === 'statement';
        const documentTitle = statement ? 'Billing statement' : 'Invoice';
        const documentLabel = documentTitle.toLowerCase();
        const loader = await prepareHelpers('ui.modal');
        const createModal = await loader.get('ui.modal');
        const request = new AbortController();
        const content = document.createElement('div');
        content.className = 'customer-billing-document';
        let loadingTask;
        let renderTask;

        function releaseDocument() {
            renderTask?.cancel();
            renderTask = undefined;
            if (loadingTask) {
                void loadingTask.destroy().catch(() => {});
                loadingTask = undefined;
            }
        }

        const modal = createModal({
            title: documentTitle,
            content,
            size: 'full',
            draggable: false,
            workspaceBridge: false,
            closeWhileBusy: true,
            escapeCloseWhileBusy: true,
            cancelBusy: false,
            busy: true,
            busyMessage: 'Loading ' + documentLabel + '…',
            onBeforeClose() {
                request.abort();
                releaseDocument();
            },
            onClose() {
                modal.destroy();
                invoiceOpen = false;
            },
        });
        modal.refs.body.tabIndex = 0;
        button.focus({ preventScroll: true });
        if (!modal.open()) {
            modal.destroy();
            throw new Error('The billing document modal could not open.');
        }

        let errorMessage = 'The ' + documentLabel + ' could not be loaded. Try again from Billing.';
        try {
            const response = await fetch('/index.php?action=' + (statement ? 'billing-statement' : 'billing-invoice'), {
                method: 'POST',
                headers: { 'X-CSRF-Token': csrf.content },
                body: new URLSearchParams({ transaction: button.dataset.transaction }),
                signal: request.signal,
            });
            if (!response.ok) {
                const result = await response.json().catch(() => ({}));
                if (typeof result.error === 'string' && result.error) errorMessage = result.error;
                throw new Error(errorMessage);
            }
            if (response.headers.get('Content-Type')?.split(';')[0] !== 'application/pdf') {
                errorMessage = 'The ' + documentLabel + ' did not load as a PDF. Try again from Billing.';
                throw new Error(errorMessage);
            }
            const data = await response.arrayBuffer();
            if (request.signal.aborted) return;

            errorMessage = 'The ' + documentLabel + ' PDF could not be displayed. Close this window and try again.';
            const assets = new URL('./pdfjs/6.5.438/', import.meta.url);
            const { getDocument, GlobalWorkerOptions } = await import(new URL('pdf.min.mjs', assets));
            if (request.signal.aborted) return;
            GlobalWorkerOptions.workerSrc = new URL('pdf.worker.min.mjs', assets).href;
            loadingTask = getDocument({
                data,
                cMapUrl: new URL('cmaps/', assets).href,
                standardFontDataUrl: new URL('standard_fonts/', assets).href,
                iccUrl: new URL('iccs/', assets).href,
                wasmUrl: new URL('wasm/', assets).href,
                useWasm: false,
                stopAtErrors: true,
            });
            const pdf = await loadingTask.promise;
            const pages = document.createDocumentFragment();
            const pixelRatio = Math.min(window.devicePixelRatio || 1, 2);

            for (let pageNumber = 1; pageNumber <= pdf.numPages; pageNumber += 1) {
                const page = await pdf.getPage(pageNumber);
                if (request.signal.aborted) return;
                const viewport = page.getViewport({ scale: 1 });
                const scale = Math.min(1.5 * pixelRatio, 2400 / Math.max(viewport.width, viewport.height));
                const renderViewport = page.getViewport({ scale });
                const canvas = document.createElement('canvas');
                canvas.width = Math.ceil(renderViewport.width);
                canvas.height = Math.ceil(renderViewport.height);
                canvas.setAttribute('aria-hidden', 'true');
                renderTask = page.render({ canvas, viewport: renderViewport });
                await renderTask.promise;
                renderTask = undefined;

                const text = await page.getTextContent();
                if (request.signal.aborted) return;
                const pageContent = document.createElement('section');
                pageContent.setAttribute('aria-label', 'Page ' + pageNumber + ' of ' + pdf.numPages);
                const accessibleText = document.createElement('p');
                accessibleText.className = 'customer-billing-document-text';
                accessibleText.textContent = text.items.map(item => item.str ?? '').join(' ');
                pageContent.append(canvas, accessibleText);
                pages.append(pageContent);
                page.cleanup();
            }
            content.append(pages);
        } catch {
            if (request.signal.aborted) return;
            const message = document.createElement('p');
            message.setAttribute('role', 'alert');
            message.textContent = errorMessage;
            content.replaceChildren(message);
        } finally {
            releaseDocument();
            if (!request.signal.aborted) modal.setBusy(false);
        }
    }

    billing.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-billing-intent]');
        if (!button || button.disabled) return;

        if (['payment-method', 'cancel', 'keep'].includes(button.dataset.billingIntent)) {
            if (subscriptionBusy) return;
            subscriptionBusy = true;
            button.disabled = true;
            feedback.textContent = '';
            try {
                if (button.dataset.billingIntent === 'payment-method') {
                    await updatePaymentMethod(button);
                } else if (button.dataset.billingIntent === 'keep') {
                    await keepSubscription(button);
                } else {
                    await cancelSubscription(button);
                }
            } catch (error) {
                feedback.textContent = error.message || 'The billing action could not be completed. Try again.';
            } finally {
                if (!paymentButton) {
                    subscriptionBusy = false;
                    button.disabled = false;
                    if (!button.hidden) button.focus({ preventScroll: true });
                }
            }
            return;
        }

        if (['invoice', 'statement'].includes(button.dataset.billingIntent)) {
            if (invoiceOpen) return;
            invoiceOpen = true;
            feedback.textContent = '';
            try {
                await showBillingDocument(button);
            } catch (error) {
                invoiceOpen = false;
                feedback.textContent = 'The PDF viewer could not be opened.';
                console.error('Quotes Billing PDF viewer:', error);
            }
            return;
        }

        feedback.textContent = '';
        button.disabled = true;
        try {
            const live = button.dataset.billingIntent === 'live-portal';
            const url = await withBillingBusy('Opening Paddle portal', async () => {
                const action = live ? 'billing-live-portal' : 'billing-link';
                const response = await fetch('/index.php?action=' + action, {
                    method: 'POST',
                    headers: { 'X-CSRF-Token': csrf.content },
                    body: live ? undefined : new URLSearchParams({ intent: 'manage' }),
                    cache: 'no-store',
                    redirect: 'error',
                    referrerPolicy: 'no-referrer',
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || !result.url) {
                    throw new Error(result.error || 'The billing link is temporarily unavailable.');
                }
                const overview = new URL(result.url);
                const host = live ? 'customer-portal.paddle.com' : 'sandbox-customer-portal.paddle.com';
                if (overview.origin !== 'https://' + host || overview.username || overview.password) {
                    throw new Error('The billing link is temporarily unavailable.');
                }
                return overview.href;
            });
            // An explicit link navigation is independent of the dashboard form-action policy.
            const portal = document.createElement('a');
            portal.href = url;
            portal.referrerPolicy = 'no-referrer';
            portal.rel = 'noreferrer';
            portal.click();
        } catch (error) {
            feedback.textContent = error.message || 'The billing link is temporarily unavailable.';
        } finally {
            button.disabled = false;
            button.focus({ preventScroll: true });
        }
    });

    mountStatementIcons().catch(error => {
        feedback.textContent = 'The billing statement control could not be loaded.';
        console.error('Quotes Billing statement control:', error);
    });
})();
