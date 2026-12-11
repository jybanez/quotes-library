import { prepareHelpers } from './helpers-ui.js?v=0.21.344-navbar';
import { fetchLibraryFragment } from './library-content.js?v=0.21.344-navbar';
import { bindQuotePlayer } from './quote-player.js?v=0.21.344-navbar';
import { startCollectionMusic } from './fullscreen-music.js?v=0.21.344-navbar';

let opening = false;

document.addEventListener('click', async event => {
    const trigger = event.target.closest('[data-play-collection]');
    if (!trigger || event.defaultPrevented || event.button !== 0
        || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (opening) return;
    opening = true;
    trigger.setAttribute('aria-busy', 'true');
    const feedback = trigger.closest('header, li').querySelector('[data-collection-play-feedback]');
    feedback.textContent = '';
    const lifetime = new AbortController();
    let modal;
    let player;
    let startedMusic;
    const background = [];

    function restore() {
        lifetime.abort();
        startedMusic?.destroy();
        player?.destroy();
        modal?.destroy();
        for (const element of background) element.inert = false;
        opening = false;
        trigger.focus({ preventScroll: true });
    }

    try {
        const trackUrl = trigger.dataset.collectionStartTrack;
        if (trackUrl) startedMusic = startCollectionMusic(trackUrl);
        const [loader, fragment] = await Promise.all([
            prepareHelpers('ui.action.modal'),
            fetchLibraryFragment(trigger.href, 'public', lifetime.signal),
        ]);
        const createModal = await loader.get('ui.action.modal');
        const hero = fragment.content.querySelector('.discovery-home');
        const title = fragment.content.querySelector('.collection-player-heading h1')?.textContent;
        if (!hero || !title) throw new Error('The collection slideshow is unavailable.');
        modal = createModal({
            title, content: hero, size: 'full', className: 'collection-slideshow-overlay',
            draggable: false, closeOnEscape: false, workspaceBridge: false,
            initialFocus: '[aria-label="Close modal"]',
            onClose: restore,
        });
        if (!modal.open()) throw new Error('The collection slideshow could not open.');
        for (const element of document.body.children) {
            if (element === modal.refs.root || element.inert) continue;
            if (!element.matches('header, main, footer, .skip')) continue;
            element.inert = true;
            background.push(element);
        }
        player = bindQuotePlayer(modal.refs.body, 'public');
        if (player.initialize(undefined, startedMusic)) startedMusic = undefined;
        else {
            startedMusic?.destroy();
            startedMusic = undefined;
        }
        document.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || event.defaultPrevented || document.fullscreenElement) return;
            const active = document.querySelectorAll('[data-ui-modal-id][aria-hidden="false"]');
            if (active[active.length - 1] !== modal.refs.root) return;
            event.preventDefault();
            void modal.close({ reason: 'escape' });
        }, { signal: lifetime.signal });
    } catch (error) {
        restore();
        feedback.textContent = error.message;
        console.error('Collection slideshow:', error);
    } finally {
        trigger.removeAttribute('aria-busy');
    }
});
