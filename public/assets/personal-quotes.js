import { actionDialog } from './saved-quote-card-dialogs.js?v=personal-quotes';

function element(tag, text = '', className = '') {
    const node = document.createElement(tag);
    node.textContent = text;
    node.className = className;
    return node;
}

function button(text, primary = false) {
    const node = element('button', text, primary ? 'ui-button ui-button-primary' : 'ui-button');
    node.type = 'button';
    return node;
}

async function request(params, body, signal) {
    const headers = { Accept: 'application/json' };
    if (body) headers['X-CSRF-Token'] = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const response = await fetch('/?' + new URLSearchParams({ action: 'customer-personal-quotes', ...params }), {
        headers, cache: 'no-store', signal,
        ...(body ? { method: 'POST', body: new URLSearchParams(body) } : {}),
    });
    const data = await response.json();
    if (!response.ok) throw new Error(data.error || 'Personal Quotes could not complete this request.');
    return data;
}

function field(form, title, name, { value = '', type = 'text', maxLength, required = false, multiline = false } = {}) {
    const label = element('label', title);
    const control = element(multiline ? 'textarea' : 'input', '', 'ui-input');
    if (multiline) control.rows = name === 'text' ? 4 : 2;
    else control.type = type;
    control.name = name;
    control.value = value ?? '';
    control.required = required;
    if (maxLength) control.maxLength = maxLength;
    label.append(control);
    form.append(label);
    return control;
}

function authorDialog(createModal, returnTo, author, remove = false) {
    const form = element('form', '', 'personal-quote-form');
    const initialFocus = remove ? undefined : field(form, 'Author name', 'name', {
        value: author?.name, maxLength: 160, required: true,
    });
    if (remove) form.append(element('p', 'Remove this author from your private list? Existing quotes keep their current attribution.'));
    const intent = remove ? 'delete-author' : author ? 'update-author' : 'create-author';
    let result;
    return quoteDialog(createModal, form, {
        title: remove ? 'Delete personal author' : author ? 'Rename personal author' : 'Add personal author',
        returnTo, initialFocus, danger: remove, submitLabel: remove ? 'Delete author' : 'Save author',
        async submit(values) {
            result = await request({}, { intent, ...(author ? { id: author.id, version: author.version } : {}), ...values });
        },
    }).then(saved => saved ? result : null);
}

async function editQuote(createModal, returnTo, quote) {
    const { authors } = await request({ view: 'authors' });
    const form = element('form', '', 'personal-quote-form');
    const text = field(form, 'Quote', 'text', { value: quote?.text, maxLength: 1000, required: true, multiline: true });
    const label = element('label', 'Choose author');
    const select = element('select', '', 'ui-input');
    select.name = 'authorId';
    label.append(select);
    const add = button('Add author');
    const authorRow = element('div', '', 'personal-quote-author-controls');
    authorRow.append(label, add);
    form.append(authorRow);
    const attribution = field(form, 'Attribution (optional)', 'attribution', { value: quote?.attribution, maxLength: 160 });
    const authorStatus = element('p');
    authorStatus.setAttribute('role', 'status');
    form.append(authorStatus);
    function refreshAuthors(selected) {
        select.replaceChildren(new Option('No saved author', ''), ...authors.map(author => new Option(author.name, author.id)));
        select.value = authors.some(author => author.id === selected) ? selected : '';
        showAttribution();
    }
    function showAttribution() {
        attribution.disabled = Boolean(select.value);
        attribution.closest('label').hidden = attribution.disabled;
    }
    refreshAuthors(quote?.authorId);
    select.addEventListener('change', showAttribution);
    add.addEventListener('click', async () => {
        add.disabled = true;
        authorStatus.textContent = '';
        try {
            const result = await authorDialog(createModal, add);
            if (result && form.isConnected) {
                authors.push(result.author);
                authors.sort((a, b) => a.name.localeCompare(b.name));
                refreshAuthors(result.author.id);
                select.focus({ preventScroll: true });
            }
        } catch (error) {
            authorStatus.textContent = error.message;
        } finally {
            add.disabled = false;
            if (form.isConnected && document.activeElement !== select) add.focus({ preventScroll: true });
        }
    });
    field(form, 'Date (optional)', 'date', { value: quote?.date, type: 'date' });
    field(form, 'Private notes (optional)', 'notes', { value: quote?.notes, maxLength: 2000, multiline: true });
    let id;
    return quoteDialog(createModal, form, {
        title: quote ? 'Edit personal quote' : 'Add personal quote', returnTo, initialFocus: text, submitLabel: 'Save quote',
        async submit(values) {
            ({ id } = await request({}, quote ? { intent: 'update', id: quote.id, version: quote.version, ...values }
                : { intent: 'create', ...values }));
        },
    }).then(saved => saved ? id : null);
}

function manageAuthors(createModal, returnTo, onChange) {
    const content = element('div', '', 'personal-quote-picker-results');
    const add = button('Add author', true);
    const status = element('p');
    status.setAttribute('role', 'status');
    const list = element('div', '', 'personal-quote-picker-results');
    content.append(add, status, list);
    const lifetime = new AbortController();
    let loadVersion = 0;
    const modal = createModal({
        title: 'Manage personal authors', content, initialFocus: add, workspaceBridge: false,
        actions: [{ id: 'close', label: 'Close' }],
        onClose() {
            lifetime.abort();
            modal.destroy();
            if (returnTo.isConnected) returnTo.focus({ preventScroll: true });
        },
    });
    async function load(message = '') {
        const version = ++loadVersion;
        try {
            const { authors } = await request({ view: 'authors' }, null, lifetime.signal);
            if (lifetime.signal.aborted || version !== loadVersion) return;
            list.replaceChildren(...authors.map(render));
            status.textContent = message || (authors.length ? '' : 'No personal authors yet.');
        } catch (error) {
            if (!lifetime.signal.aborted && version === loadVersion) status.textContent = error.message;
        }
    }
    async function change(trigger, author, remove) {
        try {
            const result = await authorDialog(createModal, trigger, author, remove);
            if (!result || lifetime.signal.aborted) return;
            await load(remove ? 'Author deleted.' : 'Author saved.');
            await onChange();
            if (add.isConnected) add.focus({ preventScroll: true });
        } catch (error) {
            status.textContent = error.message;
        }
    }
    function render(author) {
        const article = element('article');
        const name = element('p', author.name);
        name.dir = 'auto';
        const rename = button('Rename');
        const remove = button('Delete');
        const actions = element('div', '', 'personal-quote-author-controls');
        rename.setAttribute('aria-label', 'Rename ' + author.name);
        remove.setAttribute('aria-label', 'Delete ' + author.name);
        rename.addEventListener('click', () => { void change(rename, author, false); });
        remove.addEventListener('click', () => { void change(remove, author, true); });
        actions.append(rename, remove);
        article.append(name, actions);
        return article;
    }
    add.addEventListener('click', () => { void change(add); });
    if (!modal.open()) {
        modal.destroy();
        throw new Error('Manage authors could not open.');
    }
    void load();
}

function quoteDialog(createModal, form, options) {
    const feedback = element('p', '', 'form-error');
    feedback.setAttribute('role', 'alert');
    form.append(feedback);
    form.addEventListener('submit', event => {
        event.preventDefault();
        form.closest('.ui-modal').querySelector('.saved-card-submit').click();
    });
    return actionDialog(createModal, {
        ...options, content: form, feedback,
        async submit() {
            for (const input of form.querySelectorAll('textarea, input[type="text"]')) input.value = input.value.trim();
            if (!form.reportValidity()) return false;
            await options.submit(Object.fromEntries(new FormData(form)));
        },
    });
}

function manageQuote(createModal, returnTo, quote, submit) {
    const form = element('form', '', 'personal-quote-form');
    if (submit) {
        form.append(element('p', 'Wizaya Quotes will receive a copy of the quote text and any attribution you enter below. Your saved quote, date, and private notes stay private.'));
        const preview = element('blockquote', quote.text, 'personal-quote-submission-preview');
        preview.dir = 'auto';
        form.append(preview);
        const attribution = field(form, 'Attribution for publication (optional)', 'attribution', { maxLength: 160 });
        if (quote.attribution) {
            const copy = button('Use saved attribution');
            copy.classList.add('ui-button-borderless');
            copy.addEventListener('click', () => {
                attribution.value = quote.attribution;
                attribution.focus();
            });
            form.append(copy);
        }
        form.append(element('p', 'Share wording and attribution you have permission to publish.', 'customer-byline'));
    } else {
        form.append(element('p', 'Delete this personal quote? Its saved Quote Cards keep their wording. Any pending submissions will be withdrawn.'));
    }
    return quoteDialog(createModal, form, {
        title: submit ? 'Submit a copy for review' : 'Delete personal quote',
        returnTo, submitLabel: submit ? 'Submit for review' : 'Delete quote', danger: !submit,
        submit: values => request({}, {
            intent: submit ? 'submit' : 'delete', id: quote.id, version: quote.version,
            ...(submit ? { attribution: values.attribution } : {}),
        }),
    });
}

const reviewLabels = { submitted: 'Submitted for review', accepted: 'Accepted into editorial review', declined: 'Declined' };

function quoteList({ list, form, status, more, render, signal, beforeReplace, onResults }) {
    let pending;
    let query = '';
    let cursor = null;
    async function load(reset = true) {
        if (!reset && (pending || !cursor)) return;
        pending?.abort();
        if (reset) {
            query = form.elements.q.value.trim();
            cursor = null;
        }
        const controller = pending = new AbortController();
        const requestSignal = signal ? AbortSignal.any([signal, controller.signal]) : controller.signal;
        list.inert = true;
        more.disabled = true;
        status.textContent = 'Loading personal quotes…';
        try {
            const page = cursor ? { after: cursor } : {};
            const result = query
                ? await request({}, { intent: 'search', q: query, ...page }, requestSignal)
                : await request(page, null, requestSignal);
            const { quotes, next } = result;
            if (requestSignal.aborted) return;
            if (reset) {
                beforeReplace?.();
                list.replaceChildren();
            }
            list.append(...quotes.map(render));
            cursor = next;
            more.hidden = !next;
            const empty = !list.childElementCount;
            status.textContent = !onResults && empty
                ? (query ? 'No personal quotes match your search.' : 'No personal quotes yet.') : '';
            onResults?.(empty, query);
            return true;
        } catch (error) {
            if (!requestSignal.aborted) status.textContent = error.message;
        } finally {
            if (pending === controller) {
                pending = undefined;
                list.inert = false;
                more.disabled = false;
            }
        }
    }
    more.addEventListener('click', () => { void load(false); });
    form.addEventListener('submit', event => { event.preventDefault(); void load(); });
    return load;
}

function quoteItem(quote) {
    const row = element('article', '', 'customer-card');
    const text = element('p', quote.text);
    text.dir = 'auto';
    text.style.whiteSpace = 'pre-wrap';
    row.append(text);
    if (quote.attribution) {
        const credit = element('p', '— ' + quote.attribution, 'customer-byline');
        credit.dir = 'auto';
        row.append(credit);
    }
    return row;
}

const formatQuoteDate = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeZone: 'UTC' });

export function mountPersonalQuotes(root, { createModal, createDropdown, createIcon, openEditor }) {
    const form = root.querySelector('[data-personal-quote-search]');
    const status = root.querySelector('[data-personal-quote-status]');
    const add = root.querySelector('[data-personal-quote-add]');
    const emptyState = root.querySelector('[data-personal-quote-empty]');
    const clear = root.querySelector('[data-personal-quote-clear]');
    const menus = [];
    const runAction = async run => {
        try { await run(); } catch (error) { status.textContent = error.message; }
    };
    const launch = (trigger, run) => trigger.addEventListener('click', () => { void runAction(run); });
    async function refresh(confirmation, id) {
        if (!await load()) return;
        status.textContent = confirmation;
        const trigger = menus.find(menu => menu.id === id)?.trigger ?? add;
        trigger.focus({ preventScroll: true });
    }
    const list = root.querySelector('[data-personal-quote-list]');
    const load = quoteList({ list, form, status, more: root.querySelector('[data-personal-quote-more]'),
        beforeReplace() {
            for (const { menu } of menus.splice(0)) menu.destroy();
        },
        onResults(empty, query) {
            form.hidden = empty && !query;
            emptyState.hidden = !empty;
            emptyState.querySelector('h2').textContent = query ? 'No personal quotes match your search.' : 'No personal quotes yet';
            emptyState.querySelector('p').hidden = Boolean(query);
            clear.hidden = !query;
        },
        render(quote) {
            const row = element('article', '', 'customer-card personal-quote-card');
            const text = element('blockquote', quote.text, 'personal-quote-text');
            text.dir = 'auto';
            row.append(text);
            const meta = element('p', '', 'customer-byline personal-quote-meta');
            if (quote.attribution) {
                const attribution = element('span', quote.attribution);
                attribution.dir = 'auto';
                meta.append(attribution);
            }
            if (quote.date) {
                const date = element('time', formatQuoteDate.format(new Date(quote.date)));
                date.dateTime = quote.date;
                meta.append(date);
            }
            if (meta.childElementCount) row.append(meta);
            if (quote.notes) {
                const note = element('p', '', 'customer-byline personal-quote-note');
                const noteText = element('bdi', quote.notes);
                note.append('Private note · ', noteText);
                row.append(note);
            }
            if (reviewLabels[quote.reviewStatus]) row.append(element('p', reviewLabels[quote.reviewStatus]
                + (quote.reviewVersion === quote.version ? '' : ' · earlier version'),
            'personal-quote-review-status personal-quote-review-status--' + quote.reviewStatus));
            const actions = element('div', '', 'personal-quote-actions');
            const use = button('Create Quote Card');
            const trigger = button('');
            trigger.classList.add('personal-quote-menu');
            const excerpt = Array.from(quote.text.trim().replace(/\s+/g, ' '));
            trigger.setAttribute('aria-label', 'Actions for “' + excerpt.slice(0, 72).join('') + (excerpt.length > 72 ? '…”' : '”'));
            trigger.append(createIcon('actions.more-horizontal', { size: 20, decorative: true }));
            actions.append(use, trigger);
            launch(use, () => openEditor(use, quote.id));
            const items = [{ id: 'edit', label: 'Edit' }];
            if (quote.reviewVersion !== quote.version) items.push({ id: 'submit', label: 'Submit a copy for review' });
            items.push({ id: 'delete', label: 'Delete', danger: true });
            const menu = createDropdown(trigger, items, {
                ariaLabel: 'Quote actions', placement: 'bottom-end',
                onSelect({ id }) {
                    void runAction(async () => {
                        if (id === 'edit') {
                            if (await editQuote(createModal, trigger, quote)) await refresh('Quote saved.', quote.id);
                        } else if (await manageQuote(createModal, trigger, quote, id === 'submit')) {
                            if (id === 'submit') await refresh('Copy submitted for review.', quote.id);
                            else await refresh('Quote deleted.');
                        }
                    });
                },
            });
            menus.push({ id: quote.id, trigger, menu });
            row.append(actions);
            return row;
        },
    });
    launch(add, async () => {
        if (await editQuote(createModal, add)) {
            form.reset();
            await refresh('Quote saved.');
        }
    });
    const authors = root.querySelector('[data-personal-author-manage]');
    launch(authors, () => manageAuthors(createModal, authors, load));
    launch(clear, async () => {
        form.reset();
        if (await load()) (form.hidden ? add : form.elements.q).focus({ preventScroll: true });
    });
    void load();
}

export function openPersonalQuotePicker(trigger, createModal, { select, signal }) {
    const content = element('div', '', 'library-search-content');
    const form = element('form', '', 'library-search-form');
    const search = field(form, 'Search personal quotes', 'q', { type: 'search', maxLength: 160 });
    const controls = element('div', '', 'saved-card-actions');
    const submit = button('Search');
    submit.type = 'submit';
    const add = button('Add personal quote', true);
    controls.append(submit, add);
    form.append(controls);
    const list = element('div', '', 'personal-quote-picker-results');
    const status = element('p');
    status.setAttribute('role', 'status');
    const more = button('Load more');
    more.hidden = true;
    content.append(form, status, list, more);
    const lifetime = new AbortController();
    const pickerSignal = AbortSignal.any([signal, lifetime.signal]);
    const onAbort = () => { void modal.close(); };
    const modal = createModal({
        title: 'Personal Quotes', content, initialFocus: search, workspaceBridge: false,
        onClose() {
            lifetime.abort();
            signal.removeEventListener('abort', onAbort);
            modal.destroy();
            if (!signal.aborted && trigger.isConnected) trigger.focus({ preventScroll: true });
        },
    });
    let selecting = false;
    async function choose(id) {
        if (selecting || pickerSignal.aborted) return;
        selecting = true;
        modal.setBusy(true, { message: 'Loading quote…' });
        try {
            await select(id, pickerSignal);
            if (pickerSignal.aborted) return;
            modal.setBusy(false);
            await modal.close();
        } catch (error) {
            if (!pickerSignal.aborted) status.textContent = error.message;
        } finally {
            if (!pickerSignal.aborted) modal.setBusy(false);
            selecting = false;
        }
    }
    const load = quoteList({ list, form, status, more, signal: pickerSignal,
        render(quote) {
            const row = quoteItem(quote);
            const use = button('Use this quote', true);
            use.addEventListener('click', () => { void choose(quote.id); });
            row.append(use);
            return row;
        },
    });
    add.addEventListener('click', async () => {
        try {
            const id = await editQuote(createModal, add);
            if (id) await choose(id);
        } catch (error) { status.textContent = error.message; }
    });
    if (signal.aborted || !modal.open()) {
        modal.destroy();
        throw new Error('Personal Quotes could not open.');
    }
    signal.addEventListener('abort', onAbort, { once: true });
    void load();
}
