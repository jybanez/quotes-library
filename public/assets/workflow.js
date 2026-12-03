import { addPublishingTabs } from './review-decisions.js?v=3';

import { el, enableSubmit, field } from './office-form.js';

const statusText = {
    candidate: 'Candidate', source_traced: 'Source traced', source_verified: 'Source verified',
    disputed: 'Disputed', rejected: 'Rejected',
};
const attributionText = {
    unresolved: 'Unresolved', credited: 'Credited author', anonymous_documented: 'Documented anonymous',
};

export function renderReport(panel, report, context) {
    const host = panel.querySelector('#import-report');
    const preview = Boolean(report.nonce);
    const title = preview ? 'Import preview' : 'Import report #' + report.batch_id;
    const counts = report.totals;
    const description = (preview ? 'Ready to import: ' : 'Imported: ') + counts.imported
        + ' · Skipped: ' + counts.skipped + ' · Invalid: ' + counts.invalid;
    host.replaceChildren(el('h3', title), el('p', report.filename), el('p', description, 'counts'));
    const table = el('table');
    const header = table.createTHead().insertRow();
    for (const heading of ['Line', 'Candidate ID', 'Dataset ID', 'Author', 'Quote preview', 'Result']) {
        const cell = el('th', heading);
        cell.scope = 'col';
        header.append(cell);
    }
    const body = table.createTBody();
    for (const row of report.rows) {
        const tr = body.insertRow();
        let result = row.status;
        if (result === 'imported' && preview) result = 'Ready';
        if (row.error) result = row.error;
        for (const value of [row.line, row.candidate_id, row.source_record_id, row.author, row.quote_preview, result]) {
            tr.insertCell().textContent = value || '—';
        }
    }
    const scroll = el('div', null, 'report-scroll');
    scroll.tabIndex = 0;
    scroll.setAttribute('aria-label', 'Import row results');
    scroll.append(table);
    host.append(scroll);

    if (preview) {
        const button = el('button', 'Confirm import', 'primary');
        button.type = 'button';
        button.addEventListener('click', async () => {
            button.disabled = true;
            const data = new FormData();
            data.set('nonce', report.nonce);
            try {
                renderReport(panel, await context.request('import-commit', { body: data }), context);
                context.toaster.success('Import report saved.');
                await Promise.all([context.refreshQueue(), context.refreshBatches()]);
            } catch (error) {
                context.toaster.error(error.message);
                button.disabled = false;
            }
        });
        host.append(button);
    }
}

export async function loadBatchHistory(panel, context) {
    const result = await context.request('batches');
    const history = panel.querySelector('#batch-history');
    history.replaceChildren();
    if (!result.batches.length) history.append(el('li', 'No imports recorded.'));
    for (const batch of result.batches) {
        const item = el('li');
        const button = el('button', '#' + batch.id + ' · ' + batch.filename);
        button.type = 'button';
        button.addEventListener('click', async () => {
            try {
                const report = await context.request('batch', { params: { id: batch.id } });
                renderReport(panel, report, context);
            } catch (error) {
                context.toaster.error(error.message);
            }
        });
        item.append(button);
        history.append(item);
    }
}

export function openManual(context) {
    const drawer = context.createDrawer({ title: 'New candidate', position: 'right', panelClass: 'quotes-drawer' });
    const form = document.querySelector('#new-form').content.firstElementChild.cloneNode(true);
    enableSubmit(form, async body => {
        const result = await context.request('create', { body });
        context.toaster.success('Candidate saved.');
        drawer.close();
        await Promise.all([context.refreshQueue(), openReview(result.id, context)]);
    });
    drawer.body.append(form);
    drawer.open(document.body);
}

function appendReviewIdentity(form, quote) {
    for (const key of ['id', 'review_version']) {
        const item = el('input');
        item.type = 'hidden';
        item.name = key;
        item.value = quote[key];
        form.append(item);
    }
}

function authorAssociationForm(quote, references) {
    const form = el('form', null, 'office-form');
    appendReviewIdentity(form, quote);
    const mode = el('input');
    mode.type = 'hidden';
    mode.name = 'review_mode';
    mode.value = 'author_link';
    form.append(mode);
    form.append(el('p', 'Current author ' + (quote.author_name || (quote.attribution_status === 'anonymous_documented'
        ? 'Anonymous (documented)' : 'Unresolved'))));
    form.append(el('p', 'Linking an author leaves attribution unresolved. Use Source review to verify attribution or document an anonymous quote.'));
    const options = [['', 'Choose how to link the author']];
    const proposed = quote.proposed_author;
    if (proposed) {
        const details = el('p', 'Research suggestion ' + proposed.display_name + ' · ' + proposed.registry_id);
        if (proposed.reference_url) {
            const reference = el('a', 'Read author research reference');
            reference.href = proposed.reference_url;
            reference.target = '_blank';
            reference.rel = 'noopener noreferrer';
            details.append(' · ', reference);
        }
        form.append(details);
        const id = el('input');
        id.type = 'hidden';
        id.name = 'research_author_id';
        id.value = proposed.id;
        form.append(id);
        options.push(['research', 'Use suggested author']);
    }
    if (references.authors.length) options.push(['existing', 'Choose an existing author']);
    options.push(['unresolved', 'Leave author unresolved']);
    const choice = field(form, 'Author link choice', 'author_choice', '', { options, required: true });
    const author = field(form, 'Existing author', 'author_id', quote.author_id, {
        options: [['', 'Choose an existing author'], ...references.authors.map(row => [row.id, row.label])],
        required: true,
    });
    function updateChoice() {
        author.disabled = choice.value !== 'existing';
        author.parentElement.hidden = author.disabled;
    }
    choice.addEventListener('change', updateChoice);
    updateChoice();
    field(form, 'Reason for author decision', 'reason', '', { required: true, rows: 3, maxLength: 5000 });
    const error = el('p', null, 'form-error');
    error.setAttribute('role', 'alert');
    const submit = el('button', 'Save author link', 'primary');
    submit.type = 'submit';
    form.append(error, submit);
    return form;
}

function reviewForm(quote, references) {
    const form = el('form', null, 'office-form');
    appendReviewIdentity(form, quote);

    field(form, 'Source decision', 'decision', quote.source_status, { options: Object.entries(statusText) });
    field(form, 'Attribution status', 'attribution_status', quote.attribution_status, { options: Object.entries(attributionText) });
    for (const [key, label, records] of [['author', 'Author', references.authors], ['work', 'Work', references.works]]) {
        const picker = field(form, label, key + '_id', quote[key + '_id'], {
            options: [['', 'Choose an existing record or enter a new one'], ...records.map(row => [row.id, row.label])],
        });
        const entry = field(form, 'New ' + label.toLowerCase(), key + '_new', '', { maxLength: 255 });
        entry.addEventListener('input', () => { if (entry.value) picker.value = ''; });
        picker.addEventListener('change', () => { if (picker.value) entry.value = ''; });
    }
    const sourceDate = field(form, 'Original source date (YYYY or YYYY-MM-DD)', 'source_date', quote.source_date, { maxLength: 10 });
    sourceDate.placeholder = 'YYYY or YYYY-MM-DD';
    field(form, 'Edition', 'edition', quote.edition, { maxLength: 255 });
    field(form, 'Exact page, passage or timestamp', 'locator', quote.locator, { maxLength: 255 });
    field(form, 'Translator', 'translator', quote.translator, { maxLength: 255 });
    field(form, 'Source evidence URL', 'evidence_url', quote.evidence_url, { maxLength: 2048 }).type = 'url';
    field(form, 'Evidence note', 'evidence', quote.evidence, { rows: 3, maxLength: 10000 });
    field(form, 'Reason for decision', 'reason', '', { required: true, rows: 3, maxLength: 5000 });
    const error = el('p', null, 'form-error');
    error.setAttribute('role', 'alert');
    const submit = el('button', 'Save review decision', 'primary');
    submit.type = 'submit';
    form.append(error, submit);
    return form;
}

function reviewHistory(events) {
    const result = el('div', null, 'review-history');
    if (!events.length) result.append(el('p', 'No manual review decisions recorded.'));
    for (const event of events) {
        const section = el('section');
        const evidence = event.evidence_snapshot;
        section.append(
            el('h3', evidence.kind === 'author_association' ? 'Author association changed'
                : statusText[event.previous_status] + ' → ' + statusText[event.decision]),
            el('p', event.actor + ' · ' + event.created_at + ' UTC'),
            el('p', event.reason, 'preserve-lines')
        );
        const details = el('details');
        details.append(el('summary', 'Evidence at decision'));
        for (const [label, value] of [
            ['Previous author', evidence.previous_author?.label],
            ['Author', evidence.kind === 'author_association' ? (evidence.author?.label || 'Unresolved') : evidence.author?.label],
            ['Registry ID', evidence.research_registry_id], ['Review version', evidence.review_version],
            ['Attribution', attributionText[evidence.attribution_status]],
            ['Work', evidence.work?.label], ['Original source date', evidence.source_date],
            ['Edition', evidence.edition], ['Location', evidence.locator],
            ['Translator', evidence.translator], ['Evidence URL', evidence.evidence_url], ['Evidence note', evidence.evidence],
        ]) {
            if (value) details.append(el('p', label + ': ' + value, 'preserve-lines'));
        }
        section.append(details);
        result.append(section);
    }
    return result;
}

export async function openReview(id, context) {
    const loadReview = () => Promise.all([
        context.request('candidate', { params: { id } }),
        context.request('references'),
    ]);
    const [quote, references] = await loadReview();
    let tabsUi;
    const drawer = context.createDrawer({
        title: 'Review ' + (quote.candidate_id || '#' + quote.id), position: 'right', panelClass: 'quotes-drawer',
        onClose() { tabsUi?.destroy(); },
    });

    async function refresh(tab) {
        const [updated, updatedReferences] = await loadReview();
        render(updated, updatedReferences, tab);
        drawer.body.querySelector('[role=tab][aria-selected=true]')?.focus();
    }

    function render(record, links, activeId) {
        const summary = el('div', null, 'quote-summary');
        summary.append(el('blockquote', record.exact_text, 'preserve-lines'),
            el('p', 'Quote #' + record.id + ' · ' + record.categories.join(' · ') + ' · ' + statusText[record.source_status]));
        if (record.research_author_label) summary.append(el('p', 'Research author label: ' + record.research_author_label));
        if (record.source_record_id) {
            const provenance = el('p');
            const link = el('a', record.source_dataset);
            link.href = record.dataset_url;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            provenance.append('Research dataset: ', link, ' · Record ' + record.source_record_id + ' · Import #' + record.import_batch_id);
            summary.append(provenance);
        }
        const form = reviewForm(record, links);
        enableSubmit(form, async body => {
            await context.request('review', { body });
            context.toaster.success('Review decision saved.');
            await Promise.all([context.refreshQueue(), refresh('decision')]);
        });
        const authorForm = authorAssociationForm(record, links);
        enableSubmit(authorForm, async body => {
            const result = await context.request('review', { body });
            context.toaster.success(result.changed ? 'Author link saved.' : 'The author link already matches this choice.');
            await Promise.all([context.refreshQueue(), refresh('author')]);
        });
        const tabs = el('div');
        tabsUi?.destroy();
        drawer.body.replaceChildren(summary, tabs);
        tabsUi = context.createTabs(tabs, {
            activeId,
            tabs: [
                { id: 'decision', label: 'Source review', content: form },
                { id: 'author', label: 'Author association', content: authorForm },
                { id: 'history', label: 'Audit history', content: reviewHistory(record.history) },
                ...addPublishingTabs(record, context, refresh),
            ],
        });
    }
    render(quote, references, 'decision');
    drawer.open(document.body);
}
