export function mountFeaturedPictureInPicture(pipWindow, feature, { advance, togglePlayback, toggleMusic, onAudioGraphReady }) {
    const doc = pipWindow.document;
    doc.title = 'Quotes Library';
    doc.documentElement.lang = 'en';
    doc.body.classList.add('featured-pip');
    const style = doc.createElement('link');
    style.rel = 'stylesheet';
    style.href = document.querySelector('link[href^="/assets/quote-player.css"]').href;
    const helperStyle = doc.createElement('link');
    helperStyle.rel = 'stylesheet';
    helperStyle.href = document.querySelector('link[data-ui-bundle="ui"]').href;
    helperStyle.dataset.uiBundle = 'ui';
    helperStyle.addEventListener('load', () => {
        const script = doc.createElement('script');
        script.type = 'module';
        script.src = new URL('./pip-audiograph.js?v=0.21.342-navbar', import.meta.url).href;
        doc.head.append(script);
    }, { once: true });
    doc.head.append(helperStyle, style);

    const scene = doc.createElement('div');
    scene.className = 'scene-layer featured-pip-scene';
    scene.setAttribute('aria-hidden', 'true');
    const graph = doc.createElement('div');
    graph.className = 'feature-music-graph featured-pip-graph';
    graph.setAttribute('aria-hidden', 'true');
    graph.hidden = true;
    pipWindow.addEventListener('quotes-pip-audiograph-ready', event => {
        onAudioGraphReady(graph, event.detail);
    }, { once: true });
    const quote = doc.createElement('main');
    quote.className = 'featured-pip-quote';
    const controls = doc.createElement('div');
    controls.className = 'featured-pip-controls';
    controls.setAttribute('role', 'group');
    controls.setAttribute('aria-label', 'Featured quotes');

    function control(selector, label, onClick) {
        const button = doc.createElement('button');
        button.type = 'button';
        button.className = 'button';
        button.setAttribute('aria-label', label);
        button.title = label;
        const icon = feature.querySelector(selector)?.firstElementChild;
        if (icon) button.append(doc.importNode(icon, true));
        button.addEventListener('click', onClick);
        controls.append(button);
        return button;
    }

    const previous = control('[data-feature-back]', 'Previous quote', () => advance(-1));
    previous.setAttribute('data-feature-back', '');
    const play = control('[data-feature-play]', 'Play quote rotation', togglePlayback);
    play.classList.add('feature-playback');
    const next = control('[data-rotate]', 'Next quote', () => advance(1));
    const music = doc.createElement('button');
    music.type = 'button';
    music.className = 'button featured-pip-music';
    music.setAttribute('aria-label', 'Play background music');
    music.disabled = true;
    const musicIcon = feature.querySelector('[data-feature-music] svg');
    if (musicIcon) music.append(doc.importNode(musicIcon, true));
    const musicState = doc.createElement('span');
    musicState.className = 'featured-pip-music-state';
    musicState.setAttribute('aria-hidden', 'true');
    music.append(musicState);
    music.addEventListener('click', toggleMusic);
    const feedback = doc.createElement('p');
    feedback.className = 'featured-pip-feedback';
    feedback.setAttribute('role', 'status');
    const musicFeedback = doc.createElement('p');
    musicFeedback.className = 'featured-pip-feedback';
    musicFeedback.setAttribute('role', 'status');
    const footer = doc.createElement('footer');
    footer.className = 'featured-pip-footer';
    if (musicIcon) footer.append(music);
    footer.append(graph, controls);
    doc.body.append(scene, quote, footer, feedback, musicFeedback);

    return {
        window: pipWindow,
        render(feature) {
            scene.dataset.scene = feature.dataset.topic;
            const quotation = doc.importNode(feature.querySelector('.feature-quotation'), true);
            for (const link of quotation.querySelectorAll('a[href]')) {
                link.href = new URL(link.getAttribute('href'), location.href).href;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
            }
            quote.replaceChildren(quotation);
            quote.scrollTop = 0;
        },
        sync({ playing, canGoBack, hasRotation }) {
            const label = playing ? 'Pause quote rotation' : 'Play quote rotation';
            play.setAttribute('aria-label', label);
            play.title = label;
            play.toggleAttribute('data-playing', playing);
            previous.disabled = !canGoBack;
            play.disabled = next.disabled = !hasRotation;
            controls.hidden = !hasRotation;
        },
        progress(value) {
            play.style.setProperty('--feature-progress', value);
        },
        syncMusic({ playing = false, disabled, message = '' }) {
            const label = playing ? 'Pause background music' : 'Play background music';
            music.setAttribute('aria-label', label);
            music.title = label;
            music.toggleAttribute('data-playing', playing);
            music.disabled = disabled;
            musicFeedback.textContent = message;
        },
        showError(message) { feedback.textContent = message; },
    };
}
