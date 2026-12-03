export function googleSignInAvailable() {
    return document.querySelector('meta[name="quotes-google-auth"]')?.content === 'enabled';
}

export async function startGoogleSignIn(mode, returnTo = location.pathname + location.search) {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!csrf) throw new Error('This session changed. Reload the page and try again.');
    const response = await fetch('/sign-in/google/?step=start', {
        method: 'POST', headers: { 'X-CSRF-Token': csrf },
        body: new URLSearchParams({ mode, return: returnTo }),
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'Google sign-in could not start.');
    if (typeof result.url !== 'string' || !result.url.startsWith('https://accounts.google.com/o/oauth2/v2/auth?')) {
        throw new Error('Google sign-in returned an invalid authorization address.');
    }
    location.assign(result.url);
}
