import { mountLibraryBody } from './library-content.js?v=0.21.345-navbar';
import { mountCategoryNavigation } from './category-navigation.js?v=0.21.345-navbar';
import { mountQuoteEngagement } from './quote-engagement.js?v=0.21.345-navbar';

import { bindQuotePlayer } from './quote-player.js?v=collection-bookmarks-helper345';

const main = document.querySelector('#main');
const player = bindQuotePlayer(main, main.dataset.libraryScope);

if (document.body.hasAttribute('data-research-preview')) {
    window.addEventListener('pagehide', () => { document.body.hidden = true; });
    window.addEventListener('pageshow', event => {
        if (event.persisted) location.reload();
    });
}

function bindReflectionComposer(root) {
    const composer = root.querySelector('[data-reflection-composer]');
    if (!composer) return;
    const form = composer.querySelector('form');
    const text = form.querySelector('textarea');
    let pending = false;
    function reflect(state, focusSelector) {
        for (const panel of composer.querySelectorAll('[data-reflection-state]')) {
            panel.hidden = panel.dataset.reflectionState !== state;
        }
        composer.querySelector(focusSelector).focus();
    }
    composer.addEventListener('click', event => {
        if (event.target.closest('[data-reflection-enter]')) {
            if (pending) reflect('pending', '[data-reflection-state=pending] h3');
            else reflect('draft', 'textarea');
        } else if (event.target.closest('[data-reflection-exit]')) {
            form.reset();
            text.setCustomValidity('');
            reflect('guest', '[data-reflection-enter]');
        }
    });
    text.addEventListener('input', () => text.setCustomValidity(''));
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (!text.value.trim()) {
            text.setCustomValidity('Write a reflection before submitting.');
            text.reportValidity();
            return;
        }
        form.reset();
        pending = true;
        reflect('pending', '[data-reflection-state=pending] h3');
    });
}

function initializeLibraryBody(root) {
    player.initialize(root);
    bindReflectionComposer(root);
    mountCategoryNavigation(root, main.dataset.libraryScope);
    mountQuoteEngagement(root);
}

if (main.hasAttribute('data-library-load')) mountLibraryBody(main, initializeLibraryBody);
else initializeLibraryBody(main);
