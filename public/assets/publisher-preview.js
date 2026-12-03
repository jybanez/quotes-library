import { el } from './office-form.js';
import { startCatalogOperations } from './catalog-operations.js?v=535';
import { startWebsitePublication } from './website-publication.js?v=557.2';

const exclusionText = {
    withdrawn: 'Quote withdrawn', duplicate: 'Duplicate or merged variant', source_unverified: 'Source verification required',
    attribution_unverified: 'Attribution verification required', editorial_not_current: 'Current editorial approval required',
    rights_missing: 'No clearance for this country and use', rights_withdrawn: 'Rights withdrawn',
    rights_denied: 'Rights denied', rights_restricted: 'Rights restricted', rights_not_current: 'Rights decision needs renewed review',
    rights_expired: 'Rights clearance expired', uncategorized: 'Category required',
    catalog_restricted: 'Catalog restriction', catalog_correction: 'Correction needs renewed review',
};

function renderCoverage(host, coverage) {
    const table = el('table');
    const header = table.createTHead().insertRow();
    for (const title of ['Category', 'Eligible canonical quotes', 'Gap to 366']) {
        const cell = el('th', title);
        cell.scope = 'col';
        header.append(cell);
    }
    const body = table.createTBody();
    for (const category of coverage) {
        const row = body.insertRow();
        const label = el('th', category.label);
        label.scope = 'row';
        row.append(label);
        row.insertCell().textContent = category.eligible;
        row.insertCell().textContent = category.gap;
    }
    host.replaceChildren(table);
}

export async function startPublisherPreview({ request, uiLoader, showError }) {
    const [options, createGrid, createDrawer, createModal] = await Promise.all([
        request('publishing-options'), uiLoader.get('ui.grid'), uiLoader.get('ui.drawer'), uiLoader.get('ui.action.modal'),
    ]);
    const form = document.querySelector('#preview-scope');
    const total = document.querySelector('#preview-total');
    const coverage = document.querySelector('#preview-coverage');
    const quotes = document.querySelector('#preview-quotes');
    for (const [name, choices] of Object.entries({
        country: options.countries, language: Object.fromEntries((options.languages.length ? options.languages : ['en']).map(code => [code, code])),
        use: options.uses,
    })) {
        for (const [value, label] of Object.entries(choices)) {
            const option = el('option', label);
            option.value = value;
            form.elements[name].append(option);
        }
    }
    form.elements.country.value = 'PH';
    if (options.languages.includes('en')) form.elements.language.value = 'en';
    let scope = Object.fromEntries(new FormData(form));
    let generation = 0;
    async function refresh(query) {
        const current = ++generation;
        try {
            const preview = await request('publisher-preview', { params: { ...scope, ...query } });
            if (generation !== current) return;
            const scopeName = scope.country + ' · ' + scope.language + ' · ' + options.uses[scope.use];
            total.textContent = scopeName + ' · ' + preview.eligible + ' eligible of ' + preview.catalog_total;
            renderCoverage(coverage, preview.coverage);
            quotes.hidden = false;
            grid.update(preview.rows, { totalRows: preview.total });
        } catch (error) {
            if (generation === current) {
                coverage.replaceChildren();
                total.textContent = '';
                quotes.hidden = true;
                showError(error);
            }
        }
    }
    const resultLabel = row => row.exclusion ? exclusionText[row.exclusion] : 'Eligible';
    const grid = createGrid(quotes, [], {
        mode: 'remote', enableSearch: true, enablePagination: true, pageSize: 20, totalRows: 0,
        columns: [
            { key: 'candidate_id', label: 'Candidate ID' },
            { key: 'exact_text', label: 'Quote', renderCell({ row }) {
                return row.exact_text.length > 180 ? row.exact_text.slice(0, 180) + '…' : row.exact_text;
            } },
            { key: 'author', label: 'Author' },
            { key: 'categories', label: 'Category' },
            { key: 'exclusion', label: 'Eligibility', renderCell({ row }) { return resultLabel(row); } },
            { key: 'open', label: 'Details', renderCell({ row }) {
                const button = el('button', 'Open');
                button.type = 'button';
                button.addEventListener('click', () => {
                    try {
                        const drawer = createDrawer({
                            title: row.candidate_id || 'Quote #' + row.id, position: 'right', panelClass: 'quotes-drawer',
                        });
                        drawer.body.append(el('blockquote', row.exact_text, 'preserve-lines'),
                            el('p', row.author || 'Attribution unresolved'), el('p', resultLabel(row)));
                        drawer.open(document.body);
                    } catch (error) {
                        showError(error);
                    }
                });
                return button;
            } },
        ],
        onQueryChange: refresh,
    });
    const refreshCatalog = startCatalogOperations({ request, createModal, onRevocation: () => refresh(grid.getQuery()) });
    const updateCatalogScope = () => refreshCatalog({ ...scope, useLabel: options.uses[scope.use] });
    form.addEventListener('submit', event => {
        event.preventDefault();
        scope = Object.fromEntries(new FormData(form));
        showError({ message: '' });
        void updateCatalogScope();
        if (grid.getQuery().page !== 1) grid.setQuery({ page: 1 });
        else void refresh(grid.getQuery());
    });
    form.querySelector('button').disabled = false;
    await Promise.all([refresh(grid.getQuery()), updateCatalogScope(),
        startWebsitePublication({ request, createGrid, createModal, exclusionText, showError })]);
}
