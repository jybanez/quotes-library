const maxResults = 60;
const sampleText = 'The quick brown fox jumps over the lazy dog.';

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

export function openGoogleFontBrowser(createModal, onImport) {
    const content = document.createElement('div');
    content.className = 'quote-google-fonts';
    content.innerHTML = `
        <label>Search font families <input class="ui-input" type="search" maxlength="160"></label>
        <label>Font family <select class="ui-input" data-family></select></label>
        <label>Style <select class="ui-input" data-style></select></label>
        <label>Sample text <input class="ui-input" data-sample type="text" maxlength="180"></label>
        <p class="quote-google-font-sample" aria-label="Font preview" hidden></p>
        <p role="status"></p>
        <button type="button" class="ui-button" data-retry hidden>Retry</button>`;

    const search = content.querySelector('[type="search"]');
    const families = content.querySelector('[data-family]');
    const styles = content.querySelector('[data-style]');
    const sample = content.querySelector('[data-sample]');
    const preview = content.querySelector('.quote-google-font-sample');
    const status = content.querySelector('[role="status"]');
    const retry = content.querySelector('[data-retry]');
    const catalogRequest = new AbortController();
    let catalog = [];
    let selection;
    let face;
    let previewRequest;
    let retryAction;
    let closed = false;
    let importing = false;
    sample.value = sampleText;

    function feedback(message = '', next = null) {
        status.textContent = message;
        retryAction = next;
        retry.hidden = next === null;
    }

    function clearPreview() {
        previewRequest?.abort();
        if (face) document.fonts.delete(face);
        face = undefined;
        selection = undefined;
        preview.hidden = true;
        importButton.disabled = true;
    }

    async function showStyle() {
        clearPreview();
        const entry = catalog.find(item => item.family === families.value);
        if (!entry || !styles.value) return;
        const choice = { family: entry.family, version: entry.version, style: styles.value };
        const controller = new AbortController();
        previewRequest = controller;
        feedback('Loading font preview…');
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
            face = loaded;
            document.fonts.add(face);
            choice.digest = Array.from(new Uint8Array(digest), value => value.toString(16).padStart(2, '0')).join('');
            selection = choice;
            preview.style.fontFamily = face.family;
            preview.textContent = sample.value || sampleText;
            preview.hidden = false;
            importButton.disabled = false;
            feedback();
        } catch (error) {
            if (!controller.signal.aborted) feedback(error.message, showStyle);
        }
    }

    function chooseFamily() {
        const entry = catalog.find(item => item.family === families.value);
        styles.replaceChildren(...(entry?.styles ?? []).map(style => new Option(styleLabel(style), style)));
        styles.disabled = !entry;
        if (entry?.styles.includes('regular')) styles.value = 'regular';
        void showStyle();
    }

    function filterFamilies() {
        const selected = families.value;
        const query = search.value.trim().toLocaleLowerCase();
        const matches = catalog.filter(item => item.family.toLocaleLowerCase().includes(query));
        const shown = matches.slice(0, maxResults);
        families.replaceChildren(new Option('Choose a font family', ''), ...shown.map(item => new Option(item.family)));
        families.disabled = shown.length === 0;
        if (shown.some(item => item.family === selected)) {
            families.value = selected;
            return;
        }
        chooseFamily();
        feedback(shown.length === 0 ? 'No font families match your search.'
            : matches.length > maxResults ? 'Showing the first 60 families. Refine your search for more results.' : '');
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
            search.disabled = false;
            filterFamilies();
        } catch (error) {
            if (!closed) feedback(error.message, loadCatalog);
        }
    }

    const modal = createModal({
        title: 'Browse Google Fonts', content, size: 'sm', draggable: false, workspaceBridge: false, autoBusy: false,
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
            modal.destroy();
        },
    });
    const importButton = modal.refs.footer.querySelector('.quote-google-font-import');
    search.disabled = families.disabled = styles.disabled = importButton.disabled = true;
    search.addEventListener('input', filterFamilies);
    families.addEventListener('change', chooseFamily);
    styles.addEventListener('change', () => void showStyle());
    sample.addEventListener('input', () => { preview.textContent = sample.value || sampleText; });
    retry.addEventListener('click', () => retryAction?.());
    if (!modal.open()) {
        modal.destroy();
        throw new Error('The Google Fonts browser could not open.');
    }
    void loadCatalog();
}
