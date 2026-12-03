import { el } from './office-form.js';

function downloadUrl(action, fields) {
    return '/?' + new URLSearchParams({ action, ...fields });
}

function token() {
    return crypto.randomUUID().replaceAll('-', '');
}

function confirmAction(createModal, { title, description, label, run, onClose }) {
    const content = el('div');
    const error = el('p', null, 'form-error');
    error.setAttribute('role', 'alert');
    content.append(el('p', description), error);
    const modal = createModal({
        title, content, autoBusy: true,
        actions: [
            { id: 'cancel', label: 'Cancel', variant: 'ghost' },
            { id: 'confirm', label, variant: 'primary', async onClick() {
                error.textContent = '';
                try {
                    await run();
                    return true;
                } catch (failure) {
                    error.textContent = failure.message;
                    return false;
                }
            } },
        ],
        onClose() { modal.destroy(); onClose(); },
    });
    modal.open();
}

function renderReleases(host, releases) {
    if (!releases.length) {
        host.replaceChildren(el('p', 'No releases for this scope.'));
        return;
    }
    const table = el('table');
    const head = table.createTHead().insertRow();
    for (const heading of ['Version', 'Quotes', 'Revocation sequence', 'Files']) head.append(el('th', heading));
    const body = table.createTBody();
    for (const release of releases) {
        const row = body.insertRow();
        row.insertCell().textContent = release.catalog_version;
        row.insertCell().textContent = release.quote_count;
        row.insertCell().textContent = release.revocation_sequence;
        const files = row.insertCell();
        for (const part of ['pack', 'manifest']) {
            const link = el('a', part === 'pack' ? 'Pack' : 'Manifest');
            link.href = downloadUrl('catalog-artifact', { release_id: release.release_id, part });
            if (files.childNodes.length) files.append(' · ');
            files.append(link);
        }
    }
    host.replaceChildren(table);
}

export function startCatalogOperations({ request, createModal, onRevocation }) {
    const create = document.querySelector('#create-release');
    const form = document.querySelector('#revocation-form');
    const record = form.querySelector('button');
    const feedback = document.querySelector('#catalog-feedback');
    const feed = document.querySelector('#download-feed');
    const scopeLabel = document.querySelector('#catalog-scope');
    const list = document.querySelector('#release-list');
    const audit = document.querySelector('#catalog-audit');
    let active;
    let generation = 0;
    let modalOpen = false;

    async function refresh(scope) {
        active = scope;
        const current = ++generation;
        create.disabled = true;
        record.disabled = true;
        feed.hidden = true;
        scopeLabel.textContent = [scope.country, scope.language, scope.useLabel].join(' · ');
        try {
            const result = await request('catalog-list', { params: scope });
            if (current !== generation) return;
            scopeLabel.textContent += ' · ' + (result.environment === 'sandbox' ? 'Sandbox' : 'Production');
            active = { ...scope, environment: result.environment };
            renderReleases(list, result.releases);
            audit.replaceChildren();
            for (const event of result.events) {
                const detail = el('details');
                detail.append(el('summary', '#' + event.sequence + ' · ' + event.event_type + ' · Quote #' + event.quote_id),
                    el('p', event.actor + ' · ' + event.effective_at + ' UTC'),
                    el('p', 'Reason: ' + event.reason), el('p', 'Notice: ' + event.notice));
                const item = el('li');
                item.append(detail);
                audit.append(item);
            }
            feed.href = downloadUrl('catalog-feed', { country: scope.country, language: scope.language, use: scope.use, since: 0 });
            feed.hidden = false;
            create.disabled = false;
            record.disabled = false;
        } catch (failure) {
            if (current === generation) {
                list.replaceChildren();
                audit.replaceChildren();
                feedback.textContent = failure.message;
            }
        }
    }

    function confirm(config) {
        if (modalOpen) return;
        modalOpen = true;
        try {
            confirmAction(createModal, { ...config, onClose() { modalOpen = false; } });
        } catch (failure) {
            modalOpen = false;
            feedback.textContent = failure.message;
            console.error('Quotes catalog modal:', failure);
        }
    }

    create.addEventListener('click', () => {
        const scope = active;
        const body = new FormData();
        for (const name of ['country', 'language', 'use']) body.set(name, scope[name]);
        body.set('request_id', token());
        confirm({
            title: 'Create signed release',
            description: 'Recheck and snapshot eligible quotes for ' + [scope.country, scope.language, scope.useLabel].join(' · ') + '.',
            label: 'Confirm release',
            async run() {
                const result = await request('catalog-create', { body });
                feedback.textContent = 'Catalog version ' + result.catalog_version + ' is available.';
                if (active === scope) await refresh(scope);
            },
        });
    });

    form.addEventListener('submit', event => {
        event.preventDefault();
        const scope = active;
        const body = new FormData(form);
        for (const name of ['country', 'language', 'use']) body.set(name, scope[name]);
        body.set('request_id', token());
        confirm({
            title: 'Record catalog event',
            description: 'Append a ' + body.get('event_type') + ' event for quote #' + body.get('quote_id')
                + ' in ' + [scope.country, scope.language, scope.useLabel].join(' · ') + '.',
            label: 'Confirm catalog event',
            async run() {
                const result = await request('catalog-revoke', { body });
                feedback.textContent = 'Catalog event #' + result.sequence + ' recorded.';
                form.reset();
                if (active === scope) await refresh(scope);
                await onRevocation();
            },
        });
    });

    return refresh;
}
