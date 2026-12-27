import { fetchLibraryFragment } from './library-content.js?v=0.21.349-navbar';

function updateMetadata({ title, canonical, robots }) {
    document.title = title;
    document.head.querySelector('link[rel="canonical"]')?.setAttribute('href', canonical);
    document.head.querySelector('meta[property="og:title"]')?.setAttribute('content', title);
    document.head.querySelector('meta[property="og:url"]')?.setAttribute('content', canonical);
    const existing = document.head.querySelector('meta[name="robots"]');
    if (!robots) {
        existing?.remove();
        return;
    }
    const tag = existing ?? document.createElement('meta');
    tag.name = 'robots';
    tag.content = robots;
    if (!existing) document.head.append(tag);
}

export function mountCategoryNavigation(root, scope) {
    const view = root.querySelector('[data-category-view]');
    if (!view) return;
    const results = view.querySelector('[data-category-results]');
    const status = view.querySelector('[data-category-status]');
    const retry = view.querySelector('[data-category-retry]');
    const categoryPath = location.pathname;
    let displayedSearch = location.search;
    let request;
    let failed;

    async function load(url, action = null) {
        request?.abort();
        if (retry.contains(document.activeElement)) results.focus({ preventScroll: true });
        retry.hidden = true;
        failed = undefined;
        status.classList.add('sr');
        if (url.search === displayedSearch) {
            request = undefined;
            results.removeAttribute('aria-busy');
            status.textContent = '';
            return;
        }

        const controller = new AbortController();
        request = controller;
        results.setAttribute('aria-busy', 'true');
        status.textContent = 'Loading quotes.';
        try {
            const fragment = await fetchLibraryFragment(url, scope, controller.signal);
            if (controller.signal.aborted) return;
            const replacement = fragment.content.querySelector('[data-category-results]');
            if (!replacement || !fragment.dataset.title) throw new Error('Category results are missing from the response.');

            const focusWasInResults = results.contains(document.activeElement);
            if (action) history.pushState(null, '', url);
            results.replaceChildren(...replacement.childNodes);
            displayedSearch = url.search;
            updateMetadata(fragment.dataset);
            status.textContent = 'Quotes updated.';
            if (action === 'page') {
                results.focus({ preventScroll: true });
                results.scrollIntoView({ block: 'start' });
            } else if (action === 'order' && focusWasInResults) {
                (results.querySelector('[data-category-navigation="order"] :is(button, a)') ?? results).focus({ preventScroll: true });
            }
        } catch (error) {
            if (controller.signal.aborted) return;
            failed = { url, action };
            status.classList.remove('sr');
            status.textContent = 'Could not update quotes. ' + error.message;
            retry.hidden = false;
            console.error('Quotes category:', error);
        } finally {
            if (request === controller) {
                results.removeAttribute('aria-busy');
                request = undefined;
            }
        }
    }

    results.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('[data-category-navigation] a');
        if (!link || link.target || link.origin !== location.origin || link.pathname !== categoryPath) return;
        event.preventDefault();
        void load(new URL(link.href), link.closest('[data-category-navigation]').dataset.categoryNavigation);
    });
    results.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || !form.matches('[data-category-navigation="order"] > form')) return;
        const url = new URL(form.action);
        if (url.origin !== location.origin || url.pathname !== categoryPath) return;
        event.preventDefault();
        url.search = new URLSearchParams(new FormData(form));
        void load(url, 'order');
    });
    retry.addEventListener('click', () => {
        if (failed) void load(failed.url, failed.action);
    });
    window.addEventListener('popstate', () => {
        if (location.pathname === categoryPath) void load(new URL(location.href));
    });
    window.addEventListener('pagehide', () => request?.abort());
}
