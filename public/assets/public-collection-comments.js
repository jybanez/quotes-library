document.addEventListener('submit', async event => {
    const form = event.target.closest('[data-collection-comment-form]');
    const button = event.submitter;
    if (!form || !button) return;
    event.preventDefault();
    if (form.getAttribute('aria-busy') === 'true') return;

    const status = form.querySelector('.collection-comment-status');
    const body = new FormData(form, button);
    status.textContent = '';
    form.setAttribute('aria-busy', 'true');
    button.disabled = true;
    try {
        const response = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json' }, body });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'The comment could not be updated.');
        if (result.intent === 'report') {
            status.textContent = 'Comment reported.';
            button.hidden = true;
            return;
        }
        const target = new URL(result.location, location.origin);
        if (target.pathname === location.pathname && target.search === location.search) {
            location.hash = target.hash;
            location.reload();
        } else {
            location.assign(target);
        }
    } catch (error) {
        status.textContent = error.message;
    } finally {
        form.removeAttribute('aria-busy');
        button.disabled = false;
    }
});
