import { prepareHelpers } from './helpers-ui.js?v=0.21.344-navbar';

const library = document.querySelector('[data-feature-library]');

function renderFeatureIcons(root, createIcon) {
    for (const action of root.querySelectorAll('[data-feature-icon]')) {
        action.append(createIcon(action.dataset.featureIcon, { size: 18, decorative: true }));
    }
}

function bindFeatureDeletion(createModal) {
    let confirmation;
    library.addEventListener('click', event => {
        const button = event.target.closest('[data-delete-feature]');
        if (!button || confirmation) return;
        const type = button.dataset.deleteFeature;
        const itemName = type === 'reference' ? 'feature reference' : 'category';
        const deleteUrl = new URL(library.dataset.libraryUrl, location.origin);
        deleteUrl.searchParams.set('delete-' + type, button.dataset.itemKey);

        const name = document.createElement('p');
        name.textContent = 'Permanently delete “' + button.dataset.itemLabel + '”?';
        const error = document.createElement('p');
        error.className = 'form-error';
        error.setAttribute('role', 'alert');
        const content = document.createElement('div');
        content.append(name, error);
        confirmation = createModal({
            title: 'Delete ' + itemName, content, workspaceBridge: false, autoBusy: true,
            actions: [
                { id: 'cancel', label: 'Cancel', autoFocus: true },
                { id: 'delete', label: 'Delete permanently', variant: 'danger', async onClick() {
                    error.textContent = '';
                    try {
                        const response = await fetch(deleteUrl, {
                            method: 'POST', headers: { Accept: 'application/json' },
                            body: new URLSearchParams({
                                csrf: document.querySelector('meta[name="csrf-token"]').content,
                                version: button.dataset.itemVersion,
                            }),
                        });
                        if (response.redirected) throw new Error('The session changed. Sign in and reload the library.');
                        const result = await response.json().catch(() => null);
                        if (!response.ok || !result?.ok) throw new Error(result?.error || 'Could not delete the ' + itemName + '.');
                        location.assign(result.location);
                        return true;
                    } catch (failure) {
                        error.textContent = failure.message || 'Could not delete the ' + itemName + '.';
                        return false;
                    }
                } },
            ],
            onClose() {
                confirmation.destroy();
                confirmation = null;
                button.focus({ preventScroll: true });
            },
        });
        if (confirmation.open() === false) {
            confirmation.destroy();
            confirmation = null;
            const feedback = button.closest('[data-feature-pane]').querySelector('[data-feature-feedback]');
            feedback.hidden = false;
            feedback.classList.add('form-error');
            feedback.textContent = 'The deletion confirmation could not open.';
        }
    });
}

async function mountFeatureLibrary() {
    const [splitterLoader, reorderLoader] = await Promise.all([
        prepareHelpers('ui.splitter'), prepareHelpers('ui.reorder.groups'),
    ]);
    const [createSplitter, createReorderGroups, { createIcon }, createModal] = await Promise.all([
        splitterLoader.get('ui.splitter'), reorderLoader.get('ui.reorder.groups'),
        splitterLoader.get('ui.icons'), splitterLoader.get('ui.action.modal'),
    ]);
    const panes = [...library.querySelectorAll('[data-feature-pane]')];
    const narrow = matchMedia('(max-width: 640px)');
    const layoutOptions = () => ({
        orientation: narrow.matches ? 'vertical' : 'horizontal',
        initialRatio: narrow.matches ? .38 : .4,
    });
    const splitter = createSplitter(library.querySelector('[data-feature-splitter]'), {
        paneA: panes[0], paneB: panes[1], chrome: false, panePadding: 0,
        minRatio: .28, maxRatio: .68, ...layoutOptions(),
    });
    narrow.addEventListener('change', () => splitter.update(layoutOptions()));

    const currentUrl = new URL(location.href);
    if (library.dataset.category && !currentUrl.searchParams.has('category')) {
        currentUrl.searchParams.set('category', library.dataset.category);
        history.replaceState(null, '', currentUrl);
    }

    let pendingReferenceOrder;
    function mountList(pane, category, libraryUrl) {
        const scope = pane.dataset.featurePane;
        const host = pane.querySelector('[data-feature-reorder]');
        const feedback = pane.querySelector('[data-feature-feedback]');
        const scroll = pane.querySelector('.feature-list-scroll');
        const scrollKey = 'quotes-feature-scroll:' + scope + (scope === 'references' ? ':' + category : '');
        const versions = new Map();
        const items = JSON.parse(host.dataset.items);
        const templates = new Map([...pane.querySelectorAll('[data-feature-row]')].map(node => [node.dataset.featureRow, node]));
        for (const { id, version } of items) versions.set(id, version);
        renderFeatureIcons(pane, createIcon);
        for (const template of templates.values()) renderFeatureIcons(template.content, createIcon);

        const list = createReorderGroups(host, [{ id: scope, label: pane.querySelector('h2').textContent, items }], {
            renderGroupHeader() {},
            emptyText: scope === 'categories' ? 'No active categories.' : 'No active feature references.',
            renderItem(target, item) { target.append(templates.get(item.id).content.cloneNode(true)); },
            onReorder(change) {
                const save = saveOrder(change);
                if (scope !== 'references') return save;
                pendingReferenceOrder = save;
                return save.finally(() => { pendingReferenceOrder = undefined; });
            },
        });
        async function saveOrder({ itemId, orderedIdsByGroup, previousGroups }) {
            const savedScroll = scroll.scrollTop;
            feedback.hidden = false;
            feedback.classList.remove('form-error');
            feedback.textContent = 'Saving order…';
            list.setInteractionLocked(true);
            let restored = false;
            try {
                const url = new URL(libraryUrl, location.origin);
                url.searchParams.set('reorder', scope);
                const ordered = orderedIdsByGroup[scope];
                const response = await fetch(url, {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    body: new URLSearchParams({
                        csrf: document.querySelector('meta[name="csrf-token"]').content,
                        items: JSON.stringify(ordered.map(key => ({ key, version: versions.get(key) }))),
                    }),
                });
                if (response.redirected) throw new Error('The session changed. Sign in and reload the library.');
                const result = await response.json().catch(() => null);
                if (!response.ok || !result?.ok) throw new Error(result?.error || 'Could not save the order.');
                for (const key of ordered) versions.set(key, versions.get(key) + 1);
                feedback.textContent = 'Order saved.';
            } catch (error) {
                list.update(previousGroups);
                restored = true;
                feedback.classList.add('form-error');
                feedback.textContent = error.message || 'Could not save the order.';
            } finally {
                list.setInteractionLocked(false);
                if (restored) host.querySelector('[data-item-id="' + CSS.escape(itemId) + '"] .ui-reorder-handle')?.focus({ preventScroll: true });
                scroll.scrollTop = savedScroll;
            }
        }
        return {
            scroll,
            restoreScroll() {
                try { scroll.scrollTop = Number(sessionStorage.getItem(scrollKey)) || 0; } catch {}
            },
            saveScroll() {
                try { sessionStorage.setItem(scrollKey, String(scroll.scrollTop)); } catch {}
            },
            destroy() { list.destroy(); },
        };
    }

    const [categories, references] = panes;
    const categoryList = mountList(categories, library.dataset.category, library.dataset.libraryUrl);
    let referenceList = mountList(references, library.dataset.category, library.dataset.libraryUrl);
    categoryList.restoreScroll();
    referenceList.restoreScroll();
    bindFeatureDeletion(createModal);

    const failure = library.querySelector('[data-feature-navigation-error]');
    const retry = failure.querySelector('button');
    let request;
    let retrySelection;

    function updateCategoryLinks(category) {
        const roots = [categories, ...Array.from(categories.querySelectorAll('[data-feature-row]'), row => row.content)];
        for (const root of roots) {
            for (const link of root.querySelectorAll('.feature-category-label')) {
                if (new URL(link.getAttribute('href'), location.origin).searchParams.get('category') === category) {
                    link.setAttribute('aria-current', 'true');
                } else {
                    link.removeAttribute('aria-current');
                }
            }
            for (const link of root.querySelectorAll('a[data-admin-open]')) {
                const url = new URL(link.getAttribute('href'), location.origin);
                url.searchParams.set('category', category);
                link.href = url.pathname + url.search;
            }
        }
    }

    async function selectCategory(url, fromHistory = false) {
        request?.abort();
        const controller = new AbortController();
        request = controller;
        if (document.activeElement === retry) {
            categories.querySelector('[aria-current="true"]')?.focus({ preventScroll: true });
        }
        failure.hidden = true;
        const category = url.searchParams.get('category') ?? '';
        try {
            if (category === library.dataset.category) {
                if (!fromHistory && url.href !== location.href) history.pushState(null, '', url);
                return;
            }
            references.setAttribute('aria-busy', 'true');
            references.inert = true;
            await pendingReferenceOrder;
            if (controller.signal.aborted) return;
            const endpoint = new URL(url.pathname, url.origin);
            endpoint.searchParams.set('section', 'admin-feature-library');
            if (category) endpoint.searchParams.set('category', category);
            const response = await fetch(endpoint, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });
            if (response.redirected) throw new Error('Sign in again to continue.');
            const result = await response.json().catch(() => null);
            if (controller.signal.aborted) return;
            if (!response.ok) throw new Error(result?.error || 'HTTP ' + response.status);
            if (typeof result?.category !== 'string' || (category && result.category !== category)
                || typeof result.url !== 'string' || typeof result.references !== 'string') {
                throw new Error('The response did not contain the selected category.');
            }
            const template = document.createElement('template');
            template.innerHTML = result.references;
            const nextPane = template.content.querySelector('[data-feature-pane="references"]');
            if (!nextPane) throw new Error('The response did not contain feature references.');
            const nextList = mountList(nextPane, result.category, result.url);
            if (!fromHistory) history.pushState(null, '', url);
            referenceList.saveScroll();
            referenceList.destroy();
            nextPane.querySelector('header').after(failure);
            references.replaceChildren(...nextPane.childNodes);
            referenceList = nextList;
            referenceList.restoreScroll();
            library.dataset.category = result.category;
            library.dataset.libraryUrl = result.url;
            updateCategoryLinks(result.category);
        } catch (error) {
            if (controller.signal.aborted) return;
            retrySelection = () => selectCategory(url, fromHistory);
            failure.hidden = false;
            failure.querySelector('[role="alert"]').textContent = 'Could not switch category. ' + error.message;
        } finally {
            if (request === controller) {
                request = undefined;
                references.inert = false;
                references.removeAttribute('aria-busy');
            }
        }
    }

    categories.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('a.feature-category-label');
        if (!link || link.target || link.origin !== location.origin) return;
        event.preventDefault();
        void selectCategory(new URL(link.href));
    });
    retry.addEventListener('click', () => void retrySelection?.());
    window.addEventListener('popstate', () => void selectCategory(new URL(location.href), true));
    window.addEventListener('pagehide', () => {
        request?.abort();
        categoryList.saveScroll();
        referenceList.saveScroll();
    });
}

mountFeatureLibrary().catch(error => {
    const status = library.querySelector('[data-feature-init-error]');
    status.hidden = false;
    status.textContent = 'Feature Library could not load. ' + error.message;
});
