import { el } from './office-form.js';

const listingLabels = {
    never_listed: 'Not listed',
    listed: 'Listed',
    unlisted: 'Unlisted',
    withheld: 'Withheld',
};

const nextSteps = {
    source_unverified: 'A Reviewer must verify the source and attribution.',
    attribution_unverified: 'A Reviewer must document the attribution.',
    editorial_not_current: 'A Reviewer must record editorial approval for the current source review.',
    rights_missing: 'A Reviewer with the rights grant must assess website display rights for this territory.',
    rights_not_current: 'A Reviewer with the rights grant must assess display rights for the current source review.',
    rights_expired: 'A Reviewer with the rights grant can check whether display clearance can be renewed.',
    rights_denied: 'A Reviewer with the rights grant can review the recorded denial.',
    rights_restricted: 'A Reviewer with the rights grant can review the recorded restrictions.',
    rights_withdrawn: 'A Reviewer with the rights grant can review the withdrawal.',
    duplicate: 'A Reviewer must identify the canonical quote for publication review.',
    uncategorized: 'A Reviewer must resolve the missing category.',
    withdrawn: 'A Reviewer must review the withdrawal before further publication.',
    catalog_restricted: 'The Publisher can review the recorded restriction with the Reviewer.',
    catalog_correction: 'A Reviewer must complete the source review for the correction.',
};

export async function startWebsitePublication({ request, createGrid, createModal, exclusionText, showError }) {
    const panel = document.querySelector('#website-publication');
    const form = panel.querySelector('form');
    const host = panel.querySelector('[data-website-results]');
    const status = panel.querySelector('[data-website-status]');
    const delivery = panel.querySelector('[data-website-delivery]');
    let scope = Object.fromEntries(new FormData(form));
    let generation = 0;
    let dialogOpen = false;

    async function refresh(query) {
        const current = ++generation;
        try {
            const result = await request('website-list', { params: { ...scope, ...query } });
            if (current !== generation) return;
            host.hidden = false;
            const count = result.country + ' · ' + result.language + ' · Territory review · '
                + result.eligible + ' eligible of ' + result.catalog_total;
            let guidance = '';
            if (!result.catalog_total) {
                guidance = ' No quotes are available for this scope.';
            } else if (!result.eligible) {
                guidance = scope.result === 'eligible'
                    ? ' No quotes meet the requirements. Choose All quotes and check eligibility to see the blockers.'
                    : ' No quotes meet territory review requirements. See Website actions for the next reviewer step.';
            } else if (!result.total) {
                guidance = ' No quotes match the current filter and search.';
            }
            status.textContent = count + '.' + guidance;
            const ownerDelivery = result.owner_published + ' quotes are live on the public website under recorded owner approval. ';
            delivery.textContent = ownerDelivery + (result.verified_visitor_mapping
                ? 'Territory listings are available to verified visitors in this territory.'
                : 'Territory listings require a verified visitor map.');
            grid.update(result.rows, { totalRows: result.total });
        } catch (error) {
            if (current !== generation) return;
            host.hidden = true;
            status.textContent = error.message;
            delivery.textContent = '';
            showError(error);
        }
    }

    function confirm(row, operation, trigger, country) {
        if (dialogOpen) return;
        const publishing = operation === 'publish';
        const title = publishing ? 'Publish to website' : 'Unlist from website';
        const content = el('div', null, 'office-form');
        content.append(el('p', (row.candidate_id || 'Quote #' + row.id) + ' · ' + country + ' · English'));
        const reason = el('textarea');
        if (!publishing) {
            const label = el('label', 'Reason for unlisting');
            reason.required = true;
            reason.maxLength = 500;
            reason.rows = 3;
            label.append(reason);
            content.append(label);
        }
        const feedback = el('p', null, 'form-error');
        feedback.setAttribute('role', 'alert');
        content.append(feedback);
        try {
            const requestId = crypto.randomUUID().replaceAll('-', '');
            const modal = createModal({
                title,
                content,
                actions: [
                    { id: 'cancel', label: 'Cancel', variant: 'ghost' },
                    { id: 'save', label: publishing ? 'Confirm publication' : 'Confirm unlisting',
                        variant: publishing ? 'primary' : 'danger', async onClick() {
                            if (!publishing && !reason.value.trim()) {
                                feedback.textContent = 'Enter a reason for unlisting.';
                                reason.focus();
                                return false;
                            }
                            const body = new FormData();
                            for (const [name, value] of Object.entries({
                                id: row.id, country, review_version: row.review_version,
                                listing_revision: row.listing_revision, request_id: requestId,
                            })) body.set(name, value);
                            if (!publishing) body.set('reason', reason.value);
                            try {
                                await request('website-' + operation, { body });
                                void refresh(grid.getQuery());
                                return true;
                            } catch (error) {
                                feedback.textContent = error.message;
                                return false;
                            }
                        } },
                ],
                onClose() { dialogOpen = false; modal.destroy(); },
            });
            dialogOpen = true;
            trigger.focus();
            if (modal.open() === false) throw new Error('The Helper website listing dialog did not open.');
        } catch (error) {
            dialogOpen = false;
            showError(error);
        }
    }

    const grid = createGrid(host, [], {
        mode: 'remote', enableSearch: true, enablePagination: true, pageSize: 20, totalRows: 0,
        columns: [
            { key: 'candidate_id', label: 'Quote ID', renderCell: ({ row }) => row.candidate_id || '#' + row.id },
            { key: 'exact_text', label: 'Quote', renderCell: ({ row }) => row.exact_text.length > 180
                ? row.exact_text.slice(0, 180) + '…' : row.exact_text },
            { key: 'author', label: 'Author' },
            { key: 'exclusion', label: 'Display eligibility', renderCell: ({ row }) => row.exclusion
                ? exclusionText[row.exclusion] : 'Eligible' },
            { key: 'listing', label: 'Website listing', renderCell: ({ row }) => listingLabels[row.listing] },
            { key: 'action', label: 'Website actions', renderCell({ row }) {
                const group = el('div', null, 'website-actions');
                if (row.exclusion) {
                    group.append(el('strong', 'Publishing blocked'), el('p', nextSteps[row.exclusion]));
                }
                const country = scope.country;
                for (const [operation, label] of [
                    ...(!row.exclusion && row.listing !== 'listed' ? [['publish', 'Publish to website']] : []),
                    ...(['listed', 'withheld'].includes(row.listing) ? [['unlist', 'Unlist']] : []),
                ]) {
                    const control = el('button', label);
                    control.type = 'button';
                    control.addEventListener('click', () => confirm(row, operation, control, country));
                    group.append(control);
                }
                return group;
            } },
        ],
        onQueryChange: refresh,
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        scope = Object.fromEntries(new FormData(form));
        host.hidden = true;
        if (grid.getQuery().page !== 1) grid.setQuery({ page: 1 });
        else void refresh(grid.getQuery());
    });
    form.querySelector('button').disabled = false;
    await refresh(grid.getQuery());
}
