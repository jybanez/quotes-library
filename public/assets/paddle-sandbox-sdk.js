let initialization = null;

export function prepareSandboxPaddle(token, eventCallback) {
    initialization ??= (async () => {
        if (!window.Paddle) {
            await new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = 'https://cdn.paddle.com/paddle/v2/paddle.js';
                function unavailable() {
                    script.remove();
                    reject(new Error('Paddle Sandbox script unavailable.'));
                }
                script.onload = () => window.Paddle ? resolve() : unavailable();
                script.onerror = unavailable;
                document.head.append(script);
            });
        }
        const sdk = window.Paddle;
        sdk.Environment.set('sandbox');
        sdk.Initialize({ token, checkout: { settings: { displayMode: 'overlay' } }, eventCallback });
        return sdk;
    })().catch(error => {
        initialization = null;
        throw error;
    });
    return initialization;
}
