const status = document.querySelector('#live-payment-status');
try {
    if (!status?.dataset.clientToken.startsWith('live_') || !window.Paddle) {
        throw new Error('Paddle Checkout is unavailable.');
    }
    // In production, Paddle.js opens the server-authorized _ptxn payment link on initialization.
    window.Paddle.Initialize({
        token: status.dataset.clientToken,
        checkout: { settings: { displayMode: 'overlay', variant: 'multi-page', allowLogout: false } },
        eventCallback(event) {
            if (event.name === 'checkout.completed') {
                status.textContent = 'Payment submitted. Your plan updates once Quotes verifies the payment.';
            } else if (event.name === 'checkout.closed') {
                status.textContent = 'Checkout closed. Reopen your payment link to try again.';
            } else if (event.name === 'checkout.error') {
                status.textContent = 'Checkout could not open. Reopen your payment link to retry.';
            }
        },
    });
} catch (error) {
    if (status) status.textContent = 'Checkout could not open. Reopen your payment link to retry.';
}
