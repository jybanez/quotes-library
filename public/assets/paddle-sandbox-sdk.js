let initialization = null;
let activeEnvironment = null;
let onCheckoutEvent = null;

export function prepareSandboxPaddle(token, eventCallback) {
    return preparePaddle('sandbox', token, eventCallback);
}

export function prepareLivePaddle(token, eventCallback) {
    return preparePaddle('live', token, eventCallback);
}

async function preparePaddle(environment, token, eventCallback) {
    if (new URLSearchParams(window.location.search).has('_ptxn')) {
        throw new Error('Use the original payment link to open this checkout.');
    }
    if (!token.startsWith(environment === 'sandbox' ? 'test_' : 'live_')) {
        throw new Error('Paddle token does not match checkout mode.');
    }
    if (initialization && activeEnvironment !== environment) {
        throw new Error('Reload the page before opening a checkout in the other mode.');
    }
    activeEnvironment = environment;
    initialization ??= (async () => {
        if (!window.Paddle) {
            await new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = 'https://cdn.paddle.com/paddle/v2/paddle.js';
                function unavailable() {
                    script.remove();
                    reject(new Error('Paddle Checkout script unavailable.'));
                }
                script.onload = () => window.Paddle ? resolve() : unavailable();
                script.onerror = unavailable;
                document.head.append(script);
            });
        }
        const sdk = window.Paddle;
        if (environment === 'sandbox') sdk.Environment.set('sandbox');
        const settings = { displayMode: 'overlay' };
        if (environment === 'live') Object.assign(settings, { variant: 'multi-page', allowLogout: false });
        sdk.Initialize({ token, checkout: { settings }, eventCallback: (event) => onCheckoutEvent?.(event) });
        return sdk;
    })().catch(error => {
        initialization = null;
        activeEnvironment = null;
        throw error;
    });
    const sdk = await initialization;
    onCheckoutEvent = eventCallback;
    return sdk;
}
