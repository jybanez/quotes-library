let searchOpen = false;

function element(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text) node.textContent = text;
    return node;
}

function searchRow(result) {
    const item = element('li', 'library-search-item');
    const link = element('a', 'library-search-link library-search-' + result.type);
    link.href = result.url;
    if (result.type === 'author' && result.portrait) {
        const image = element('img', 'library-search-portrait');
        image.src = result.portrait;
        image.alt = '';
        image.width = 48;
        image.height = 48;
        image.loading = 'lazy';
        link.append(image);
    }
    const text = element('div', 'library-search-text');
    const label = { quote: 'Quote', author: 'Author', topic: 'Topic', source: 'Source' }[result.type];
    text.append(element('span', 'library-search-type', label));
    text.append(element('strong', 'library-search-title', result.title));
    if (result.type === 'quote') {
        text.append(element('span', 'library-search-credit', [result.author, result.source].filter(Boolean).join(' · ')));
    } else if (result.type === 'source') {
        const count = new Intl.NumberFormat(document.documentElement.lang).format(result.quote_count);
        const published = count + (result.quote_count === 1 ? ' published quote' : ' published quotes');
        text.append(element('span', 'library-search-credit', result.category + ' · ' + published));
    }
    link.append(text);
    item.append(link);
    return item;
}

export async function openLibrarySearch(trigger, loader) {
    if (searchOpen) return;
    searchOpen = true;
    try {
        await showSearch(trigger, loader);
    } catch (error) {
        searchOpen = false;
        throw error;
    }
}

async function showSearch(trigger, loader) {
    const createModal = await loader.get('ui.action.modal');
    const content = element('div', 'library-search-content');
    const form = element('form', 'library-search-form');
    form.setAttribute('role', 'search');
    const label = element('label', '', 'Search Quotes Library');
    label.htmlFor = 'library-search-query';
    const row = element('div', 'library-search-form-row');
    const input = element('input');
    input.id = label.htmlFor;
    input.type = 'search';
    input.name = 'q';
    input.maxLength = 200;
    input.required = true;
    input.autocomplete = 'off';
    const submit = element('button', 'ui-button ui-button-primary', 'Search');
    submit.type = 'submit';
    row.append(input, submit);
    form.append(label, row);

    const scroll = element('div', 'library-search-scroll');
    scroll.tabIndex = 0;
    scroll.setAttribute('role', 'region');
    scroll.setAttribute('aria-label', 'Search results');
    const list = element('ol', 'library-search-results');
    const status = element('p', 'library-search-status');
    status.setAttribute('role', 'status');
    const more = element('button', 'ui-button', 'Load more');
    more.type = 'button';
    more.hidden = true;
    const sentinel = element('div', 'library-search-sentinel');
    sentinel.setAttribute('aria-hidden', 'true');
    scroll.append(list, status, more, sentinel);
    content.append(form, scroll);

    let query = '';
    let cursor = '';
    let pending;
    let failed = false;
    let closed = false;
    const seen = new Set();
    const observer = new IntersectionObserver(([entry]) => {
        if (entry.isIntersecting && cursor && !failed) void load();
    }, { root: scroll, rootMargin: '0px 0px 144px 0px' });
    observer.observe(sentinel);

    function reset(value) {
        pending?.abort();
        pending = undefined;
        query = value;
        cursor = '';
        failed = false;
        seen.clear();
        list.replaceChildren();
        list.removeAttribute('aria-busy');
        status.textContent = '';
        more.hidden = true;
        scroll.scrollTop = 0;
    }

    async function load() {
        if (!query || pending || closed || cursor === null) return;
        const controller = new AbortController();
        pending = controller;
        failed = false;
        more.setAttribute('aria-disabled', 'true');
        list.setAttribute('aria-busy', 'true');
        status.textContent = 'Searching…';
        try {
            const params = new URLSearchParams({ q: query });
            if (cursor) params.set('after', cursor);
            const response = await fetch('/library/search?' + params, {
                signal: controller.signal, headers: { Accept: 'application/json' }, cache: 'no-store',
            });
            const { results, next, error } = await response.json();
            if (pending !== controller) return;
            if (!response.ok) throw new Error(error || 'Search is temporarily unavailable.');
            const added = [];
            for (const result of results) {
                if (seen.has(result.key)) continue;
                seen.add(result.key);
                added.push(searchRow(result));
            }
            list.append(...added);
            cursor = next;
            const focusMore = document.activeElement === more;
            more.hidden = cursor === null;
            more.textContent = 'Load more';
            status.textContent = seen.size === 0 ? 'No results found.'
                : cursor === null ? 'End of results.' : `${seen.size} results loaded.`;
            if (focusMore && more.hidden) (added[0]?.querySelector('a') ?? scroll).focus({ preventScroll: true });
            if (cursor !== null) {
                observer.unobserve(sentinel);
                observer.observe(sentinel);
            }
        } catch (error) {
            if (pending !== controller) return;
            failed = true;
            status.textContent = error instanceof SyntaxError ? 'Search is temporarily unavailable. Try again.' : error.message;
            more.textContent = 'Retry search';
            more.hidden = false;
        } finally {
            if (pending === controller) {
                pending = undefined;
                more.removeAttribute('aria-disabled');
                list.removeAttribute('aria-busy');
            }
        }
    }

    input.addEventListener('input', () => {
        if (query && input.value.trim() !== query) reset('');
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        reset(input.value.trim());
        if (query) void load();
        else status.textContent = 'Enter words to search for.';
    });
    more.addEventListener('click', () => void load());

    const modal = createModal({
        title: 'Search', content, className: 'library-search-dialog',
        initialFocus: input, workspaceBridge: false,
        onClose() {
            closed = true;
            pending?.abort();
            observer.disconnect();
            modal.destroy();
            searchOpen = false;
            if (trigger?.isConnected) trigger.focus({ preventScroll: true });
        },
    });
    if (modal.open() === false) {
        observer.disconnect();
        modal.destroy();
        throw new Error('Search could not open.');
    }
}
