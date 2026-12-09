import { prepareHelpers } from './helpers-ui.js?v=0.21.343-navbar';

export async function mountCollectionCommentMenus(section) {
    const triggers = section?.querySelectorAll('[data-collection-comment-menu][hidden]');
    if (!triggers?.length) return;

    try {
        const loader = await prepareHelpers('ui.dropdown');
        const [createDropdown, { createIcon }] = await Promise.all([loader.get('ui.dropdown'), loader.get('ui.icons')]);
        for (const trigger of triggers) {
            if (!trigger.hidden || !trigger.isConnected) continue;
            const comment = trigger.closest('.collection-comment');
            const form = comment.querySelector('[data-collection-comment-form]');
            const panels = form.querySelectorAll('[data-comment-action]');
            const editor = form.querySelector('textarea');
            const status = form.querySelector('.collection-comment-status');

            function showAction(action) {
                if (form.getAttribute('aria-busy') === 'true') return;
                editor.value = editor.defaultValue;
                status.textContent = '';
                for (const panel of panels) panel.hidden = panel.dataset.commentAction !== action;
                const focusTarget = action === 'edit' ? editor
                    : action === 'delete' ? form.querySelector('[data-comment-action="delete"] [data-comment-action-cancel]')
                    : trigger;
                requestAnimationFrame(() => focusTarget.focus());
            }

            trigger.append(createIcon('actions.more-horizontal', { size: 20, decorative: true }));
            createDropdown(trigger, [
                { id: 'edit', label: 'Edit' },
                { id: 'delete', label: 'Delete', danger: true },
            ], {
                ariaLabel: 'Comment actions',
                placement: 'bottom-end',
                onSelect({ id }) { showAction(id); },
            });
            for (const cancel of form.querySelectorAll('[data-comment-action-cancel]')) {
                cancel.addEventListener('click', () => showAction(null));
            }
            trigger.hidden = false;
        }
    } catch (error) {
        const status = section.querySelector('.collection-comment-status');
        status.textContent = 'Comment actions could not load. ' + error.message;
    }
}

void mountCollectionCommentMenus(document.querySelector('[data-collection-comments]'));

document.addEventListener('submit', async event => {
    const form = event.target.closest('[data-collection-comment-form]');
    const button = event.submitter;
    if (!form || !button) return;
    event.preventDefault();
    if (form.getAttribute('aria-busy') === 'true') return;

    const status = form.querySelector('.collection-comment-status');
    const body = new FormData(form, button);
    status.textContent = '';
    form.setAttribute('aria-busy', 'true');
    button.disabled = true;
    try {
        const response = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json' }, body });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'The comment could not be updated.');
        if (result.intent === 'report') {
            status.textContent = 'Comment reported.';
            button.hidden = true;
            return;
        }
        const target = new URL(result.location, location.origin);
        if (target.pathname === location.pathname && target.search === location.search) {
            location.hash = target.hash;
            location.reload();
        } else {
            location.assign(target);
        }
    } catch (error) {
        status.textContent = error.message;
    } finally {
        form.removeAttribute('aria-busy');
        button.disabled = false;
    }
});
