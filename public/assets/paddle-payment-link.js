const status = document.querySelector('#paddle-payment-status');
try {
    const { environment, clientToken, allowLogout } = status.dataset;
    const sandbox = environment === 'sandbox';
    if (!window.Paddle || (!sandbox && environment !== 'live')
        || !clientToken.startsWith(sandbox ? 'test_' : 'live_')) {
        throw new Error('Paddle Checkout is unavailable.');
    }
    if (sandbox) window.Paddle.Environment.set('sandbox');
    // Paddle opens the _ptxn already validated by Quotes before it included this script.
    window.Paddle.Initialize({
        token: clientToken,
        checkout: { settings: { displayMode: 'overlay', variant: 'multi-page', allowLogout: allowLogout === '1' } },
        eventCallback(event) {
            if (event.name === 'checkout.completed') {
                status.textContent = 'Payment submitted. Check Billing for the verified result.';
            } else if (event.name === 'checkout.closed') {
                status.textContent = 'Checkout closed. Reopen your payment link to try again.';
            } else if (event.name === 'checkout.error') {
                status.textContent = 'Checkout could not open. Reopen your payment link to retry.';
            }
        },
    });
} catch {
    if (status) status.textContent = 'Checkout could not open. Reopen your payment link to retry.';
}
