import { el, enableSubmit, field } from './office-form.js';

const dispositions = {
    advance: 'Advance', hold: 'Hold', replace: 'Replace', approved: 'Approve',
    rejected: 'Reject', duplicate: 'Mark as duplicate',
};
const rightStatuses = { cleared: 'Cleared', restricted: 'Restricted', denied: 'Denied', withdrawn: 'Withdrawn' };
const useLabels = {
    diary_offline_pack: 'Diary offline pack', diary_share_card: 'Diary share card',
    public_web_display: 'Public website display', public_web_copy: 'Public website attributed copy',
    public_web_share_card: 'Public website share card',
};

function hidden(form, name, value) {
    const control = el('input');
    control.type = 'hidden';
    control.name = name;
    control.value = value;
    form.append(control);
    return control;
}

function decisionForm(quote, submitLabel) {
    const form = el('form', null, 'office-form');
    hidden(form, 'id', quote.id);
    hidden(form, 'review_version', quote.review_version);
    const error = el('p', null, 'form-error');
    error.setAttribute('role', 'alert');
    const submit = el('button', submitLabel, 'primary');
    submit.type = 'submit';
    return { form, error, submit };
}

function save(form, action, tab, message, context, refresh) {
    enableSubmit(form, async body => {
        await context.request(action, { body });
        context.toaster.success(message);
        await refresh(tab);
    });
}

function editorialPanel(quote, context, refresh) {
    const { form, error, submit } = decisionForm(quote, 'Save editorial decision');
    const latest = quote.editorial_history[0];
    hidden(form, 'previous_id', latest?.id ?? 0);
    const disposition = field(form, 'Editorial disposition', 'disposition', '', {
        options: [['', 'Choose a disposition'], ...Object.entries(dispositions)], required: true,
    });
    const link = field(form, 'Canonical quote number', 'canonical_quote_id', '', { maxLength: 20 });
    link.inputMode = 'numeric';
    function toggleLink() {
        const active = disposition.value === 'duplicate';
        link.closest('label').hidden = !active;
        link.disabled = !active;
        link.required = active;
    }
    disposition.addEventListener('change', toggleLink);
    toggleLink();
    field(form, 'Reason for editorial decision', 'reason', '', { required: true, rows: 3, maxLength: 5000 });
    form.append(error, submit);
    save(form, 'editorial', 'editorial', 'Editorial decision saved.', context, refresh);
    return form;
}

function scopeOptions(select, choices) {
    for (const [key, value] of Object.entries(choices)) {
        const option = el('option', value);
        option.value = key;
        select.append(option);
    }
}

function decisionHistory(events, type, version) {
    const host = el('div', null, 'review-history');
    if (!events.length) host.append(el('p', 'No ' + type + ' decisions recorded.'));
    for (const item of events) {
        const section = el('section');
        const isRights = type === 'rights';
        const title = isRights
            ? item.country_code + ' · ' + useLabels[item.use_code] + ' · ' + rightStatuses[item.status]
            : dispositions[item.disposition];
        section.append(el('h3', title), el('p', item.actor + ' · ' + item.decided_at + ' UTC'));
        if (item.source_review_version !== version) section.append(el('p', 'Recorded for an earlier source review.'));
        if (isRights) {
            section.append(el('p', 'Basis: ' + item.basis, 'preserve-lines'),
                el('p', 'Evidence: ' + item.evidence, 'preserve-lines'));
            if (item.restrictions) section.append(el('p', 'Restrictions: ' + item.restrictions, 'preserve-lines'));
            if (item.use_code === 'public_web_share_card' && item.status === 'cleared') {
                section.append(el('p', Number(item.author_attribution_required) === 0 ? 'Author attribution is optional.' : 'Author attribution is required.'));
                section.append(el('p', Number(item.translator_attribution_required) === 0
                    ? 'Translator attribution is optional.' : 'Translator attribution is required.'));
            }
            if (item.expires_on) section.append(el('p', 'Expires end of ' + item.expires_on + ' UTC'));
        } else {
            section.append(el('p', item.reason, 'preserve-lines'));
            if (item.canonical_quote_id) section.append(el('p', 'Canonical quote #' + item.canonical_quote_id));
        }
        host.append(section);
    }
    return host;
}

function rightsPanel(quote, context, refresh) {
    const panel = el('div');
    if (!context.rightsAuthority) {
        panel.append(el('p', 'A reviewer with an explicit rights grant can record a territory decision.'));
        return panel;
    }
    const { form, error, submit } = decisionForm(quote, 'Save territory decision');
    submit.disabled = true;
    const latest = hidden(form, 'previous_id', '0');
    const country = field(form, 'Country', 'country', '', { options: [], required: true });
    const use = field(form, 'Distribution use', 'use', '', { options: [], required: true });
    const status = field(form, 'Rights decision', 'status', '', {
        options: [['', 'Choose a decision'], ...Object.entries(rightStatuses)], required: true,
    });
    const state = el('p');
    state.setAttribute('aria-live', 'polite');
    form.append(state);
    field(form, 'Rights basis', 'basis', '', { required: true, rows: 3, maxLength: 5000 });
    field(form, 'Rights evidence', 'evidence', '', { required: true, rows: 3, maxLength: 10000 });
    const restrictions = field(form, 'Restrictions', 'restrictions', '', { rows: 2, maxLength: 5000 });
    const attributionOptions = { options: [['required', 'Required'], ['optional', 'Optional']] };
    const attributionControls = [
        field(form, 'Author attribution', 'author_attribution', 'required', attributionOptions),
        field(form, 'Translator attribution', 'translator_attribution', 'required', attributionOptions),
    ];
    field(form, 'Expiry date (end of UTC day)', 'expires_on', '').type = 'date';
    form.append(error, submit);
    panel.append(form);
    function updateAttribution() {
        const canSetAttribution = use.value === 'public_web_share_card' && status.value === 'cleared' && !restrictions.value.trim();
        for (const control of attributionControls) {
            control.disabled = !canSetAttribution;
            control.parentElement.hidden = !canSetAttribution;
            if (!canSetAttribution) control.value = 'required';
        }
    }
    function showDecision() {
        const current = quote.rights_history.find(row => row.country_code === country.value && row.use_code === use.value);
        latest.value = current?.id ?? 0;
        state.textContent = current ? 'Latest decision: ' + rightStatuses[current.status] : 'No decision for this country and use.';
        for (const control of attributionControls) control.value = 'required';
        updateAttribution();
    }
    for (const control of [country, use]) control.addEventListener('change', showDecision);
    status.addEventListener('change', () => {
        restrictions.required = status.value === 'restricted';
        updateAttribution();
    });
    restrictions.addEventListener('input', updateAttribution);
    context.publishingOptions().then(options => {
        scopeOptions(country, options.countries);
        scopeOptions(use, options.rights_uses);
        country.value = quote.rights_history[0]?.country_code ?? 'PH';
        use.value = quote.rights_history[0]?.use_code ?? 'diary_offline_pack';
        showDecision();
        submit.disabled = false;
    }).catch(failure => { error.textContent = failure.message; });
    save(form, 'territory-rights', 'rights', 'Territory decision saved.', context, refresh);
    return panel;
}

export function addPublishingTabs(quote, context, refresh) {
    const editor = editorialPanel(quote, context, refresh);
    const editorial = el('div');
    editorial.append(editor, el('h3', 'Editorial history'), decisionHistory(quote.editorial_history, 'editorial', quote.review_version));
    const rights = rightsPanel(quote, context, refresh);
    rights.append(el('h3', 'Territory rights history'), decisionHistory(quote.rights_history, 'rights', quote.review_version));
    return [
        { id: 'editorial', label: 'Editorial', content: editorial },
        { id: 'rights', label: 'Territory rights', content: rights },
    ];
}
