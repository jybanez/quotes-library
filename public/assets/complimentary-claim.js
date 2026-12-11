import { prepareHelpers } from './helpers-ui.js?v=0.21.345-navbar';

let open = false;

async function openClaim(trigger, notification = '') {
    if (open) return;
    open = true;
    const controller = new AbortController();
    let refreshedNotice = false;
    let code = '';
    try {
        const loader = await prepareHelpers('ui.action.modal');
        const createModal = await loader.get('ui.action.modal');
        const form = document.createElement('form');
        form.className = 'office-form';
        const fields = document.createElement('div');
        const feedback = document.createElement('p');
        feedback.setAttribute('role', 'status');
        const submit = document.createElement('button');
        submit.type = 'submit';
        submit.className = 'ui-button ui-button-primary';
        form.append(fields, feedback, submit);
        let intent = 'preview';
        let busy = false;
        if (notification) {
            submit.hidden = true;
        } else {
            const label = document.createElement('label');
            label.textContent = 'Campaign code';
            const input = document.createElement('input');
            Object.assign(input, { name: 'code', required: true, maxLength: 32, autocomplete: 'off', className: 'ui-input' });
            label.append(input);
            fields.append(label);
            submit.textContent = 'Continue';
        }
        const modal = createModal({
            title: 'Claim complimentary access', content: form, size: 'sm', workspaceBridge: false,
            actions: [{ id: 'close', label: 'Close' }],
            onClose() {
                controller.abort();
                modal.destroy();
                open = false;
                if (refreshedNotice) location.reload();
                else trigger?.focus();
            },
        });
        async function request() {
            if (busy) return;
            busy = true;
            submit.disabled = true;
            feedback.textContent = 'Checking access…';
            const data = new FormData(form);
            code = data.get('code') ?? code;
            data.set('code', code);
            data.set('intent', intent);
            data.set('notification', notification);
            data.set('csrf', document.querySelector('meta[name="csrf-token"]')?.content ?? '');
            try {
                const response = await fetch('/complimentary/', { method: 'POST', body: data, signal: controller.signal });
                const result = await response.json();
                if (notification && (response.ok || [400, 409, 422].includes(response.status))) refreshedNotice = true;
                if (!response.ok) {
                    if (result.signIn) {
                        const signIn = document.createElement('a');
                        signIn.href = '/?auth=sign-in';
                        signIn.textContent = 'Sign in to claim access';
                        fields.replaceChildren(signIn);
                        submit.hidden = true;
                    }
                    throw new Error(result.error || 'Could not check complimentary access.');
                }
                feedback.textContent = '';
                fields.replaceChildren();
                if (result.choices) {
                    intent = 'claim';
                    const summary = document.createElement('p');
                    const term = result.months + (result.months === 1 ? ' month' : ' months');
                    summary.textContent = 'Your complimentary access lasts ' + term + '. No payment details are required.';
                    fields.append(summary);
                    if (result.choices.length === 1) {
                        const choice = result.choices[0];
                        const plan = document.createElement('input');
                        Object.assign(plan, { type: 'hidden', name: 'plan', value: choice.id });
                        const label = document.createElement('strong');
                        label.textContent = choice.label;
                        fields.append(label, plan);
                    } else {
                        const group = document.createElement('fieldset');
                        const legend = document.createElement('legend');
                        legend.textContent = 'Choose a plan';
                        group.append(legend);
                        for (const choice of result.choices) {
                            const row = document.createElement('p');
                            const label = document.createElement('label');
                            const radio = document.createElement('input');
                            Object.assign(radio, { type: 'radio', name: 'plan', value: choice.id, required: true });
                            label.append(radio, ' ' + choice.label);
                            row.append(label);
                            group.append(row);
                        }
                        fields.append(group);
                    }
                    submit.hidden = false;
                    submit.disabled = false;
                    submit.textContent = 'Claim access';
                    (fields.querySelector('input[type="radio"]') ?? submit).focus();
                } else {
                    const confirmation = document.createElement('p');
                    confirmation.textContent = result.plan + ' complimentary access ends ' + result.ends + '.';
                    const billing = document.createElement('a');
                    billing.href = result.billing;
                    billing.textContent = 'View Billing';
                    fields.append(confirmation, billing);
                    submit.hidden = true;
                    billing.focus();
                }
            } catch (error) {
                if (!controller.signal.aborted) {
                    feedback.textContent = error.message;
                    if (notification && intent === 'preview') {
                        submit.hidden = false;
                        submit.textContent = 'Try again';
                    }
                }
            } finally {
                busy = false;
                submit.disabled = false;
            }
        }
        form.addEventListener('submit', event => {
            event.preventDefault();
            void request();
        });
        if (modal.open() === false) {
            modal.destroy();
            throw new Error('The complimentary access modal could not open.');
        }
        if (notification) await request();
    } catch (error) {
        open = false;
        const message = document.createElement('p');
        message.setAttribute('role', 'alert');
        message.textContent = error.message;
        (trigger ?? document.querySelector('main') ?? document.body).after(message);
    }
}

document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-complimentary-claim]');
    if (!trigger || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    void openClaim(trigger, trigger.dataset.claimNotification);
});

const url = new URL(location.href);
const claim = url.searchParams.get('claim');
if (claim && (url.pathname === '/pricing/' || url.searchParams.get('section') === 'notifications')) {
    url.searchParams.delete('claim');
    history.replaceState(history.state, '', url);
    void openClaim(null, url.pathname === '/pricing/' ? '' : claim);
}
