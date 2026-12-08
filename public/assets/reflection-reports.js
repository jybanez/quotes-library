export async function mountDiscussionReports(panel, { request, uiLoader }) {
    const isCollection = panel.hasAttribute('data-collection-comment-reports');
    const subject = isCollection ? 'comment' : 'reflection';
    const reportAction = isCollection ? 'collection-comment-reports' : 'reflection-reports';
    const reviewAction = isCollection ? 'collection-comment-review' : 'reflection-review';
    const removalLabel = 'Remove ' + subject;
    const list = panel.querySelector('ol');
    const feedback = panel.querySelector('[data-report-feedback]');
    const refresh = panel.querySelector('[data-refresh-reports]');
    const createModal = await uiLoader.get('ui.action.modal');

    const element = (tag, text) => {
        const node = document.createElement(tag);
        node.textContent = text;
        return node;
    };

    async function review(report, decision) {
        const body = new FormData();
        body.set('id', report.id);
        body.set('decision', decision);
        if (decision === 'remove') body.set('version', report.version);
        await request(reviewAction, { body });
    }

    function confirmRemoval(report) {
        const content = element('div', isCollection
            ? 'Remove this comment from the public collection?' : 'Remove this reflection from the public quote page?');
        const error = element('p', '');
        error.setAttribute('role', 'alert');
        content.append(error);
        const dialog = createModal({
            title: removalLabel, content, autoBusy: true,
            actions: [
                { id: 'cancel', label: 'Cancel', variant: 'ghost' },
                { id: 'remove', label: removalLabel, variant: 'danger', async onClick() {
                    try {
                        await review(report, 'remove');
                        void load();
                        return true;
                    } catch (failure) {
                        error.textContent = failure.message;
                        return false;
                    }
                } },
            ],
            onClose() { dialog.destroy(); },
        });
        if (dialog.open() === false) {
            dialog.destroy();
            feedback.textContent = 'The confirmation could not open.';
        }
    }

    function reportRow(report) {
        const entry = element('li', '');
        if (isCollection && !report.public_token) {
            entry.append(element('strong', report.collection_name));
        } else {
            const link = element('a', isCollection ? report.collection_name : 'Quote #' + report.quote_id);
            link.href = isCollection ? '/library/collection/' + encodeURIComponent(report.public_token) + '#collection-comments'
                : '/library/quote/' + encodeURIComponent(report.quote_id);
            entry.append(link);
        }
        entry.append(element('p', report.reported_body));
        if (report.current_body === null) {
            entry.append(element('p', 'The ' + subject + ' was already deleted.'));
        } else if (report.current_body !== report.reported_body) {
            entry.append(element('p', 'Current ' + subject + ': ' + report.current_body));
        }
        const dismiss = element('button', 'Dismiss report');
        dismiss.type = 'button';
        dismiss.addEventListener('click', async () => {
            dismiss.disabled = true;
            try {
                await review(report, 'dismiss');
                await load();
            } catch (error) {
                feedback.textContent = error.message;
            } finally {
                dismiss.disabled = false;
            }
        });
        entry.append(dismiss);
        if (report.version) {
            const remove = element('button', removalLabel);
            remove.type = 'button';
            remove.addEventListener('click', () => confirmRemoval(report));
            entry.append(' ', remove);
        }
        return entry;
    }

    async function load() {
        refresh.disabled = true;
        try {
            const { reports } = await request(reportAction);
            list.replaceChildren(...reports.map(reportRow));
            feedback.textContent = reports.length ? '' : 'No pending reports.';
        } catch (error) {
            feedback.textContent = 'Could not load ' + subject + ' reports. ' + error.message;
        } finally {
            refresh.disabled = false;
        }
    }

    refresh.addEventListener('click', () => { void load(); });
    await load();
}
