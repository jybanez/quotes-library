import { savedQuoteCards } from './saved-quote-cards-api.js?v=file-share-menu';

const destinations = {
    facebook: { label: 'Facebook', href: 'https://www.facebook.com/' },
    x: { label: 'X', href: 'https://x.com/compose/post' },
    instagram: { label: 'Instagram', href: 'https://www.instagram.com/' },
    tiktok: { label: 'TikTok', href: 'https://www.tiktok.com/tiktokstudio/upload' },
    email: { label: 'Email', href: 'mailto:?subject=Quote%20Card' },
};

function confirmReplace(createModal, returnTo) {
    return new Promise(resolve => {
        let confirmed = false;
        const modal = createModal({
            title: 'Discard unsaved changes?', content: 'Save the current design if you want to keep your changes.',
            size: 'sm', workspaceBridge: false,
            actions: [
                { id: 'cancel', label: 'Cancel', autoFocus: true },
                { id: 'discard', label: 'Discard', variant: 'danger', onClick: () => { confirmed = true; } },
            ],
            onClose() { modal.destroy(); returnTo?.focus(); resolve(confirmed); },
        });
        if (!modal.open()) { modal.destroy(); resolve(false); }
    });
}

function openDesignPicker(createModal, returnTo) {
    return new Promise(resolve => {
        const content = document.createElement('div');
        content.className = 'quote-card-open-list';
        const list = document.createElement('div');
        list.className = 'quote-card-open-designs';
        const status = document.createElement('p');
        status.setAttribute('role', 'status');
        const more = document.createElement('button');
        more.type = 'button';
        more.className = 'ui-button';
        more.hidden = true;
        content.append(list, status, more);
        const controller = new AbortController();
        let after;
        let busy = false;
        let selected;
        const modal = createModal({
            title: 'Open design', content, size: 'sm', workspaceBridge: false,
            actions: [{ id: 'cancel', label: 'Cancel' }],
            onClose() {
                controller.abort();
                modal.destroy();
                returnTo?.focus();
                resolve(selected);
            },
        });
        async function load() {
            if (busy) return;
            busy = true;
            more.disabled = true;
            status.textContent = 'Loading designs…';
            try {
                const { cards, next } = await savedQuoteCards.list(after, controller.signal);
                if (controller.signal.aborted) return;
                for (const card of cards) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'ui-button';
                    const type = { image: 'Image', video: 'Video', print: 'Print' }[card.cardType ?? 'image'];
                    button.textContent = card.name + ' · ' + type;
                    button.addEventListener('click', async () => {
                        if (busy) return;
                        busy = true;
                        status.textContent = 'Opening design…';
                        try {
                            selected = await savedQuoteCards.get(card.id, controller.signal);
                            if (!controller.signal.aborted) await modal.close();
                        } catch (error) {
                            if (!controller.signal.aborted) status.textContent = error.message;
                        } finally {
                            busy = false;
                        }
                    });
                    list.append(button);
                }
                after = next;
                more.textContent = 'Load more';
                more.hidden = !next;
                status.textContent = list.childElementCount ? '' : 'No saved Quote Cards yet.';
            } catch (error) {
                if (controller.signal.aborted) return;
                status.textContent = error.message;
                more.textContent = 'Retry';
                more.hidden = false;
            } finally {
                busy = false;
                more.disabled = false;
            }
        }
        more.addEventListener('click', load);
        if (modal.open()) void load();
        else { modal.destroy(); resolve(undefined); }
    });
}

function openShareDialog(createModal, returnTo, destination, editor) {
    const content = document.createElement('div');
    content.className = 'quote-card-share-details';
    const instructions = document.createElement('p');
    const format = editor.format();
    instructions.textContent = destination.label === 'Email'
        ? 'Download the ' + format + ' and attach it to your email.'
        : 'Download the ' + format + ', then upload it when creating your post.';
    const link = document.createElement('a');
    link.href = destination.href;
    link.className = 'ui-button';
    link.textContent = destination.label === 'Email' ? 'Open email draft' : 'Open ' + destination.label;
    if (destination.label !== 'Email') {
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
    }
    const status = document.createElement('p');
    status.setAttribute('role', 'status');
    content.append(instructions, link, status);
    const modal = createModal({
        title: 'Share to ' + destination.label, content, size: 'sm', workspaceBridge: false,
        actions: [
            { id: 'close', label: 'Close' },
            { id: 'download', label: 'Download ' + format, variant: 'primary',
                async onClick() {
                    status.textContent = '';
                    if (!await editor.download({ preview: false, returnTo })) {
                        status.textContent = 'The card could not be downloaded. Check its settings and media in the editor.';
                    }
                    return false;
                } },
        ],
        onClose() { modal.destroy(); returnTo?.focus(); },
    });
    if (!modal.open()) modal.destroy();
}

export function mountQuoteCardMenu(host, createNavbar, createModal, editor, replace) {
    const file = [
        { id: 'new', label: 'New' }, { id: 'open', label: 'Open' },
        { id: 'save', label: 'Save' }, { id: 'save-as', label: 'Save As' },
        { id: 'download', label: 'Download As' },
    ];
    const share = Object.entries(destinations).map(([id, { label }]) => ({ id, label }));
    share.push({ id: 'device', label: 'Share via device' }, { id: 'copy', label: 'Copy PNG' });
    return createNavbar(host, {}, {
        className: 'quote-card-menubar', ariaLabel: 'Quote Card menu', brandText: '',
        mobileCollapse: false, mobileLayout: 'stack',
        items: [
            { id: 'file', label: 'File', menuItems: file, className: 'ui-button-borderless' },
            { id: 'share', label: 'Share', menuItems: share, className: 'ui-button-borderless' },
        ],
        async onItemMenuSelect(parent, item) {
            const returnTo = Array.from(host.querySelectorAll('.ui-navbar-item')).find(button => button.textContent.trim() === parent.label);
            if (editor.busy()) return;
            if (parent.id === 'share') {
                if (item.id === 'device') await editor.share(returnTo);
                else if (item.id === 'copy') await editor.copy();
                else openShareDialog(createModal, returnTo, destinations[item.id], editor);
                return;
            }
            if (item.id === 'save' || item.id === 'save-as') {
                await editor.saveDesign({ asNew: item.id === 'save-as', returnTo });
            } else if (item.id === 'download') {
                await editor.download({ returnTo });
            } else {
                const card = item.id === 'open' ? await openDesignPicker(createModal, returnTo) : undefined;
                if (item.id === 'open' && !card) return;
                if (!editor.hasChanges() || await confirmReplace(createModal, returnTo)) replace(card);
            }
        },
    });
}
