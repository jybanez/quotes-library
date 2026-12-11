(() => {
    const form = document.querySelector('[data-password-reset]');
    if (!form) return;
    const field = form.elements.namedItem('token');
    const token = location.hash.slice(1) || field.value;
    if (!/^[a-f0-9]{64}$/.test(token)) return;
    field.value = token;
    if (location.hash) {
        history.replaceState(history.state, '', location.pathname + location.search);
    }
    document.querySelector('[data-reset-link-help]').hidden = true;
    document.querySelector('[data-reset-fields]').hidden = false;
})();
