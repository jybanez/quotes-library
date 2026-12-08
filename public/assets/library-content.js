import { prepareHelpers } from './helpers-ui.js?v=0.21.341-navbar';

export async function fetchLibraryFragment(url, scope, signal) {
    const response = await fetch(url, {
        headers: { 'X-Quotes-Library-Fragment': scope },
        credentials: 'same-origin',
        cache: 'no-store',
        signal,
    });
    if (!response.ok && response.status !== 410) {
        const detail = response.headers.get('content-type')?.startsWith('text/plain') ? (await response.text()).trim() : '';
        throw new Error('Library body request returned HTTP ' + response.status + (detail ? '. ' + detail : '.'));
    }
    if (response.headers.get('X-Quotes-Library-Body') !== scope) {
        throw new Error('Missing or mismatched X-Quotes-Library-Body response header.');
    }

    const documentFragment = document.createElement('template');
    documentFragment.innerHTML = await response.text();
    const body = documentFragment.content.firstElementChild;
    if (!(body instanceof HTMLTemplateElement) || !body.hasAttribute('data-library-fragment')) {
        throw new Error('Missing library body template in the response.');
    }
    return body;
}

async function mountSkeletons(placeholder) {
    const loader = await prepareHelpers('ui.skeleton');
    const createSkeleton = await loader.get('ui.skeleton');
    const animated = !matchMedia('(prefers-reduced-motion: reduce)').matches;
    const narrow = matchMedia('(max-width: 720px)').matches;

    for (const element of placeholder.querySelectorAll('[data-library-skeleton]')) {
        const variant = element.dataset.librarySkeleton;
        const columns = narrow ? 2 : 4;
        createSkeleton(element, { lines: 3, rows: 2 }, { variant, columns, animated });
    }
}

export function mountLibraryBody(main, onLoaded) {
    const placeholder = main.querySelector('[data-library-placeholder]');
    const errorPanel = main.querySelector('[data-library-error]');
    const errorMessage = errorPanel.querySelector('[data-library-error-message]');
    const retry = errorPanel.querySelector('[data-library-retry]');
    const status = document.querySelector('[data-library-status]');
    let request;
    let skeletonsReady;

    async function load(focusOnLoad = false) {
        request?.abort();
        const controller = new AbortController();
        request = controller;
        placeholder.hidden = false;
        errorPanel.hidden = true;
        main.setAttribute('aria-busy', 'true');
        status.textContent = 'Loading library content.';
        try {
            skeletonsReady ??= mountSkeletons(placeholder).catch(cause => {
                skeletonsReady = undefined;
                throw new Error('Helper Skeleton could not start. ' + cause.message, { cause });
            });
            const [fragment] = await Promise.all([
                fetchLibraryFragment(location.href, main.dataset.libraryScope, controller.signal),
                skeletonsReady,
            ]);
            if (controller.signal.aborted || controller !== request) return;
            onLoaded(fragment.content);
            document.body.classList.toggle('has-scene', Boolean(fragment.dataset.scene));
            main.replaceChildren(fragment.content);
            main.removeAttribute('data-library-load');
            main.setAttribute('aria-busy', 'false');
            status.textContent = 'Library content loaded.';
            if (focusOnLoad && document.activeElement === document.body) {
                main.focus({ preventScroll: true });
            }
            const anchor = document.getElementById(location.hash.slice(1));
            if (anchor && main.contains(anchor) && anchor !== main) anchor.scrollIntoView();
        } catch (error) {
            if (controller.signal.aborted || controller !== request) return;
            controller.abort();
            placeholder.hidden = true;
            errorPanel.hidden = false;
            main.setAttribute('aria-busy', 'false');
            status.textContent = '';
            errorMessage.textContent = error.message;
            console.error('Quotes library body:', error);
            if (focusOnLoad && document.activeElement === document.body) retry.focus({ preventScroll: true });
        }
    }

    retry.addEventListener('click', () => { void load(true); });
    window.addEventListener('pagehide', () => request?.abort());
    window.addEventListener('pageshow', event => {
        if (event.persisted && main.hasAttribute('data-library-load') && main.dataset.libraryScope !== 'research') {
            void load();
        }
    });
    void load();
}
