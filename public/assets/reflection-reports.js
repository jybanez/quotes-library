export async function mountReflectionReports({ request, uiLoader }) {
    const panel = document.querySelector('[data-reflection-reports]');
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
        await request('reflection-review', { body });
    }

    function confirmRemoval(report) {
        const content = element('div', 'Remove this reflection from the public quote page?');
        const error = element('p', '');
        error.setAttribute('role', 'alert');
        content.append(error);
        const dialog = createModal({
            title: 'Remove reflection', content, autoBusy: true,
            actions: [
                { id: 'cancel', label: 'Cancel', variant: 'ghost' },
                { id: 'remove', label: 'Remove reflection', variant: 'danger', async onClick() {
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
        const link = element('a', 'Quote #' + report.quote_id);
        link.href = '/library/quote/' + encodeURIComponent(report.quote_id);
        entry.append(link, element('p', report.reported_body));
        if (report.current_body === null) {
            entry.append(element('p', 'The reflection was already deleted.'));
        } else if (report.current_body !== report.reported_body) {
            entry.append(element('p', 'Current reflection: ' + report.current_body));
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
            const remove = element('button', 'Remove reflection');
            remove.type = 'button';
            remove.addEventListener('click', () => confirmRemoval(report));
            entry.append(' ', remove);
        }
        return entry;
    }

    async function load() {
        refresh.disabled = true;
        try {
            const { reports } = await request('reflection-reports');
            list.replaceChildren(...reports.map(reportRow));
            feedback.textContent = reports.length ? '' : 'No pending reports.';
        } catch (error) {
            feedback.textContent = 'Could not load reflection reports. ' + error.message;
        } finally {
            refresh.disabled = false;
        }
    }

    refresh.addEventListener('click', () => { void load(); });
    await load();
}
