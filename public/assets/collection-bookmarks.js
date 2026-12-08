import { lockedFeatureUpgrade, upgradeModalOptions } from './locked-feature-upgrade.js?v=saved-cards';

async function request(params, values) {
    const url = '/?' + new URLSearchParams({ action: 'customer-collection-bookmarks', ...params });
    const headers = { Accept: 'application/json' };
    if (values) headers['X-CSRF-Token'] = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const response = await fetch(url, {
        headers, cache: 'no-store',
        ...(values ? { method: 'POST', body: new URLSearchParams(values) } : {}),
    });
    const data = await response.json().catch(() => null);
    if (!response.ok || !data) throw new Error(data?.error || 'Could not update collection bookmarks. Try again.');
    return data;
}

document.addEventListener('click', async event => {
    const button = event.target.closest('[data-collection-bookmark]');
    if (!button || button.getAttribute('aria-disabled') === 'true') return;
    const status = button.parentElement.querySelector('[data-collection-bookmark-status]');
    const intent = button.getAttribute('aria-pressed') === 'true' ? 'remove' : 'add';
    button.setAttribute('aria-disabled', 'true');
    status.textContent = '';
    try {
        const { bookmarked } = await request({}, { intent, token: button.dataset.collectionBookmark });
        button.setAttribute('aria-pressed', String(bookmarked));
        status.textContent = bookmarked ? 'Collection bookmarked.' : 'Bookmark removed.';
    } catch (error) {
        status.textContent = error.message;
    } finally {
        button.removeAttribute('aria-disabled');
    }
});

export function mountCollectionBookmarks(root, loader, showError) {
    const heading = root.querySelector('h2');
    const list = root.querySelector('[data-bookmark-list]');
    const status = root.querySelector('[data-bookmark-list-status]');
    const empty = root.querySelector('[data-bookmark-empty]');
    const more = root.querySelector('[data-bookmark-more]');
    const template = root.querySelector('[data-bookmark-template]');
    const upgrade = root.parentElement.querySelector('[data-collection-create-upgrade]');
    const number = new Intl.NumberFormat(document.documentElement.lang);
    let after = null;
    let loading = false;

    upgrade?.addEventListener('click', async () => {
        if (upgrade.hasAttribute('aria-busy')) return;
        upgrade.setAttribute('aria-busy', 'true');
        try {
            const [createModal, icons] = await Promise.all([loader.get('ui.action.modal'), loader.get('ui.icons')]);
            const modal = createModal({
                title: 'New collection', ...upgradeModalOptions(lockedFeatureUpgrade('collections'), icons),
                onClose() {
                    modal.destroy();
                    upgrade.focus();
                },
            });
            if (!modal.open()) {
                modal.destroy();
                throw new Error('The collection upgrade prompt could not open.');
            }
        } catch (error) {
            showError(error);
        } finally {
            upgrade.removeAttribute('aria-busy');
        }
    });
    if (upgrade) upgrade.disabled = false;

    function card(bookmark) {
        const item = template.content.firstElementChild.cloneNode(true);
        const title = bookmark.available ? bookmark.title : 'Unavailable collection';
        const link = item.querySelector('.customer-collection-card-link');
        const play = item.querySelector('[data-play-collection]');
        const remove = item.querySelector('[data-bookmark-remove]');
        remove.dataset.bookmarkRemove = bookmark.id;
        remove.setAttribute('aria-label', 'Remove bookmark: ' + title);
        remove.title = 'Remove bookmark';
        if (!bookmark.available) {
            item.classList.add('customer-collection-unavailable');
            item.querySelector('h3').textContent = title;
            item.querySelector('[data-bookmark-meta]').textContent = 'This collection is no longer available.';
            play.remove();
            return item;
        }
        link.href = bookmark.url;
        link.textContent = title;
        if (bookmark.cover_url) {
            const cover = item.querySelector('img');
            cover.src = bookmark.cover_url;
            cover.hidden = false;
        }
        item.querySelector('[data-bookmark-owner]').textContent = 'by ' + (bookmark.owner_name ?? 'a Quotes Library member');
        item.querySelector('[data-bookmark-count]').textContent = number.format(bookmark.count)
            + (bookmark.count === 1 ? ' saved quote' : ' saved quotes');
        if (bookmark.count > 0) {
            play.href = bookmark.url.replace(/\/$/, '') + '/play';
            play.setAttribute('aria-label', 'Play collection: ' + title);
            if (bookmark.start_track) play.dataset.collectionStartTrack = bookmark.start_track;
        } else play.remove();
        return item;
    }

    async function load() {
        if (loading) return;
        loading = true;
        more.setAttribute('aria-disabled', 'true');
        status.textContent = 'Loading bookmarked collections…';
        try {
            const { bookmarks, next } = await request(after ? { after } : {});
            const cards = bookmarks.map(card);
            list.append(...cards);
            after = next;
            empty.hidden = list.childElementCount > 0 || Boolean(after);
            status.textContent = '';
            if (document.activeElement === more) (cards[0]?.querySelector('a[href], button') ?? heading).focus();
            more.hidden = !after;
            more.textContent = 'Load more';
        } catch (error) {
            status.textContent = error.message;
            more.hidden = false;
            more.textContent = 'Retry';
        } finally {
            more.removeAttribute('aria-disabled');
            loading = false;
        }
    }

    list.addEventListener('click', async event => {
        const button = event.target.closest('[data-bookmark-remove]');
        if (!button || button.hasAttribute('aria-disabled')) return;
        const item = button.closest('li');
        button.setAttribute('aria-disabled', 'true');
        status.textContent = '';
        try {
            await request({}, { intent: 'remove', id: button.dataset.bookmarkRemove });
            const neighbor = item.nextElementSibling ?? item.previousElementSibling;
            if (item.contains(document.activeElement)) {
                (neighbor?.querySelector('[data-bookmark-remove]') ?? (more.hidden ? heading : more)).focus();
            }
            item.remove();
            empty.hidden = list.childElementCount > 0 || Boolean(after);
            status.textContent = 'Bookmark removed.';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            button.removeAttribute('aria-disabled');
        }
    });
    more.addEventListener('click', () => void load());
    void load();
}
