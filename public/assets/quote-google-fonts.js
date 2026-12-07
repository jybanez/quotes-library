const previewCacheName = 'quotes-google-font-previews-v1';
const cachedIcon = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13h14l2 4v3H3v-3l2-4Zm0 4h.01M8 9l2 2 5-5"/></svg>';

function googleFontRequest(action, params = {}) {
    return '/?' + new URLSearchParams({ action: 'customer-font-google-' + action, ...params });
}

async function fontResponse(response, fallback) {
    if (response.ok) return response;
    const result = await response.json().catch(() => null);
    throw new Error(result?.error || fallback);
}

function styleLabel(style) {
    if (style === 'regular') return 'Regular';
    if (style === 'italic') return 'Italic';
    return style.replace('italic', ' Italic');
}

function defaultStyle(family) {
    return family.styles.includes('regular') ? 'regular' : family.styles[0];
}

function previewUrl({ family, version }, style) {
    return new URL(googleFontRequest('preview', { family, version, style }), location.origin).href;
}

async function openPreviewCache() {
    try {
        return await globalThis.caches?.open(previewCacheName);
    } catch {
        // Storage can be unavailable in private browsing or by browser policy.
        return undefined;
    }
}

async function decodePreview(bytes, choice) {
    const [face, digest] = await Promise.all([
        new FontFace('QuoteCardGooglePreview', bytes).load(),
        crypto.subtle.digest('SHA-256', bytes),
    ]);
    const checksum = Array.from(new Uint8Array(digest), value => value.toString(16).padStart(2, '0')).join('');
    return { face, selection: { ...choice, digest: checksum } };
}

async function readPreview(cache, key, choice) {
    try {
        const hit = await cache?.match(key);
        if (!hit) return null;
        return await decodePreview(await hit.arrayBuffer(), choice);
    } catch {
        await cache?.delete(key).catch(() => {});
        return null;
    }
}

async function savePreview(cache, key, bytes) {
    try {
        // Store only the validated public font bytes, with no account headers.
        await cache?.put(key, new Response(bytes));
    } catch {
        // A full or disabled cache must not prevent preview or import.
    }
}

export function openGoogleFontBrowser(createModal, quoteText, onImport) {
    const content = document.createElement('div');
    content.className = 'quote-google-fonts';
    content.innerHTML = `
        <div class="quote-google-font-browser">
            <label>Search font families <input class="ui-input" type="search" maxlength="160"></label>
            <fieldset class="quote-google-font-families" aria-label="Font families">
                <div data-family-list></div>
                <p data-no-families role="status" hidden>No font families match your search.</p>
            </fieldset>
        </div>
        <div class="quote-google-font-preview">
            <label>Style <select class="ui-input" data-style></select></label>
            <blockquote class="quote-google-font-sample" aria-label="Quote preview" tabindex="0"></blockquote>
            <p data-feedback role="status"></p>
            <button type="button" class="ui-button" data-retry hidden>Retry</button>
        </div>`;

    const search = content.querySelector('[type="search"]');
    const families = content.querySelector('fieldset');
    const familyList = content.querySelector('[data-family-list]');
    const noFamilies = content.querySelector('[data-no-families]');
    const styles = content.querySelector('[data-style]');
    const preview = content.querySelector('.quote-google-font-sample');
    const status = content.querySelector('[data-feedback]');
    const retry = content.querySelector('[data-retry]');
    const catalogRequest = new AbortController();
    const loadedPreviews = new Map();
    const cacheIndicators = new Map();
    let persistentKeys = new Set();
    let cacheScan = 0;
    let catalog = [];
    let selectedFamily;
    let selection;
    let face;
    let previewRequest;
    let retryAction;
    let closed = false;
    let importing = false;
    preview.textContent = quoteText;

    function feedback(message = '', next = null) {
        status.textContent = message;
        retryAction = next;
        retry.hidden = next === null;
    }

    function clearPreview() {
        previewRequest?.abort();
        previewRequest = undefined;
        if (face) document.fonts.delete(face);
        face = undefined;
        selection = undefined;
        preview.style.removeProperty('font-family');
        importButton.disabled = true;
    }

    function applyPreview(loaded) {
        face = loaded.face;
        document.fonts.add(face);
        selection = loaded.selection;
        preview.style.fontFamily = face.family;
    }

    async function refreshCacheIndicators() {
        const scan = ++cacheScan;
        let keys;
        try {
            keys = await (await openPreviewCache())?.keys();
        } catch {
            keys = [];
        }
        if (closed || scan !== cacheScan) return;
        persistentKeys = new Set(keys?.map(key => key.url));
        for (const [key, indicator] of cacheIndicators) {
            indicator.hidden = !persistentKeys.has(key);
        }
    }

    async function showStyle() {
        clearPreview();
        const entry = selectedFamily;
        if (!entry || !styles.value) return;
        const choice = { family: entry.family, version: entry.version, style: styles.value };
        const key = previewUrl(entry, choice.style);
        feedback();
        if (modal.isBusy()) modal.setBusy(false);
        const cached = loadedPreviews.get(key);
        if (cached) {
            applyPreview(cached);
            importButton.disabled = false;
            void refreshCacheIndicators();
            return;
        }
        const controller = new AbortController();
        previewRequest = controller;
        try {
            const cache = await openPreviewCache();
            if (controller.signal.aborted) return;
            let result = await readPreview(cache, key, choice);
            if (controller.signal.aborted) return;
            if (!result) {
                void refreshCacheIndicators();
                modal.setBusy(true, { message: 'Loading font preview…' });
                const response = await fontResponse(await fetch(key, {
                    signal: controller.signal, cache: 'no-store',
                }), 'The font preview could not be loaded.');
                const bytes = await response.arrayBuffer();
                result = await decodePreview(bytes, choice);
                if (controller.signal.aborted) return;
                await savePreview(cache, key, bytes);
                if (controller.signal.aborted) return;
                void refreshCacheIndicators();
            }
            loadedPreviews.set(key, result);
            applyPreview(result);
        } catch (error) {
            if (!controller.signal.aborted) feedback(error.message, showStyle);
        } finally {
            if (!closed && previewRequest === controller) {
                if (modal.isBusy()) modal.setBusy(false);
                importButton.disabled = !selection;
            }
        }
    }

    function chooseFamily(entry) {
        selectedFamily = entry;
        styles.replaceChildren(...(entry?.styles ?? []).map(style => new Option(styleLabel(style), style)));
        styles.disabled = !entry;
        if (entry) styles.value = defaultStyle(entry);
        void showStyle();
    }

    function filterFamilies() {
        const query = search.value.trim().toLocaleLowerCase();
        const matches = catalog.filter(item => item.family.toLocaleLowerCase().includes(query));
        const options = document.createDocumentFragment();
        cacheIndicators.clear();
        for (const entry of matches) {
            const label = document.createElement('label');
            const input = document.createElement('input');
            const row = document.createElement('span');
            const name = document.createElement('span');
            const indicator = document.createElement('span');
            const key = previewUrl(entry, defaultStyle(entry));
            row.className = 'quote-google-font-row';
            indicator.className = 'quote-google-font-cache-icon';
            indicator.setAttribute('role', 'img');
            indicator.setAttribute('aria-label', 'Default preview cached');
            indicator.title = 'Default preview cached';
            indicator.innerHTML = cachedIcon;
            indicator.hidden = !persistentKeys.has(key);
            cacheIndicators.set(key, indicator);
            input.type = 'radio';
            input.name = 'google-font-family';
            input.value = entry.family;
            input.checked = selectedFamily === entry;
            name.textContent = entry.family;
            row.append(name, indicator);
            label.append(input, row);
            options.append(label);
        }
        familyList.replaceChildren(options);
        families.scrollTop = 0;
        noFamilies.hidden = matches.length > 0;
    }

    async function loadCatalog() {
        feedback();
        modal.setBusy(true, { message: 'Loading Google Fonts…' });
        try {
            const response = await fontResponse(await fetch(googleFontRequest('catalog'), {
                headers: { Accept: 'application/json' }, signal: catalogRequest.signal, cache: 'no-store',
            }), 'The Google Fonts catalog could not be loaded.');
            const result = await response.json();
            if (closed) return;
            catalog = result.families;
            noFamilies.textContent = catalog.length === 0
                ? 'No Google Fonts are available to import.'
                : 'No font families match your search.';
            filterFamilies();
            void refreshCacheIndicators();
        } catch (error) {
            if (!closed) feedback(error.message, loadCatalog);
        } finally {
            if (!closed) {
                modal.setBusy(false);
                search.disabled = families.disabled = catalog.length === 0;
            }
        }
    }

    const modal = createModal({
        title: 'Browse Google Fonts', content, size: 'lg', draggable: false, workspaceBridge: false, autoBusy: false,
        closeWhileBusy: true, escapeCloseWhileBusy: true, cancelBusy: false,
        initialFocus: search,
        actions: [
            { id: 'close', label: 'Close' },
            { id: 'import', label: 'Import font', className: 'quote-google-font-import', variant: 'primary',
                onClick: async () => {
                    if (!selection || importing) return false;
                    importing = true;
                    feedback();
                    modal.update({ closeWhileBusy: false, escapeCloseWhileBusy: false });
                    modal.setBusy(true, { message: 'Importing font…' });
                    try {
                        const response = await fontResponse(await fetch(googleFontRequest('import'), {
                            method: 'POST',
                            headers: {
                                Accept: 'application/json',
                                'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content,
                            },
                            body: new URLSearchParams(selection),
                        }), 'The Google Font could not be imported.');
                        onImport(await response.json());
                        return true;
                    } catch (error) {
                        if (!closed) feedback(error.message);
                        return false;
                    } finally {
                        importing = false;
                        if (!closed) {
                            modal.setBusy(false);
                            modal.update({ closeWhileBusy: true, escapeCloseWhileBusy: true });
                        }
                    }
                } },
        ],
        onClose() {
            closed = true;
            catalogRequest.abort();
            clearPreview();
            loadedPreviews.clear();
            modal.destroy();
        },
    });
    const importButton = modal.refs.footer.querySelector('.quote-google-font-import');
    search.disabled = families.disabled = styles.disabled = importButton.disabled = true;
    search.addEventListener('input', () => {
        filterFamilies();
        void refreshCacheIndicators();
    });
    window.addEventListener('focus', refreshCacheIndicators, { signal: catalogRequest.signal });
    families.addEventListener('change', event => {
        const family = catalog.find(item => item.family === event.target.value);
        if (family) chooseFamily(family);
    });
    styles.addEventListener('change', () => void showStyle());
    retry.addEventListener('click', () => retryAction?.());
    if (!modal.open()) {
        modal.destroy();
        throw new Error('The Google Fonts browser could not open.');
    }
    void loadCatalog();
}
