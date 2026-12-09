import { cardNameLimit } from './saved-quote-cards-api.js?v=1-helper343';

function actionDialog(createModal, { title, content, feedback, initialFocus, returnTo, submitLabel, submit, danger = false }) {
    return new Promise((resolve, reject) => {
        let saved = false;
        let saving = false;
        const modal = createModal({
            title, content, initialFocus, size: 'sm', draggable: false, workspaceBridge: false,
            actions: [
                { id: 'cancel', label: 'Cancel', variant: 'ghost', autoFocus: !initialFocus },
                {
                    id: 'submit', label: submitLabel, variant: danger ? 'danger' : 'primary', className: 'saved-card-submit',
                    async onClick() {
                        if (saving) return false;
                        saving = true;
                        feedback.textContent = '';
                        try {
                            saved = (await submit()) !== false;
                            return saved;
                        } catch (error) {
                            feedback.textContent = error.message;
                            return false;
                        } finally {
                            saving = false;
                        }
                    },
                },
            ],
            onBeforeClose: () => !saving,
            onClose() {
                modal.destroy();
                if (returnTo?.isConnected) returnTo.focus({ preventScroll: true });
                resolve(saved);
            },
        });
        if (!modal.open()) {
            modal.destroy();
            reject(new Error('The Quote Card dialog could not open.'));
        }
    });
}

function status() {
    const feedback = document.createElement('p');
    feedback.className = 'form-error';
    feedback.setAttribute('role', 'alert');
    return feedback;
}

export function cardNameDialog(createModal, { title, submitLabel, name, returnTo, submit }) {
    const form = document.createElement('form');
    const label = document.createElement('label');
    label.textContent = 'Design title';
    const input = document.createElement('input');
    input.className = 'ui-input';
    input.required = true;
    input.maxLength = cardNameLimit;
    input.value = name;
    label.append(input);
    const feedback = status();
    form.append(label, feedback);
    form.addEventListener('submit', event => {
        event.preventDefault();
        form.closest('.ui-modal').querySelector('.saved-card-submit').click();
    });
    return actionDialog(createModal, {
        title, content: form, feedback, initialFocus: input, returnTo, submitLabel,
        async submit() {
            input.value = input.value.trim();
            if (!input.reportValidity()) return false;
            await submit(input.value);
        },
    });
}

export function deleteCardDialog(createModal, { name, returnTo, submit }) {
    const content = document.createElement('div');
    const message = document.createElement('p');
    message.textContent = `Delete “${name}” from My Library?`;
    const feedback = status();
    content.append(message, feedback);
    return actionDialog(createModal, {
        title: 'Delete design', content, feedback, returnTo, submitLabel: 'Delete design', submit, danger: true,
    });
}
