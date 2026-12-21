export function mountPersonalQuoteReview(root, request, refreshCandidates) {
    const status = root.querySelector('[data-review-status]');
    const list = root.querySelector('[data-review-list]');
    const fields = root.querySelector('[data-review-fields]');
    const refresh = root.querySelector('[data-review-refresh]');
    const more = root.querySelector('[data-review-more]');
    let cursor = null;
    let loading = false;

    function render(item) {
        const article = document.createElement('article');
        article.className = 'customer-card';
        const quote = document.createElement('blockquote');
        quote.textContent = item.quote_text;
        quote.dir = 'auto';
        const credit = document.createElement('p');
        credit.textContent = item.attribution || 'No attribution submitted';
        const form = document.createElement('form');
        form.className = 'office-form';
        form.append(fields.content.cloneNode(true));
        const actions = document.createElement('div');
        actions.className = 'saved-card-actions';
        for (const [value, text] of [['accept', 'Create editorial candidate'], ['decline', 'Decline submission']]) {
            const button = document.createElement('button');
            button.type = 'submit';
            button.className = value === 'accept' ? 'ui-button ui-button-primary' : 'ui-button';
            button.value = value;
            button.textContent = text;
            actions.append(button);
        }
        form.append(actions);
        article.append(quote, credit, form);
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (form.inert) return;
            const decision = event.submitter?.value ?? 'accept';
            if (decision === 'accept' && !form.elements.category.value) {
                status.textContent = 'Choose a category before creating a candidate.';
                form.elements.category.focus();
                return;
            }
            const body = new FormData(form);
            body.set('decision', decision);
            body.set('id', item.id);
            form.inert = true;
            status.textContent = '';
            try {
                const { candidateId } = await request('personal-quote-review', { body });
                article.remove();
                status.textContent = candidateId
                    ? 'Editorial candidate #' + candidateId + ' created. It still requires the standard review and publication steps.'
                    : 'Submission declined.';
                refresh.focus({ preventScroll: true });
                if (candidateId) await refreshCandidates();
            } catch (error) {
                status.textContent = error.message;
            } finally {
                form.inert = false;
            }
        });
        return article;
    }

    async function load(reset) {
        if (loading) return;
        loading = true;
        refresh.disabled = more.disabled = true;
        status.textContent = 'Loading submissions…';
        try {
            const { submissions, next } = await request('personal-quote-review', { params: { after: reset ? null : cursor } });
            if (reset) list.replaceChildren();
            list.append(...submissions.map(render));
            cursor = next;
            more.hidden = !next;
            status.textContent = list.childElementCount ? '' : 'No pending personal quote submissions.';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            loading = false;
            refresh.disabled = more.disabled = false;
        }
    }
    refresh.addEventListener('click', () => { void load(true); });
    more.addEventListener('click', () => { void load(false); });
    void load(true);
}
