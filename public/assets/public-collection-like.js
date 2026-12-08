const pending = new Set();
const countFormat = new Intl.NumberFormat(document.documentElement.lang);

document.addEventListener('click', async event => {
    const button = event.target.closest('[data-collection-like-button]');
    if (!button) return;
    const group = button.closest('[data-collection-like]');
    const url = group.dataset.collectionLike;
    if (pending.has(url)) return;
    const status = group.querySelector('[data-collection-like-status]');
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!token) {
        status.textContent = 'Sign in again to like this collection.';
        return;
    }
    const matching = [...document.querySelectorAll('[data-collection-like]')]
        .filter(control => control.dataset.collectionLike === url);
    const setBusy = busy => {
        for (const control of matching) {
            const action = control.querySelector('[data-collection-like-button]');
            if (busy) action?.setAttribute('aria-disabled', 'true');
            else action?.removeAttribute('aria-disabled');
        }
    };
    pending.add(url);
    setBusy(true);
    status.textContent = '';
    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-Token': token },
            body: new URLSearchParams({ liked: button.getAttribute('aria-pressed') === 'true' ? '0' : '1' }),
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'Could not update this like. Try again.');
        for (const control of matching) {
            control.querySelector('[data-collection-like-button]')?.setAttribute('aria-pressed', String(result.liked));
            const count = countFormat.format(result.like_count);
            const unit = result.like_count === 1 ? ' like' : ' likes';
            const compactUnit = control.querySelector('[data-collection-like-unit]');
            control.querySelector('[data-collection-like-count]').textContent = compactUnit ? count : count + unit;
            if (compactUnit) compactUnit.textContent = unit;
        }
    } catch (error) {
        status.textContent = error.message || 'Could not update this like. Try again.';
    } finally {
        pending.delete(url);
        setBusy(false);
    }
});
