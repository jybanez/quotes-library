import { prepareHelpers } from './helpers-ui.js?v=0.21.344-navbar';
import { reloadWhenSandboxPlanMatches } from './sandbox-activation.js?v=1';

const triggers = document.querySelectorAll('[data-sandbox-upgrade]');
const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
let upgrading = false;
if (csrf) for (const trigger of triggers) {
    const feedback = trigger.parentElement.querySelector('[data-sandbox-upgrade-status]');
    const refresh = trigger.parentElement.querySelector('[data-sandbox-upgrade-refresh]');
    refresh.addEventListener('click', () => window.location.reload());
    trigger.addEventListener('click', async () => {
        if (upgrading) return;
        upgrading = true;
        trigger.disabled = true;
        feedback.textContent = '';
        let accepted = false;
        try {
            const loader = await prepareHelpers('ui.busy.overlay');
            const createBusy = await loader.get('ui.busy.overlay');
            const busy = createBusy({ fullscreen: true, visible: false, text: 'Checking upgrade price…' });
            let preview;
            try {
                busy.show();
                preview = await upgradeRequest('preview', { plan: trigger.dataset.sandboxUpgrade });
            } finally {
                busy.destroy();
            }
            const modals = await prepareHelpers('ui.form.modal');
            const createModal = await modals.get('ui.form.modal');
            await new Promise((resolve, reject) => {
                const modal = createModal({
                    title: 'Upgrade to ' + preview.offerLabel,
                    context: { summary: preview.scheduled
                        ? preview.offerLabel + ' access ends on the scheduled cancellation date.'
                        : 'Review the prorated charge before confirming the upgrade.' },
                    submitLabel: 'Confirm upgrade',
                    size: 'sm',
                    workspaceBridge: false,
                    async onSubmit(values, context) {
                        try {
                            await upgradeRequest('confirm', { quote: preview.token });
                            accepted = true;
                            return true;
                        } catch (error) {
                            context.setFormError(error.message);
                            return false;
                        }
                    },
                    onClose() { resolve(); },
                });
                const totals = document.createElement('dl');
                totals.className = 'sandbox-upgrade-totals';
                for (const [label, value] of Object.entries(preview.rows)) {
                    const row = document.createElement('div');
                    const term = document.createElement('dt');
                    const detail = document.createElement('dd');
                    term.textContent = label;
                    detail.textContent = value;
                    row.append(term, detail);
                    totals.append(row);
                }
                modal.refs.form.prepend(totals);
                if (!modal.open()) reject(new Error('The upgrade confirmation could not open. Try again.'));
            });
            if (accepted) {
                feedback.textContent = 'Upgrade accepted. Waiting for plan activation…';
                if (await reloadWhenSandboxPlanMatches(preview.offerPlan, csrf)) return;
                feedback.textContent = 'Upgrade accepted. Refresh this page to check your plan.';
                refresh.hidden = false;
                refresh.focus({ preventScroll: true });
            }
        } catch (error) {
            feedback.textContent = error.message || 'Paddle Sandbox could not prepare this upgrade.';
        } finally {
            if (!accepted) {
                upgrading = false;
                trigger.disabled = false;
                trigger.focus({ preventScroll: true });
            }
        }
    });
}

async function upgradeRequest(intent, fields) {
    const response = await fetch('/sandbox-billing/?change=upgrade&modal=1', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf },
        body: new URLSearchParams({ intent, ...fields }),
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'Paddle Sandbox could not complete the upgrade.');
    return result;
}
