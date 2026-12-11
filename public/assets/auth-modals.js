import { prepareHelpers } from './helpers-ui.js?v=0.21.343-navbar';
import { quotationIcon } from './quotation-brand.js?v=835.3';
import { googleSignInAvailable, startGoogleSignIn } from './google-auth.js?v=1';

const googleButtonOptions = {
    id: 'google-sign-in',
    label: 'Sign in with Google',
    variant: 'secondary',
    className: 'quotation-google-sign-in is-footer-split-start',
    icon: '<img src="/assets/google-sign-in.svg" alt="" width="14" height="14">',
    closeOnClick: false,
};
const googleNotice = () => googleSignInAvailable()
    ? ' Google sign-in can fill in a missing display name or photo from your Google profile. Both may appear with your public reflections.'
    : ' Google sign-in is not configured yet.';
const lastSignInEmailKey = 'quotes-library:last-sign-in-email';

function lastSignInEmail() {
    try {
        return localStorage.getItem(lastSignInEmailKey) ?? '';
    } catch {
        return '';
    }
}

function rememberSignInEmail(email) {
    try {
        localStorage.setItem(lastSignInEmailKey, email.trim());
    } catch {
        // Signing in must still work when browser storage is unavailable.
    }
}

function registrationForm(createPasswordField) {
    const form = document.createElement('form');
    form.className = 'ui-form-modal-form';
    const icon = document.createElement('img');
    icon.className = 'quotation-auth-icon';
    icon.alt = '';
    icon.width = 130;
    icon.height = 130;
    icon.src = quotationIcon;
    form.append(icon);
    const notice = document.createElement('p');
    notice.textContent = 'Your display name and profile photo appear with your reflections. Use a password of at least 12 characters.' + googleNotice();
    form.append(notice);
    for (const [name, labelText, type, autocomplete] of [
        ['full_name', 'Display Name', 'text', 'nickname'],
        ['email', 'Email', 'email', 'email'],
        ['password', 'Password', 'password', 'new-password'],
        ['confirm_password', 'Confirm password', 'password', 'new-password'],
    ]) {
        const label = document.createElement('label');
        label.textContent = labelText;
        if (type === 'password') {
            const group = document.createElement('div');
            group.className = 'ui-field-group';
            const field = document.createElement('div');
            const id = 'register-' + name;
            label.htmlFor = id;
            group.append(label, field);
            const password = createPasswordField(field, {
                id, name, autocomplete, required: true, ariaLabel: labelText,
                showLabel: name === 'password' ? 'Show password' : 'Show password confirmation',
                hideLabel: name === 'password' ? 'Hide password' : 'Hide password confirmation',
                onChange(value, { input }) {
                    // The Helper rewrites the input value when toggling, which resets the native length error.
                    input.setCustomValidity(value.length > 0 && value.length < input.minLength ? 'Use at least 12 characters.' : '');
                },
            });
            password.input.minLength = 12;
            form.append(group);
            continue;
        }
        label.className = 'ui-field-group';
        const input = document.createElement('input');
        input.className = 'ui-input';
        input.name = name;
        input.type = type;
        input.autocomplete = autocomplete;
        input.required = true;
        if (name === 'full_name') input.maxLength = 150;
        if (name === 'email') input.maxLength = 254;
        label.append(input);
        form.append(label);
    }
    const submit = document.createElement('button');
    submit.type = 'submit';
    submit.hidden = true;
    form.append(submit);
    return form;
}

async function submitAuth(action, body, token) {
    const response = await fetch('/?action=' + action, {
        method: 'POST',
        headers: { 'X-CSRF-Token': token },
        body,
    });
    const result = await response.json();
    if (!response.ok || !result.ok) {
        throw new Error(result.error || 'Request returned HTTP ' + response.status + '.');
    }
}

export function showAuthFeedback(target, message, retry) {
    target.textContent = message;
    target.hidden = !message;
    if (retry) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'button';
        button.textContent = 'Try again';
        button.addEventListener('click', () => { button.disabled = true; void retry(); });
        target.append(' ', button);
    }
}

async function openPasswordReset(trigger, email, token) {
    const loader = await prepareHelpers('ui.action.modal');
    const createModal = await loader.get('ui.action.modal');
    const form = document.createElement('form');
    form.className = 'ui-form-modal-form';
    const label = document.createElement('label');
    label.className = 'ui-field-group';
    label.textContent = 'Email address';
    const input = document.createElement('input');
    Object.assign(input, { type: 'email', name: 'email', value: email, maxLength: 254,
        required: true, autocomplete: 'email', className: 'ui-input' });
    label.append(input);
    const feedback = document.createElement('p');
    feedback.setAttribute('role', 'status');
    feedback.hidden = true;
    const submit = document.createElement('button');
    submit.type = 'submit';
    submit.className = 'ui-button ui-button-primary';
    submit.textContent = 'Send reset link';
    form.append(label, submit, feedback);
    const request = new AbortController();
    const modal = createModal({
        title: 'Forgot password', content: form, size: 'sm', workspaceBridge: false,
        initialFocus: 'input[name=email]',
        actions: [{ id: 'close', label: 'Close' }],
        onClose() {
            request.abort();
            modal.destroy();
            trigger.focus({ preventScroll: true });
        },
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submit.disabled) return;
        submit.disabled = true;
        showAuthFeedback(feedback, 'Sending reset link…');
        try {
            const response = await fetch('/reset-password/', {
                method: 'POST',
                headers: { 'X-CSRF-Token': token, Accept: 'application/json' },
                body: new URLSearchParams({ intent: 'request', email: input.value }),
                signal: request.signal,
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || 'Could not request a reset link. Try again.');
            label.hidden = true;
            submit.hidden = true;
            showAuthFeedback(feedback, 'If there’s a Quotes Library customer account for that email, you’ll receive a reset link shortly.');
            feedback.tabIndex = -1;
            feedback.focus();
        } catch (error) {
            if (!request.signal.aborted) {
                showAuthFeedback(feedback, error.message);
                submit.disabled = false;
            }
        }
    });
    if (!modal.open()) {
        modal.destroy();
        throw new Error('The password reset form could not open. Try again.');
    }
}

export function bindAuthModals({ onSignedIn, reportError, focusTarget = control => control }) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    const canSignIn = token && document.querySelector('[data-auth="sign-in"]');
    const canRegister = token && document.querySelector('[data-auth="register"]');
    if (!canSignIn && !canRegister) return;

    let opening = false;
    let showing = false;
    let queuedAction;
    let signedIn = false;
    let afterSignIn;

    async function refreshSignedInPage(trigger) {
        try {
            const response = await fetch(location.href, { cache: 'no-store', redirect: 'error' });
            if (!response.ok && response.status !== 403) {
                throw new Error('Page update returned HTTP ' + response.status + '.');
            }
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const csrf = page.querySelector('meta[name="csrf-token"]')?.content;
            if (!csrf) throw new Error('The signed-in page did not provide a session token.');
            const continuation = await onSignedIn(page, csrf, trigger);
            reportError('');
            if (typeof continuation === 'function') {
                if (showing) afterSignIn = continuation;
                else continuation();
            }
        } catch (error) {
            reportError('Signed in, but this page could not update. ' + error.message, () => refreshSignedInPage(trigger));
            console.error('Quotes sign-in page update:', error);
        }
    }

    async function open(action, trigger) {
        if (signedIn || (action === 'sign-in' ? !canSignIn : action !== 'register' || !canRegister)) return;
        if (opening) {
            if (showing) queuedAction = [action, trigger];
            return;
        }
        opening = true;
        try {
            const component = action === 'register' ? 'ui.action.modal' : 'ui.form.modal.login';
            const uiLoader = await prepareHelpers(component);
            // Require the approved icon before opening either Helper modal.
            const icon = new Image();
            icon.src = quotationIcon;
            try {
                await icon.decode();
            } catch (error) {
                throw new Error('The Quotes Library form icon could not load.', { cause: error });
            }
            let googleOpening = false;
            let showGoogleError = reportError;
            const googleAction = {
                ...googleButtonOptions, disabled: !googleSignInAvailable(),
                async onClick() {
                    if (!googleSignInAvailable() || googleOpening) return false;
                    googleOpening = true;
                    showGoogleError('');
                    try {
                        await startGoogleSignIn('sign-in', trigger?.dataset.pricingBilling);
                    } catch (error) {
                        showGoogleError(error.message);
                        googleOpening = false;
                    }
                    return false;
                },
            };
            if (action === 'register') {
                const createModal = await uiLoader.get(component);
                const passwordLoader = await prepareHelpers('ui.password');
                const createPasswordField = await passwordLoader.get('ui.password');
                await new Promise(resolve => {
                    const form = registrationForm(createPasswordField);
                    const feedback = document.createElement('p');
                    feedback.setAttribute('role', 'alert');
                    feedback.hidden = true;
                    form.append(feedback);
                    showGoogleError = message => showAuthFeedback(feedback, message);
                    let submitting = false;
                    async function submitRegistration() {
                        if (submitting || !form.reportValidity()) return false;
                        submitting = true;
                        showAuthFeedback(feedback, '');
                        try {
                            const body = new FormData(form);
                            if (trigger?.dataset.pricingBilling) {
                                const pricing = new URL(trigger.dataset.pricingBilling, location.origin).searchParams;
                                body.set('plan', pricing.get('plan'));
                                if (pricing.has('country')) body.set('country', pricing.get('country'));
                            }
                            await submitAuth('register', body, token);
                            location.assign('/verify-email/');
                            return true;
                        } catch (error) {
                            showAuthFeedback(feedback, error.message);
                            return false;
                        } finally {
                            submitting = false;
                        }
                    }
                    const register = createModal({
                        title: trigger?.dataset.authTitle || 'Register', size: 'sm', content: form,
                        secondaryHeader: trigger?.dataset.authPrice,
                        actions: [
                            googleAction,
                            { id: 'submit', label: 'Submit', variant: 'primary', onClick: submitRegistration },
                        ],
                        onClose() { register.destroy(); resolve(); },
                    });
                    form.addEventListener('submit', async event => {
                        event.preventDefault();
                        if (await submitRegistration()) await register.close();
                    });
                    focusTarget(trigger)?.focus({ preventScroll: true });
                    showing = true;
                    if (register.open() === false) {
                        register.destroy();
                        throw new Error('The Helper Register modal did not open.');
                    }
                });
            } else {
                const createLogin = await uiLoader.get(component);
                await new Promise(resolve => {
                    // The preset disposes of its form after closing.
                    const signIn = createLogin({
                        extraActions: [googleAction],
                        showCancelButton: false,
                        title: 'Sign in to Quotes Library',
                        message: 'Sign in with your email and password.' + googleNotice(),
                        mediaUrl: quotationIcon,
                        identifierKind: 'email',
                        initialValues: { email: lastSignInEmail() },
                        initialFocus(dialog) {
                            const email = dialog.querySelector('input[name="email"]');
                            return email?.value.trim() ? dialog.querySelector('input[name="password"]') : email;
                        },
                        workspaceBridge: false,
                        onClose() {
                            if (signedIn) focusTarget(trigger)?.focus({ preventScroll: true });
                            resolve();
                        },
                        async onSubmit(values, context) {
                            try {
                                const body = new FormData();
                                body.set('email', values.email);
                                body.set('password', values.password);
                                await submitAuth('login', body, token);
                                rememberSignInEmail(values.email);
                                signedIn = true;
                                await refreshSignedInPage(trigger);
                                return true;
                            } catch (error) {
                                context.setErrors({ password: error.message });
                                return false;
                            }
                        },
                    });
                    // An empty identifierPlaceholder falls back to the Helper's example address.
                    const emailField = signIn.refs.form.elements.namedItem('email');
                    emailField.removeAttribute('placeholder');
                    const forgot = document.createElement('a');
                    forgot.href = '/reset-password/';
                    forgot.textContent = 'Forgot password';
                    const passwordField = signIn.refs.form.elements.namedItem('password');
                    const passwordGroup = passwordField.closest('.ui-field-group');
                    (passwordGroup ?? passwordField).after(forgot);
                    let resetOpening = false;
                    forgot.addEventListener('click', async event => {
                        event.preventDefault();
                        if (resetOpening) return;
                        resetOpening = true;
                        try {
                            await openPasswordReset(forgot, emailField.value.trim(), token);
                        } catch (error) {
                            showAuthFeedback(feedback, error.message);
                        } finally {
                            resetOpening = false;
                        }
                    });
                    const feedback = document.createElement('p');
                    feedback.setAttribute('role', 'alert');
                    feedback.hidden = true;
                    signIn.refs.form.append(feedback);
                    showGoogleError = message => showAuthFeedback(feedback, message);
                    focusTarget(trigger)?.focus({ preventScroll: true });
                    showing = true;
                    if (!signIn.open()) throw new Error('The Helper Sign-in modal did not open.');
                    // The Helper login preset omits disabled when it normalizes extra actions.
                    const googleButton = document.querySelector('button.quotation-google-sign-in');
                    if (googleButton) googleButton.disabled = googleAction.disabled;
                });
            }
        } catch (error) {
            reportError(error.message);
            console.error('Quotes authentication:', error);
        } finally {
            showing = false;
            opening = false;
            const continuation = afterSignIn;
            afterSignIn = undefined;
            continuation?.();
            const next = queuedAction;
            queuedAction = undefined;
            if (next) void open(...next);
        }
    }

    document.addEventListener('click', event => {
        const control = event.target.closest('[data-auth]');
        if (!control || signedIn || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        void open(control.dataset.auth, control);
    });

    const url = new URL(location.href);
    const requested = url.searchParams.get('auth');
    if ((canSignIn && requested === 'sign-in') || (canRegister && requested === 'register')) {
        url.searchParams.delete('auth');
        history.replaceState(null, '', url);
        void open(requested, requested === 'sign-in' ? canSignIn : canRegister);
    }
    return open;
}
