import { openQuoteImageEditor } from './quote-image-editor.js?v=personal-authors';
import { downloadQuoteCard, drawQuoteCard, quoteCardFonts, quoteCardPng } from './quote-card-render.js?v=card-types';
import { cardNameLimit, missingAssetsText, renderFontKey, resolveCardImages, savedQuoteCards } from './saved-quote-cards-api.js?v=personal-quotes';
import { cardNameDialog, deleteCardDialog } from './saved-quote-card-dialogs.js?v=1-helper347';

function element(tag, text = '', className = '') {
    const node = document.createElement(tag);
    node.className = className;
    node.textContent = text;
    return node;
}

async function renderSavedCard(card) {
    const quote = card.quoteId === null ? await savedQuoteCards.cardQuote(card.id) : await savedQuoteCards.quote(card.quoteId);
    const { design, unavailableAssets = [] } = card;
    const { background, icon, missing } = await resolveCardImages(quote, design, unavailableAssets);
    for (const field of unavailableAssets) missing.add(field);
    const fonts = quoteCardFonts(quote.fonts);
    try {
        const styles = await fonts.textStyles(renderFontKey(fonts, design, 'quoteFont', missing),
            renderFontKey(fonts, design, 'attributionFont', missing));
        const canvas = document.createElement('canvas');
        drawQuoteCard(canvas, quote, design, background, icon, styles);
        return { canvas, missing };
    } finally {
        fonts.destroy();
    }
}

export function mountSavedQuoteCards(root, loader) {
    const list = root.querySelector('[data-saved-card-list]');
    const empty = root.querySelector('[data-saved-card-empty]');
    const message = root.querySelector('[data-quote-image-status]');
    const more = root.querySelector('[data-saved-card-more]');
    let after = null;
    let thumbnailQueue = Promise.resolve();
    const thumbnails = new WeakMap();
    const date = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' });
    const observer = new IntersectionObserver(entries => {
        for (const entry of entries) {
            if (!entry.isIntersecting) continue;
            observer.unobserve(entry.target);
            thumbnails.get(entry.target)?.();
        }
    });

    function row(initial) {
        let card = initial;
        let busy = false;
        let revision = 0;
        const article = element('article', '', 'customer-card saved-quote-card');
        const preview = element('div', '', 'saved-card-preview');
        const thumb = document.createElement('canvas');
        thumb.hidden = true;
        thumb.setAttribute('aria-hidden', 'true');
        const previewStatus = element('p', 'Loading preview…', 'saved-card-preview-status');
        previewStatus.setAttribute('role', 'status');
        const retry = element('button', 'Retry preview', 'ui-button');
        retry.type = 'button';
        retry.hidden = true;
        retry.addEventListener('click', () => {
            if (retry.getAttribute('aria-disabled') === 'true') return;
            if (message.textContent === previewStatus.textContent) message.textContent = '';
            queuePreview();
        });
        preview.append(thumb, previewStatus, retry);
        const heading = element('h2', card.name);
        const edited = element('p', '', 'saved-card-date');
        const time = element('time');
        edited.append('Last edited ', time);
        const warning = element('p', '', 'saved-card-warning');
        warning.setAttribute('role', 'status');
        const actions = element('div', '', 'saved-card-actions');
        const info = element('div', '', 'saved-card-info');
        info.append(heading, edited, warning, actions);
        article.append(preview, info);

        function showMissing(fields) {
            warning.textContent = fields.length ? missingAssetsText(fields) + ' Edit the design to replace them before exporting.' : '';
            warning.hidden = fields.length === 0;
            download.disabled = busy || fields.length > 0;
        }

        function queuePreview() {
            const current = ++revision;
            if (!previewStatus.hidden) previewStatus.textContent = 'Loading preview…';
            retry.setAttribute('aria-disabled', 'true');
            thumbnailQueue = thumbnailQueue.then(async () => {
                if (!article.isConnected || current !== revision) return;
                try {
                    const detail = await savedQuoteCards.get(card.id);
                    const { canvas, missing } = await renderSavedCard(detail);
                    if (article.isConnected && current === revision) {
                        const scale = Math.min(1, 320 / Math.max(canvas.width, canvas.height));
                        thumb.width = Math.max(1, Math.round(canvas.width * scale));
                        thumb.height = Math.max(1, Math.round(canvas.height * scale));
                        thumb.getContext('2d').drawImage(canvas, 0, 0, thumb.width, thumb.height);
                        thumb.hidden = false;
                        previewStatus.hidden = true;
                        if (document.activeElement === retry) edit.focus();
                        retry.hidden = true;
                        showMissing([...missing]);
                    }
                    canvas.width = canvas.height = 1;
                } catch (error) {
                    if (article.isConnected && current === revision) {
                        thumb.hidden = true;
                        previewStatus.hidden = false;
                        previewStatus.textContent = error.message;
                        retry.hidden = false;
                        retry.removeAttribute('aria-disabled');
                    }
                }
            });
        }
        thumbnails.set(preview, queuePreview);

        function update(next) {
            card = next;
            heading.textContent = card.name;
            retry.setAttribute('aria-label', 'Retry preview · ' + card.name);
            time.dateTime = card.updatedAt;
            const timestamp = new Date(card.updatedAt);
            time.textContent = Number.isNaN(timestamp.valueOf()) ? 'date unavailable' : date.format(timestamp);
            if ((card.cardType ?? 'image') === 'image') edit.after(download);
            else download.remove();
            for (const button of actions.children) button.setAttribute('aria-label', button.textContent + ' · ' + card.name);
            showMissing(card.unavailableAssets ?? []);
            if (article.isConnected) queuePreview();
        }

        function action(label, run) {
            const button = element('button', label, 'ui-button');
            button.type = 'button';
            button.addEventListener('click', async () => {
                if (busy) return;
                busy = true;
                article.setAttribute('aria-busy', 'true');
                message.textContent = '';
                try {
                    await run(button);
                } catch (error) {
                    message.textContent = error.message;
                } finally {
                    busy = false;
                    article.removeAttribute('aria-busy');
                    download.disabled = !warning.hidden;
                }
            });
            actions.append(button);
            return button;
        }

        const edit = action('Edit', async trigger => {
            const detail = await savedQuoteCards.get(card.id);
            await openQuoteImageEditor(trigger, { card: detail, onSaved: update });
        });
        edit.classList.add('ui-button-primary');
        const download = action('Download PNG', async () => {
            const { canvas, missing } = await renderSavedCard(await savedQuoteCards.get(card.id));
            try {
                showMissing([...missing]);
                if (missing.size) throw new Error('Replace the missing assets before downloading this design.');
                downloadQuoteCard(await quoteCardPng(canvas, card.quoteId ?? 'personal-' + card.id));
            } finally {
                canvas.width = canvas.height = 1;
            }
        });
        action('Duplicate', async returnTo => {
            const createModal = await loader.get('ui.action.modal');
            let duplicate;
            if (await cardNameDialog(createModal, {
                title: 'Duplicate design', submitLabel: 'Duplicate',
                name: Array.from(card.name).slice(0, cardNameLimit - 5).join('') + ' copy', returnTo,
                async submit(name) {
                    ({ card: duplicate } = await savedQuoteCards.write({ intent: 'duplicate', id: card.id, name }));
                },
            })) {
                const newCard = row(duplicate);
                list.prepend(newCard);
                message.textContent = 'Design duplicated.';
                newCard.querySelector('button').focus();
            }
        });
        action('Delete', async returnTo => {
            const createModal = await loader.get('ui.action.modal');
            if (await deleteCardDialog(createModal, {
                name: card.name, returnTo,
                submit: () => savedQuoteCards.write({ intent: 'delete', id: card.id, version: card.version }),
            })) {
                const neighbor = article.nextElementSibling ?? article.previousElementSibling;
                observer.unobserve(preview);
                article.remove();
                empty.hidden = Boolean(list.children.length) || Boolean(after);
                message.textContent = 'Design deleted.';
                (neighbor?.querySelector('button') ?? (after ? more : empty.querySelector('a')))?.focus();
            }
        });

        update(card);
        observer.observe(preview);
        return article;
    }

    async function load() {
        more.disabled = true;
        root.setAttribute('aria-busy', 'true');
        message.textContent = 'Loading saved designs…';
        try {
            const { cards, next } = await savedQuoteCards.list(after);
            list.append(...cards.map(row));
            after = next;
            empty.hidden = Boolean(list.children.length) || Boolean(after);
            more.hidden = !after;
            more.textContent = 'Load more';
            message.textContent = '';
        } catch (error) {
            more.hidden = false;
            more.textContent = 'Retry';
            message.textContent = error.message;
        } finally {
            root.removeAttribute('aria-busy');
            more.disabled = false;
        }
    }
    more.addEventListener('click', () => void load());
    void load();
}
