(() => {
    const checkout = document.querySelector('[data-sandbox-checkout]');
    if (!checkout) return;

    const buttons = [...checkout.querySelectorAll('[data-checkout-plan], [data-checkout-recovery]')];
    if (!buttons.length) return;
    const recovery = checkout.querySelector('[data-checkout-recovery]');
    const onPricing = checkout.hasAttribute('data-checkout-on-pricing');
    const defaultStatus = checkout.querySelector('[data-checkout-status]');
    let status = defaultStatus;
    let trigger = null;
    let refresh = null;
    let startup = null;
    let activationStarted = false;
    const setBusy = (busy) => buttons.forEach((button) => { button.disabled = busy; });

    async function waitForActivation(plan, feedback, refreshButton) {
        feedback.textContent = 'Payment complete. Waiting for plan activation…';
        try {
            const { reloadWhenSandboxPlanMatches } = await import('./sandbox-activation.js?v=1');
            if (await reloadWhenSandboxPlanMatches(plan, checkout.dataset.csrf)) return;
        } catch {
            // Manual refresh is available if the status component cannot load.
        }
        feedback.textContent = 'Your payment was received. Refresh Pricing to check your plan.';
        refreshButton.hidden = false;
    }

    function handleCheckoutEvent(event) {
        if (event.name === 'checkout.completed') {
            if (refresh) {
                if (activationStarted) return;
                activationStarted = true;
                setBusy(true);
                void waitForActivation(trigger.dataset.checkoutPlan, status, refresh);
            } else {
                status.textContent = 'Checkout completed. Return to Billing to check the updated payment status.';
            }
        } else if (event.name === 'checkout.closed') {
            if (activationStarted) {
                if (!refresh.hidden) refresh.focus({ preventScroll: true });
            } else {
                setBusy(false);
                trigger?.focus({ preventScroll: true });
            }
        } else if (['checkout.error', 'checkout.payment.error'].includes(event.name)) {
            if (activationStarted) return;
            setBusy(false);
            status.textContent = 'Paddle Sandbox reported a checkout error. Try again.';
        }
    }

    async function openCheckout(button) {
        if (startup) return;
        const attempt = { request: new AbortController(), overlay: null };
        startup = attempt;
        trigger = button;
        const action = button.closest('[data-checkout-action]');
        status = action?.querySelector('[data-checkout-status]') ?? defaultStatus;
        refresh = action?.querySelector('[data-checkout-refresh]') ?? null;
        setBusy(true);
        status.textContent = onPricing ? '' : 'Opening Sandbox checkout…';
        const unavailable = 'Sandbox checkout could not open. Try again.';
        let errorMessage = unavailable;
        try {
            if (onPricing) {
                errorMessage = 'The checkout loading screen could not open. Try again.';
                const { prepareHelpers } = await import('./helpers-ui.js?v=0.21.342-navbar');
                const loader = await prepareHelpers('ui.busy.overlay');
                const createBusyOverlay = await loader.get('ui.busy.overlay');
                attempt.overlay = createBusyOverlay({
                    fullscreen: true,
                    visible: false,
                    ariaLabel: 'Opening Sandbox checkout',
                    text: 'Opening Sandbox checkout…',
                    cancel: () => {
                        if (startup !== attempt) return;
                        startup = null;
                        attempt.request.abort();
                        attempt.overlay.destroy();
                        setBusy(false);
                        button.focus({ preventScroll: true });
                    },
                });
                attempt.overlay.show();
                errorMessage = unavailable;
            }
            const { prepareSandboxPaddle } = await import('./paddle-sandbox-sdk.js?v=1');
            const sdk = await prepareSandboxPaddle(checkout.dataset.clientToken, handleCheckoutEvent);
            if (startup !== attempt) return;
            let options;
            if (button === recovery) {
                options = { transactionId: recovery.dataset.checkoutRecovery };
            } else {
                const response = await fetch('/sandbox-billing/', {
                    method: 'POST',
                    headers: { 'X-CSRF-Token': checkout.dataset.csrf },
                    body: new URLSearchParams({ plan: button.dataset.checkoutPlan, ...(checkout.dataset.pricingCountry
                        ? { country: checkout.dataset.pricingCountry } : {}) }),
                    signal: attempt.request.signal,
                });
                options = await response.json();
                if (startup !== attempt) return;
                if (!response.ok) {
                    errorMessage = options.error || unavailable;
                    throw new Error('Sandbox checkout start rejected.');
                }
            }
            attempt.overlay?.destroy();
            sdk.Checkout.open(options);
        } catch {
            if (startup !== attempt) return;
            attempt.overlay?.destroy();
            status.textContent = errorMessage;
            setBusy(false);
            button.focus({ preventScroll: true });
        } finally {
            if (startup === attempt) startup = null;
        }
    }

    checkout.querySelectorAll('[data-checkout-refresh]').forEach((button) => {
        button.addEventListener('click', () => window.location.reload());
    });
    buttons.forEach((button) => {
        button.addEventListener('click', () => openCheckout(button));
    });
    if (recovery) {
        recovery.click();
    } else if (checkout.dataset.autoPlan) {
        buttons.find((button) => button.dataset.checkoutPlan === checkout.dataset.autoPlan)?.click();
    }
})();
