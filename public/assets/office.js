import { prepareHelpers } from './helpers-ui.js?v=0.21.349-navbar';
import { renderReport, loadBatchHistory, openReview, openManual } from './workflow.js?v=547';
import { startPublisherPreview } from './publisher-preview.js?v=557.2';
import { startCustomerKeys } from './customer-keys.js?v=535';
import { bindAuthModals, showAuthFeedback } from './auth-modals.js?v=password-reset-helper347';
import { mountLibraryNavbar } from './library-navbar.js?v=quote-picker';
import { mountDiscussionReports } from './reflection-reports.js?v=collection-comments';
import { mountNotificationTimeline } from './customer-area.js?v=5';
import { mountMyReflections } from './quote-engagement.js?v=0.21.349-navbar';
import { mountCustomerCollections } from './customer-collections.js?v=collection-editor-layout-helper347';
import { mountAdminEditors } from './admin-area.js?v=complimentary-targeting-helper347';

const find = selector => document.querySelector(selector);
let csrf = find('meta[name="csrf-token"]').content;
const header = find('#navbar');

window.addEventListener('pageshow', event => {
    if (event.persisted && find('.customer-notification-total, [data-customer-media], [data-customer-collection-bookmarks]')) location.reload();
});

async function request(action, { params = {}, body } = {}) {
    const url = new URL('/', location.origin);
    url.searchParams.set('action', action);
    for (const [key, value] of Object.entries(params)) {
        if (value != null && typeof value !== 'object') url.searchParams.set(key, value);
    }
    const response = await fetch(url, body ? {
        method: 'POST', headers: { 'X-CSRF-Token': csrf }, body,
    } : {});
    const data = await response.json();
    if (!response.ok) throw new Error(data.error || action + ' returned HTTP ' + response.status + '.');
    return data;
}

let officeError = find('#office-error');
let navbarInstance;
function showError(error) {
    officeError.textContent = error.message;
    if (error.message) console.error('Quotes workspace:', error);
}

async function start() {
    const access = document.body.dataset.access;
    const { accountName, accountEmail, accountAvatarVersion, accountPlan, accountMediaQuotaBytes } = document.body.dataset;
    const profile = access === 'guest' ? null : {
        name: accountName, email: accountEmail, dashboard: '/dashboard/', avatarVersion: accountAvatarVersion, plan: accountPlan,
        googleConnection: document.body.dataset.accountGoogleConnection,
        memberProfilePath: document.body.dataset.accountMemberProfilePath,
        canUpgrade: document.body.dataset.accountCanUpgrade === '1',
        canManageSubscription: document.body.dataset.accountCanManageSubscription === '1',
        mediaQuotaBytes: accountMediaQuotaBytes === undefined ? null : Number(accountMediaQuotaBytes),
    };
    const uiLoader = await prepareHelpers('ui.navbar');
    navbarInstance?.destroy();
    let openAuth;
    navbarInstance = await mountLibraryNavbar(header, {
        home: '/', authors: '/library/authors', section: 'dashboard', account: profile ? 'signed-in' : 'guest', profile,
        ...JSON.parse(header.dataset.customerNav ?? '{}'),
        ...JSON.parse(header.dataset.adminNav ?? '{}'),
    }, (...args) => openAuth?.(...args), message => showError({ message }), {
        uiLoader, onLogout: () => location.assign('/'),
    });
    if (access === 'guest') {
        openAuth = bindAuthModals({
            async onSignedIn(page, token) {
                const workspace = page.querySelector('.workspace');
                const footer = page.querySelector('.site-footer .footer-links');
                if (!workspace || !footer || !page.body.dataset.access || page.body.dataset.access === 'guest') {
                    throw new Error('The signed-in workspace is incomplete.');
                }
                csrf = token;
                find('meta[name="csrf-token"]').content = csrf;
                Object.assign(document.body.dataset, page.body.dataset);
                Object.assign(header.dataset, page.querySelector('#navbar').dataset);
                find('.workspace').replaceWith(workspace);
                find('.site-footer .footer-links').replaceWith(footer);
                officeError = find('#office-error');
                await start();
            },
            reportError: (message, retry) => showAuthFeedback(officeError, message, retry),
        });
        return;
    }
    if (access === 'restricted') return;
    if (access === 'administrator') {
        if (header.dataset.adminNav) {
            await mountAdminEditors(find('.workspace'), uiLoader, message => showError({ message }));
        }
        return;
    }

    if (access === 'customer') {
        const reflections = find('[data-my-reflections]');
        if (reflections) mountMyReflections(reflections.closest('.customer-content'));
        const collections = find('[data-customer-collections]');
        const bookmarks = find('[data-customer-collection-bookmarks]');
        if (bookmarks) {
            const { mountCollectionBookmarks } = await import('./collection-bookmarks.js?v=1');
            mountCollectionBookmarks(bookmarks, uiLoader, showError);
        }
        if (collections && !find('[data-collection-create-upgrade]')) await mountCustomerCollections(collections, uiLoader, showError);
        const savedCards = find('[data-saved-quote-cards]');
        if (savedCards) {
            const { mountSavedQuoteCards } = await import('./saved-quote-cards.js?v=mov-upload');
            mountSavedQuoteCards(savedCards, uiLoader);
        }
        const personalQuotes = find('[data-personal-quotes]');
        if (personalQuotes) {
            const [{ mountPersonalQuotes }, createModal, createDropdown, { createIcon }] = await Promise.all([
                import('./personal-quotes.js?v=personal-quotes-layout'), uiLoader.get('ui.action.modal'),
                uiLoader.get('ui.dropdown'), uiLoader.get('ui.icons'),
            ]);
            mountPersonalQuotes(personalQuotes, { createModal, createDropdown, createIcon, async openEditor(trigger, personalQuoteId) {
                const { openQuoteImageEditor } = await import('./quote-image-editor.js?v=mov-upload');
                await openQuoteImageEditor(trigger, { personalQuoteId });
            } });
        }
        const notifications = find('[data-notification-timeline]');
        if (notifications) await mountNotificationTimeline(notifications, uiLoader);
        const mediaStorage = find('[data-customer-media]');
        if (mediaStorage) {
            const buyStorage = mediaStorage.querySelector('[data-media-buy-storage]');
            if (buyStorage) {
                const { mountStorageCheckout } = await import('./sandbox-storage.js?v=4');
                mountStorageCheckout(buyStorage, { csrf, uiLoader });
            }
            const { mountMediaStorage } = await import('./customer-media-storage.js?v=card-media');
            await mountMediaStorage(mediaStorage, { request, uiLoader });
        }
        if (find('#key-create')) await startCustomerKeys({ request, uiLoader, showError });
        return;
    }
    if (access === 'publisher') {
        await startPublisherPreview({ request, uiLoader, showError });
        return;
    }
    for (const panel of document.querySelectorAll('[data-reflection-reports], [data-collection-comment-reports]')) {
        void mountDiscussionReports(panel, { request, uiLoader }).catch(showError);
    }

    const [createTabs, createGrid, createUploader, createDrawer, createToast] = await Promise.all(
        ['ui.tabs', 'ui.grid', 'ui.file.uploader', 'ui.drawer', 'ui.toast'].map(name => uiLoader.get(name))
    );
    const toaster = createToast({ position: 'top-right' });
    const queuePanel = find('#queue-panel').content.firstElementChild.cloneNode(true);
    const importPanel = find('#import-panel').content.firstElementChild.cloneNode(true);
    createTabs(find('#workspace-tabs'), {
        variant: 'attached', activeId: 'queue',
        tabs: [
            { id: 'queue', label: 'Review queue', content: queuePanel },
            { id: 'import', label: 'Catalog import', content: importPanel },
        ],
    });

    let generation = 0;
    async function refresh(query) {
        const requested = ++generation;
        try {
            const result = await request('queue', { params: query });
            if (requested === generation) {
                queuePanel.hidden = false;
                grid.update(result.rows, { totalRows: result.total });
                showError({ message: '' });
            }
        } catch (error) {
            if (requested === generation) {
                queuePanel.hidden = true;
                showError(error);
            }
        }
    }

    let optionsPromise;
    const context = {
        request, createTabs, createDrawer, toaster,
        rightsAuthority: document.body.dataset.rightsAuthority === 'yes',
        publishingOptions: () => optionsPromise ??= request('publishing-options').catch(error => {
            optionsPromise = undefined;
            throw error;
        }),
        refreshQueue: () => refresh(grid.getQuery()),
        refreshBatches: () => loadBatchHistory(importPanel, context).catch(error => toaster.error(error.message)),
    };
    const grid = createGrid(queuePanel, [], {
        mode: 'remote', enableSearch: true, enableSort: true, enablePagination: true,
        page: 1, pageSize: 20, totalRows: 0,
        columns: [
            { key: 'candidate_id', label: 'Candidate ID', width: '132px', sortable: true },
            { key: 'exact_text', label: 'Quote', sortable: true },
            { key: 'author', label: 'Author', sortable: true },
            { key: 'categories', label: 'Category' },
            { key: 'source_status', label: 'Source status', sortable: true },
            { key: 'open', label: 'Review', width: '94px', sortable: false, renderCell({ row }) {
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = 'Open';
                button.addEventListener('click', () => openReview(row.id, context).catch(error => toaster.error(error.message)));
                return button;
            } },
        ],
        onQueryChange: refresh,
    });
    const newCandidate = find('#new-candidate');
    newCandidate.addEventListener('click', () => {
        try {
            openManual(context);
        } catch (error) {
            showError(error);
        }
    });
    newCandidate.disabled = false;
    const personalReview = find('[data-personal-quote-review]');
    if (personalReview) {
        const { mountPersonalQuoteReview } = await import('./personal-quote-review.js?v=1');
        mountPersonalQuoteReview(personalReview, request, context.refreshQueue);
    }

    createUploader(importPanel.querySelector('#catalog-uploader'), {
        accept: '.md', multiple: false, maxFiles: 1, useChunkUpload: false,
        ariaLabel: 'Annual candidate catalog', dropzoneAriaLabel: 'Browse or drop a Markdown catalog',
        async onUpload(item) {
            const reportHost = importPanel.querySelector('#import-report');
            reportHost.replaceChildren();
            const body = new FormData();
            body.set('catalog', item.file);
            try {
                renderReport(importPanel, await request('import-preview', { body }), context);
            } catch (error) {
                reportHost.textContent = error.message;
                throw error;
            }
        },
    });
    await Promise.all([context.refreshQueue(), context.refreshBatches()]);
}

start().catch(showError);
