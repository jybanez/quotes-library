import { fetchLibraryFragment } from './library-content.js?v=0.21.342-navbar';
import { prepareHelpers } from './helpers-ui.js?v=0.21.342-navbar';
import { mountFullscreenMusic } from './fullscreen-music.js?v=0.21.342-navbar';
import { mountFeaturedPictureInPicture } from './featured-pip.js?v=0.21.342-navbar';


function createMobileQuoteFitter(hero, signal) {
    const mobile = matchMedia('(max-width: 690px)');
    let panel;
    let detailsLabel;
    let frame = 0;
    const resize = new ResizeObserver(schedule);

    function schedule() {
        if (!signal.aborted && !frame) frame = requestAnimationFrame(fit);
    }

    function fit() {
        if (frame) cancelAnimationFrame(frame);
        frame = 0;
        if (!hero.isConnected || signal.aborted) return;
        const current = hero.querySelector('[data-feature] .feature-quotation:not(.is-leaving)');
        const block = current?.querySelector('blockquote');
        const link = current?.parentElement.querySelector('.actions a.primary');
        if (!block || !link) return;
        if (panel !== current) {
            resize.disconnect();
            resize.observe(current);
            panel = current;
            detailsLabel = link.textContent.trim();
        }
        block.removeAttribute('data-excerpt');
        if (link.textContent !== detailsLabel) link.textContent = detailsLabel;
        if (!mobile.matches || hero.matches(':fullscreen')) {
            block.style.removeProperty('--fitted-quote-size');
            block.style.removeProperty('--excerpt-lines');
            return;
        }

        const root = parseFloat(getComputedStyle(document.documentElement).fontSize);
        const minimum = 1.125 * root;
        const maximum = 2.75 * root;
        const byline = current.querySelector('.featured-byline') ?? current.querySelector('.attribution');
        const size = pixels => block.style.setProperty('--fitted-quote-size', (pixels / root).toFixed(4) + 'rem');
        const available = () => Math.max(0, current.getBoundingClientRect().bottom
            - block.getBoundingClientRect().top - (byline?.getBoundingClientRect().height ?? 0)
            - parseFloat(getComputedStyle(block).marginBlockEnd));
        const height = () => block.getBoundingClientRect().height;
        size(minimum);
        if (height() > available() + 0.5) {
            const line = parseFloat(getComputedStyle(block).lineHeight);
            link.textContent = 'Read full quote';
            block.style.setProperty('--excerpt-lines', String(Math.max(1, Math.floor(available() / line))));
            block.setAttribute('data-excerpt', '');
            return;
        }

        block.style.removeProperty('--excerpt-lines');
        let low = minimum;
        let high = maximum;
        for (let step = 0; step < 9; step++) {
            const middle = (low + high) / 2;
            size(middle);
            if (height() <= available() + 0.5) low = middle;
            else high = middle;
        }
        size(low);
    }

    mobile.addEventListener('change', schedule, { signal });
    window.addEventListener('resize', schedule, { signal });
    document.addEventListener('fullscreenchange', schedule, { signal });
    document.fonts.ready.then(schedule);
    signal.addEventListener('abort', () => {
        resize.disconnect();
        cancelAnimationFrame(frame);
    }, { once: true });
    return fit;
}

export function bindQuotePlayer(host, scope) {
    const lifetime = new AbortController();
    const { signal } = lifetime;
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    let quoteDuration = 15_000;
    const featureHistory = [];
    let featureIndex = 0;
    let playing = false;
    let elapsed = 0;
    let frame = 0;
    let clockWindow = window;
    let frameTime;
    let rotation;
    let automaticRotation = false;
    let heroHeightAnimation;
    let quoteFade;
    let copyToaster;
    let featuredPip;
    let featuredMusic;
    let fitMobileQuote;
    let openingPip = false;
    let homePlaybackStrip;
    let fullscreenReturnFocus;
    function stop() {
        setPlayback(false);
        featuredPip?.window.close();
        rotation?.abort();
        heroHeightAnimation?.cancel();
        stopQuoteFade();
    }
    window.addEventListener('pagehide', stop, { signal });
    document.addEventListener('visibilitychange', syncClock, { signal });
    reducedMotion.addEventListener('change', () => {
        if (reducedMotion.matches) {
            heroHeightAnimation?.cancel();
            stopQuoteFade();
        }
    }, { signal });

    async function writeClipboard(value) {
        if (!navigator.clipboard?.writeText) throw new Error('The Clipboard API is unavailable.');
        await navigator.clipboard.writeText(value);
    }

    async function showCopyConfirmation() {
        if (!copyToaster) {
            const loader = await prepareHelpers('ui.toast');
            const createToast = await loader.get('ui.toast');
            copyToaster = createToast({ position: 'top-right', max: 1 });
        }
        copyToaster.success('Quote and Attribution copied');
    }

    function showInteractionError(status, action, error) {
        status.hidden = false;
        status.textContent = action + ' ' + error.message;
        console.error(action, error);
    }

    function preloadScene(topic) {
        if (!topic) return Promise.resolve();
        const image = new Image();
        image.src = '/library/scenes/' + encodeURIComponent(topic) + '.webp';
        return image.decode();
    }

    function syncFullscreenButton(feature) {
        const button = feature?.querySelector('[data-feature-fullscreen]');
        if (!button) return;
        const hero = feature.closest('.discovery-home');
        button.hidden = !document.fullscreenEnabled || typeof hero?.requestFullscreen !== 'function';
        const stripButton = homePlaybackStrip?.querySelector('[data-feature-fullscreen]');
        if (stripButton) stripButton.hidden = button.hidden;
        const label = document.fullscreenElement === hero ? 'Exit fullscreen' : 'Enter fullscreen';
        button.setAttribute('aria-label', label);
        button.title = label;
    }

    async function toggleFullscreen(hero, returnFocus) {
        const status = hero.querySelector('#feature-status');
        try {
            if (document.fullscreenElement === hero) await document.exitFullscreen();
            else {
                fullscreenReturnFocus = returnFocus;
                await hero.requestFullscreen();
            }
        } catch (error) {
            fullscreenReturnFocus = undefined;
            status.classList.remove('sr');
            showInteractionError(status, 'Could not change fullscreen mode.', error);
        }
    }

    function fitFullscreenQuote(hero) {
        const quotation = hero.querySelector('.feature-quotation');
        const heading = quotation?.querySelector('blockquote');
        if (!heading) return;
        heading.style.removeProperty('--fullscreen-quote-size');
        if (document.fullscreenElement !== hero) return;

        const frameStyle = getComputedStyle(hero);
        const card = quotation.parentElement;
        const room = hero.clientHeight - parseFloat(frameStyle.paddingBlockStart) - parseFloat(frameStyle.paddingBlockEnd) - 1;
        const fits = () => card.getBoundingClientRect().height <= room;
        if (fits()) return;

        const naturalSize = parseFloat(getComputedStyle(heading).fontSize);
        const minimum = 1.125 * parseFloat(getComputedStyle(document.documentElement).fontSize);
        let low = Math.min(minimum, naturalSize);
        let high = naturalSize;
        while (high - low > 0.5) {
            const size = (low + high) / 2;
            heading.style.setProperty('--fullscreen-quote-size', size + 'px');
            if (fits()) low = size;
            else high = size;
        }
        heading.style.setProperty('--fullscreen-quote-size', low + 'px');
    }

    function mountHeroFullscreen(hero) {
        let idle;
        function showControls() {
            clearTimeout(idle);
            hero.removeAttribute('data-feature-controls-idle');
            if (document.fullscreenElement === hero) {
                idle = setTimeout(() => hero.setAttribute('data-feature-controls-idle', ''), 3000);
            }
        }
        for (const event of ['pointermove', 'pointerdown', 'focusin']) {
            hero.addEventListener(event, showControls, { signal });
        }
        hero.addEventListener('fullscreenchange', () => {
            heroHeightAnimation?.cancel();
            stopQuoteFade();
            const feature = hero.querySelector('[data-feature]');
            syncFullscreenButton(feature);
            fitFullscreenQuote(hero);
            const status = hero.querySelector('#feature-status');
            status.classList.add('sr');
            status.textContent = '';
            if (!hero.querySelector('.feature-music-dialog[aria-hidden="false"]')) {
                const focus = document.fullscreenElement === hero || !fullscreenReturnFocus?.isConnected
                    ? feature?.querySelector('[data-feature-fullscreen]') : fullscreenReturnFocus;
                focus?.focus({ preventScroll: true });
            }
            if (document.fullscreenElement !== hero) fullscreenReturnFocus = undefined;
            showControls();
        }, { signal });
        const sizeObserver = new ResizeObserver(() => {
            if (document.fullscreenElement === hero) fitFullscreenQuote(hero);
        });
        sizeObserver.observe(hero);
        signal.addEventListener('abort', () => {
            sizeObserver.disconnect();
            clearTimeout(idle);
        }, { once: true });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && document.fullscreenElement === hero
                && !hero.querySelector('.feature-music-dialog[aria-hidden="false"]')) {
                event.preventDefault();
                void toggleFullscreen(hero);
            }
        }, { signal });
    }

    function syncFeatureControls(feature = host.querySelector('[data-feature-id]')) {
        syncFullscreenButton(feature);
        const pipButton = feature?.querySelector('[data-feature-pip]');
        const supportsPip = typeof window.documentPictureInPicture?.requestWindow === 'function';
        if (pipButton) {
            pipButton.hidden = !supportsPip;
            const label = featuredPip ? 'Close picture-in-picture' : 'Open picture-in-picture';
            pipButton.setAttribute('aria-label', label);
            pipButton.title = label;
        }
        const back = feature?.querySelector('[data-feature-back]');
        const play = feature?.querySelector('[data-feature-play]');
        const strip = homePlaybackStrip;
        if (strip) {
            const title = strip.querySelector('h2');
            const label = play
                ? (playing ? 'Quotes are playing' : 'Quotes are paused') : 'Quote slideshow';
            if (title.textContent !== label) title.textContent = label;
            strip.querySelector('[data-home-playback-music]').disabled = !featuredMusic;
            const miniPlayer = strip.querySelector('[data-feature-pip]');
            miniPlayer.hidden = !pipButton || !supportsPip;
            const miniPlayerLabel = miniPlayer.querySelector('[data-mini-player-label]');
            miniPlayerLabel.textContent = featuredPip ? 'Close mini player' : 'Open mini player';
        }
        const canGoBack = Boolean(back?.dataset.featureBackUrl) || featureIndex > 0;
        featuredPip?.sync({ playing, canGoBack, hasRotation: Boolean(play) });
        if (!back || !play) return;
        back.hidden = false;
        back.setAttribute('aria-disabled', String(!canGoBack));
        play.hidden = false;
        play.toggleAttribute('data-playing', playing);
        const label = playing ? 'Pause quote rotation' : 'Play quote rotation';
        play.setAttribute('aria-label', label);
        play.title = playing ? label : `${label} (${quoteDuration / 1000} seconds per quote)`;
        drawProgress(play);
    }

    function drawProgress(play = host.querySelector('[data-feature-play]')) {
        const displayed = reducedMotion.matches ? Math.floor(elapsed / 1000) * 1000 : elapsed;
        const progress = (displayed / quoteDuration * 100) + '%';
        play?.style.setProperty('--feature-progress', progress);
        featuredPip?.progress(progress);
    }

    function syncClock() {
        if (!clockWindow.closed) clockWindow.cancelAnimationFrame(frame);
        clockWindow = featuredPip?.window ?? window;
        frameTime = undefined;
        if (playing && !rotation && (featuredPip || !document.hidden)) frame = clockWindow.requestAnimationFrame(tick);
    }

    function tick(now) {
        elapsed = Math.min(quoteDuration, elapsed + (frameTime === undefined ? 0 : now - frameTime));
        frameTime = now;
        drawProgress();
        if (elapsed === quoteDuration) void advanceFeature(1, true);
        else frame = clockWindow.requestAnimationFrame(tick);
    }

    function setPlayback(active) {
        playing = active;
        if (!active && automaticRotation) rotation?.abort();
        syncFeatureControls();
        syncClock();
    }

    function toggleQuotePlayback() {
        if (!playing && elapsed === quoteDuration) elapsed = 0;
        setPlayback(!playing);
    }

    async function toggleFeaturedPip() {
        if (featuredPip) {
            featuredPip.window.close();
            return;
        }
        if (openingPip) return;
        openingPip = true;
        let pipWindow;
        try {
            pipWindow = await window.documentPictureInPicture.requestWindow({ width: 440, height: 320 });
            if (signal.aborted) { pipWindow.close(); return; }
            const feature = host.querySelector('[data-feature-id]');
            featuredPip = mountFeaturedPictureInPicture(pipWindow, feature, {
                advance: direction => { void advanceFeature(direction); },
                togglePlayback: toggleQuotePlayback,
                toggleMusic: () => featuredMusic?.togglePlayback(),
                onAudioGraphReady(host, factory) {
                    if (featuredPip?.window === pipWindow) featuredMusic?.setPipGraph(host, factory);
                },
            });
            pipWindow.addEventListener('pagehide', () => {
                if (featuredPip?.window !== pipWindow) return;
                void featuredMusic?.setPipPlayback(null);
                featuredMusic?.setPipGraph(null);
                featuredPip = undefined;
                syncFeatureControls();
                syncClock();
            }, { once: true });
            featuredPip.render(feature);
            void featuredMusic?.setPipPlayback(featuredPip.syncMusic);
            syncFeatureControls(feature);
            syncClock();
        } catch (error) {
            pipWindow?.close();
            featuredPip = undefined;
            if (signal.aborted) return;
            syncFeatureControls();
            syncClock();
            const status = host.querySelector('#feature-status');
            status.classList.remove('sr');
            showInteractionError(status, 'Could not open picture-in-picture.', error);
        } finally {
            openingPip = false;
        }
    }

    async function advanceFeature(direction, automatic = false) {
        const feature = host.querySelector('[data-feature-id]');
        const next = feature?.querySelector('[data-rotate]');
        if (!next || rotation) return;
        const control = direction < 0 ? feature.querySelector('[data-feature-back]') : next;
        if (feature.hasAttribute('data-collection-playback')) {
            const path = direction < 0 ? control.dataset.featureBackUrl : next.href;
            await rotateFeature(control, new URL(path, location.href), null, automatic);
            return;
        }
        const targetIndex = featureIndex + direction;
        if (targetIndex < 0) return;
        const url = new URL(next.href);
        const targetId = featureHistory[targetIndex];
        if (targetId) {
            url.searchParams.delete('another');
            url.searchParams.set('featured', targetId);
        }
        await rotateFeature(control, url, targetIndex, automatic);
    }

    function stopQuoteFade() {
        quoteFade?.forEach(animation => animation.cancel());
        quoteFade = undefined;
    }

    function crossfadeQuote(home, replacement, outgoing, bounds, opacity) {
        const incoming = replacement.querySelector('.feature-quotation');
        if (!incoming) return;
        const heroBounds = home.getBoundingClientRect();
        outgoing.classList.add('is-leaving');
        outgoing.inert = true;
        outgoing.setAttribute('aria-hidden', 'true');
        outgoing.querySelectorAll('[id]').forEach(node => node.removeAttribute('id'));
        outgoing.style.top = (bounds.top - heroBounds.top + home.scrollTop) + 'px';
        outgoing.style.left = (bounds.left - heroBounds.left + home.scrollLeft) + 'px';
        outgoing.style.width = bounds.width + 'px';
        replacement.append(outgoing);

        const duration = document.fullscreenElement === home ? 420 : 260;
        const timing = { duration, easing: 'ease-in-out', fill: 'backwards' };
        const leave = outgoing.animate({ opacity: [opacity, 0] }, { ...timing, fill: 'both' });
        const enter = incoming.animate({ opacity: [0, 1] }, timing);
        quoteFade = [leave, enter];
        const cleanUp = () => {
            outgoing.remove();
            if (quoteFade?.[0] === leave) quoteFade = undefined;
        };
        leave.finished.then(cleanUp, cleanUp);
    }

    async function rotateFeature(control, url = control.href, targetIndex = null, automatic = false) {
        if (rotation) return;
        const controller = new AbortController();
        rotation = controller;
        automaticRotation = automatic;
        featuredPip?.showError('');
        syncClock();
        control.setAttribute('aria-busy', 'true');
        const status = host.querySelector('#feature-status');
        status.classList.add('sr');
        status.textContent = '';
        try {
            const fragment = await fetchLibraryFragment(url, scope, controller.signal);
            if (controller.signal.aborted) return;
            const replacement = fragment.content.querySelector('[data-feature]');
            const current = host.querySelector('[data-feature]');
            const stage = host.querySelector('.discovery-scene .scene-stage');
            if (!replacement || !current || !stage) throw new Error('Feature is unavailable.');
            if (current.hasAttribute('data-feature-id') && !replacement.dataset.featureId) throw new Error('The next quote is unavailable.');
            const topic = replacement.dataset.topic;
            const previous = stage.lastElementChild;
            const sceneChanged = previous.dataset.scene !== topic;
            if (sceneChanged) await preloadScene(topic);
            if (controller.signal.aborted) return;
            if (sceneChanged) {
                const layer = document.createElement('div');
                layer.className = 'scene-layer';
                layer.dataset.scene = topic;
                if (reducedMotion.matches) {
                    stage.replaceChildren(layer);
                } else {
                    layer.classList.add('is-arriving');
                    stage.replaceChildren(previous, layer);
                    const complete = () => { previous.remove(); layer.classList.remove('is-arriving'); };
                    layer.addEventListener('animationend', complete, { once: true });
                    setTimeout(complete, 250);
                }
            }
            const focused = document.activeElement;
            const focusSelector = ['data-feature-back', 'data-feature-play', 'data-rotate', 'data-feature-fullscreen', 'data-feature-music', 'data-feature-pip']
                .find(attribute => current.contains(focused) && focused.hasAttribute(attribute));
            const home = current.closest('.discovery-home');
            const hero = reducedMotion.matches || document.fullscreenElement === home ? null : home;
            const outgoing = home && !reducedMotion.matches ? current.querySelector('.feature-quotation') : null;
            const outgoingBounds = outgoing?.getBoundingClientRect();
            const outgoingOpacity = outgoing ? getComputedStyle(outgoing).opacity : null;
            const oldHeight = hero?.getBoundingClientRect().height;
            stopQuoteFade();
            heroHeightAnimation?.cancel();
            current.replaceWith(replacement);
            if (featuredPip && replacement.dataset.featureId) featuredPip.render(replacement);
            if (targetIndex !== null) {
                if (replacement.dataset.featureId !== current.dataset.featureId) {
                    featureIndex = targetIndex;
                    featureHistory[featureIndex] = replacement.dataset.featureId;
                }
            }
            if (replacement.hasAttribute('data-feature-id')) {
                elapsed = 0;
                if (!replacement.querySelector('[data-feature-play]')) playing = false;
                syncFeatureControls(replacement);
            }
            fitMobileQuote?.();
            if (home && document.fullscreenElement === home) fitFullscreenQuote(home);
            if (hero) {
                const newHeight = hero.getBoundingClientRect().height;
                if (oldHeight !== newHeight) {
                    const clip = 'inset(calc(-1 * var(--nav-height)) 0 0)';
                    heroHeightAnimation = hero.animate({
                        height: [oldHeight + 'px', newHeight + 'px'],
                        clipPath: [clip, clip],
                    }, { duration: 240, easing: 'ease-in-out', fill: 'backwards' });
                }
            }
            if (!automatic) {
                const words = replacement.querySelector('blockquote')?.textContent || '';
                status.textContent = 'Quote updated. ' + words;
            }
            if (current.contains(focused)) {
                (replacement.querySelector(focusSelector ? '[' + focusSelector + ']' : '[data-rotate]')
                    || replacement.querySelector('a'))?.focus({ preventScroll: true });
            }
            if (outgoing) crossfadeQuote(home, replacement, outgoing, outgoingBounds, outgoingOpacity);
        } catch (error) {
            if (!controller.signal.aborted) {
                setPlayback(false);
                status.classList.remove('sr');
                showInteractionError(status, 'Another quote could not load.', error);
                featuredPip?.showError('Another quote could not load. Try again.');
            }
        } finally {
            control.removeAttribute('aria-busy');
            rotation = undefined;
            automaticRotation = false;
            syncClock();
        }
    }

    function trackQuoteSourceClick(event) {
        if (!event.isTrusted || event.defaultPrevented || event.button !== (event.type === 'auxclick' ? 1 : 0)) return;
        const link = event.target.closest('a[data-source-click]');
        if (!link) return;

        void fetch(link.dataset.sourceClick, {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: { 'Content-Type': 'application/json', 'X-Quotes-Library-Fragment': scope },
            body: JSON.stringify({ source: link.dataset.sourceKey }),
        }).then(response => {
            if (response.status !== 204) throw new Error('Source click returned HTTP ' + response.status + '.');
        }).catch(error => console.warn('Quote source click was not recorded.', error));
    }

    host.addEventListener('click', trackQuoteSourceClick, { signal });
    host.addEventListener('auxclick', trackQuoteSourceClick, { signal });

    host.addEventListener('focusin', event => {
        if (playing && event.target.closest('[data-feature-id]') && !event.target.closest('.feature-navigation')) {
            setPlayback(false);
        }
    }, { signal });

    host.addEventListener('click', async event => {
        const rotate = event.target.closest('[data-rotate]');
        if (rotate && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            if (rotate.closest('[data-feature-id]')) await advanceFeature(1);
            else await rotateFeature(rotate);
            return;
        }

        const button = event.target.closest('button');
        if (!button || button.getAttribute('aria-disabled') === 'true' || button.hasAttribute('aria-busy')) return;
        if (button.hasAttribute('data-feature-play')) {
            toggleQuotePlayback();
        } else if (button.hasAttribute('data-feature-back')) {
            await advanceFeature(-1);
        } else if (button.hasAttribute('data-feature-fullscreen')) {
            const hero = button.closest('.discovery-home');
            await toggleFullscreen(hero ?? host.querySelector('.discovery-home'), hero ? undefined : button);
        } else if (button.hasAttribute('data-home-playback-music')) {
            await featuredMusic?.openDialog(button);
        } else if (button.hasAttribute('data-feature-pip')) {
            await toggleFeaturedPip();
        } else if (button.dataset.shareUrl) {
            const status = button.parentElement.querySelector('.share-status');
            status.textContent = '';
            button.setAttribute('aria-busy', 'true');
            try {
                if (typeof navigator.share !== 'function') {
                    throw new Error('This browser does not support device sharing.');
                }
                await navigator.share({ title: 'Wizaya Quotes', url: button.dataset.shareUrl });
            } catch (error) {
                if (error.name !== 'AbortError') {
                    showInteractionError(status, 'Could not share this quote.', error);
                }
            } finally {
                button.removeAttribute('aria-busy');
            }
        } else if (button.dataset.copyPath) {
            const status = button.closest('.quote-card').querySelector('.copy-status');
            status.textContent = '';
            button.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(button.dataset.copyPath);
                if (!response.ok) throw new Error('Copy request returned HTTP ' + response.status + '.');
                await writeClipboard(await response.text());
                await showCopyConfirmation().catch(error => {
                    showInteractionError(status, 'Could not show the copy confirmation.', error);
                });
            } catch (error) {
                showInteractionError(status, 'Could not copy the quote.', error);
            } finally {
                button.removeAttribute('aria-busy');
            }
        }
    }, { signal });

    return {
        initialize(root = host, startedMusic = null) {
            homePlaybackStrip = root.querySelector('[data-home-playback]');
            const feature = root.querySelector('[data-feature-id]');
            if (feature) {
                const hero = feature.closest('.discovery-home');
                const settings = hero.dataset.collectionSettings ? JSON.parse(hero.dataset.collectionSettings) : null;
                mountHeroFullscreen(hero);
                featuredMusic = mountFullscreenMusic(hero, signal, settings?.tracks ?? null, startedMusic);
                featureHistory[0] = feature.dataset.featureId;
                quoteDuration = (settings?.seconds ?? 15) * 1000;
                playing = settings?.autoplay !== false && Boolean(feature.querySelector('[data-feature-play]'));
                syncFeatureControls(feature);
                if (hero.hasAttribute('data-adaptive-mobile')) {
                    fitMobileQuote = createMobileQuoteFitter(hero, signal);
                    fitMobileQuote();
                }
                syncClock();
                return true;
            }
            return false;
        },
        destroy() {
            lifetime.abort();
            stop();
        },
    };
}
