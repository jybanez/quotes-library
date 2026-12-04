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

    async function showStyle() {
        clearPreview();
        const entry = selectedFamily;
        if (!entry || !styles.value) return;
        const choice = { family: entry.family, version: entry.version, style: styles.value };
        const cacheKey = JSON.stringify([choice.family, choice.version, choice.style]);
        const cached = loadedPreviews.get(cacheKey);
        feedback();
        if (cached) {
            applyPreview(cached);
            if (modal.isBusy()) modal.setBusy(false);
            importButton.disabled = false;
            return;
        }
        const controller = new AbortController();
        previewRequest = controller;
        modal.setBusy(true, { message: 'Loading font preview…' });
        try {
            const response = await fontResponse(await fetch(googleFontRequest('preview', choice), {
                signal: controller.signal, cache: 'no-store',
            }), 'The font preview could not be loaded.');
            const bytes = await response.arrayBuffer();
            const [loaded, digest] = await Promise.all([
                new FontFace('QuoteCardGooglePreview', bytes).load(),
                crypto.subtle.digest('SHA-256', bytes),
            ]);
            if (controller.signal.aborted) return;
            choice.digest = Array.from(new Uint8Array(digest), value => value.toString(16).padStart(2, '0')).join('');
            const result = { face: loaded, selection: choice };
            loadedPreviews.set(cacheKey, result);
            applyPreview(result);
        } catch (error) {
            if (!controller.signal.aborted) feedback(error.message, showStyle);
        } finally {
            if (!closed && previewRequest === controller) {
                modal.setBusy(false);
                importButton.disabled = !selection;
            }
        }
    }

    function chooseFamily(entry) {
        selectedFamily = entry;
        styles.replaceChildren(...(entry?.styles ?? []).map(style => new Option(styleLabel(style), style)));
        styles.disabled = !entry;
        if (entry?.styles.includes('regular')) styles.value = 'regular';
        void showStyle();
    }

    function filterFamilies() {
        const query = search.value.trim().toLocaleLowerCase();
        const matches = catalog.filter(item => item.family.toLocaleLowerCase().includes(query));
        const options = document.createDocumentFragment();
        for (const entry of matches) {
            const label = document.createElement('label');
            const input = document.createElement('input');
            const name = document.createElement('span');
            input.type = 'radio';
            input.name = 'google-font-family';
            input.value = entry.family;
            input.checked = selectedFamily === entry;
            name.textContent = entry.family;
            label.append(input, name);
            options.append(label);
        }
        familyList.replaceChildren(options);
        families.scrollTop = 0;
        noFamilies.hidden = matches.length > 0;
    }

    async function loadCatalog() {
        feedback('Loading Google Fonts…');
        try {
            const response = await fontResponse(await fetch(googleFontRequest('catalog'), {
                headers: { Accept: 'application/json' }, signal: catalogRequest.signal, cache: 'no-store',
            }), 'The Google Fonts catalog could not be loaded.');
            const result = await response.json();
            if (closed) return;
            catalog = result.families;
            search.disabled = families.disabled = false;
            filterFamilies();
            feedback();
        } catch (error) {
            if (!closed) feedback(error.message, loadCatalog);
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
                    importButton.disabled = search.disabled = families.disabled = styles.disabled = true;
                    feedback('Importing font…');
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
                        if (!closed) importButton.disabled = search.disabled = families.disabled = styles.disabled = false;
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
    search.addEventListener('input', filterFamilies);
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
