export const el = (tag, content, className) => {
    const node = document.createElement(tag);
    if (content != null) node.textContent = content;
    if (className) node.className = className;
    return node;
};

export function enableSubmit(form, handler) {
    const button = form.querySelector('button[type="submit"], button:not([type])');
    const error = form.querySelector('.form-error');
    form.addEventListener('submit', async event => {
        event.preventDefault();
        error.textContent = '';
        button.disabled = true;
        try {
            await handler(new FormData(form));
        } catch (failure) {
            error.textContent = failure.message;
        } finally {
            button.disabled = false;
        }
    });
}

export function field(form, labelText, key, current, { options, required, rows, maxLength } = {}) {
    const label = el('label', labelText);
    const node = el(options ? 'select' : (rows ? 'textarea' : 'input'));
    node.name = key;
    if (required) node.required = true;
    if (rows) node.rows = rows;
    if (maxLength) node.maxLength = maxLength;
    if (options) {
        for (const [value, name] of options) {
            const option = el('option', name);
            option.value = value;
            node.append(option);
        }
    }
    node.value = current ?? '';
    label.append(node);
    form.append(label);
    return node;
}

