import { prepareHelpers } from './helpers-ui.js?v=0.21.349-navbar';
import { bindCollectionOrdering } from './collection-ordering.js?v=4';

const playlistKey = 'playlist';
const maxTrackBytes = 32_000_000;
const importCompleteMessage = 'Playlist imported into your account.';
let database;

export function accountMusicUrl(action, params) {
    return '/?' + new URLSearchParams({ action: 'customer-music-' + action, ...params });
}

async function accountMusic(action, options = {}) {
    const headers = { Accept: 'application/json', ...options.headers };
    if (options.method) headers['X-CSRF-Token'] = document.querySelector('meta[name="csrf-token"]').content;
    const response = await fetch(accountMusicUrl(action), { ...options, headers, cache: 'no-store' });
    if (!response.ok) {
        const result = await response.json().catch(() => ({}));
        throw new Error(result.error || 'The saved playlist request failed.');
    }
    const result = await response.json();
    return { ...result, tracks: result.tracks.map(track => ({ ...track, id: String(track.id) })) };
}

export function loadAccountMusic(signal) {
    return accountMusic('list', { signal });
}

export function uploadAccountTrack(file, { name = file.name, signal } = {}) {
    if (!/\.mp3$/i.test(name) || file.size === 0 || file.size > maxTrackBytes) {
        throw new Error('Choose a non-empty MP3 file up to 32 MB.');
    }
    return accountMusic('add', {
        method: 'PUT', body: file, signal,
        headers: { 'Content-Type': 'application/octet-stream', 'X-Track-Name': encodeURIComponent(name) },
    });
}

function musicStorageLabel(storage) {
    const units = new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 });
    const bytes = storage.usedBytes;
    if (bytes < 1000) return `${units.format(bytes)} B used of ${storage.limitBytes / 1e9} GB`;
    if (bytes < 1e6) return `${units.format(bytes / 1e3)} KB used of ${storage.limitBytes / 1e9} GB`;
    if (bytes < 1e9) return `${units.format(bytes / 1e6)} MB used of ${storage.limitBytes / 1e9} GB`;
    return `${units.format(bytes / 1e9)} GB used of ${storage.limitBytes / 1e9} GB`;
}

function openMusicDatabase() {
    if (!database) {
        database = new Promise((resolve, reject) => {
            const request = indexedDB.open('quotes-fullscreen-music', 1);
            request.onupgradeneeded = () => request.result.createObjectStore('music');
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
        }).catch(error => {
            database = undefined;
            throw error;
        });
    }
    return database;
}

async function readMusic(key) {
    const db = await openMusicDatabase();
    const request = db.transaction('music').objectStore('music').get(key);
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

async function savePlaylist(change) {
    const db = await openMusicDatabase();
    return new Promise((resolve, reject) => {
        const tx = db.transaction('music', 'readwrite');
        const store = tx.objectStore('music');
        const request = store.get(playlistKey);
        let tracks;
        request.onsuccess = () => {
            tracks = change(request.result ?? [], store);
            store.put(tracks, playlistKey);
        };
        tx.oncomplete = () => resolve(tracks);
        tx.onabort = () => reject(tx.error ?? new Error('The playlist update was canceled.'));
    });
}

function element(tag, text, className) {
    const node = document.createElement(tag);
    if (text) node.textContent = text;
    if (className) node.className = className;
    return node;
}

function button(label, className = 'ui-button') {
    const node = element('button', label, className);
    node.type = 'button';
    return node;
}

function musicGraphView(host) {
    const owner = host.ownerDocument.defaultView;
    let graph;
    let frame;

    function hide() {
        if (!owner.closed) owner.cancelAnimationFrame(frame);
        graph?.destroy();
        graph = undefined;
        host.hidden = true;
    }

    function sync(active, createGraph, source) {
        if (!active) {
            hide();
            return;
        }
        if (graph || !createGraph || !source) return;
        host.hidden = false;
        const mounted = createGraph(host, { isPlaying: true, isActive: true }, {
            style: 'tsunami', showMute: false, overlayHeader: false, transparentBackground: true,
            attackMs: 85, releaseMs: 350,
        });
        graph = mounted;
        mounted.attachAudioNode(source);
        void mounted.resume().then(ready => {
            if (graph !== mounted) return;
            if (!ready) {
                hide();
                return;
            }
            const started = owner.performance.now();
            function advancePhase(now) {
                mounted.setPlayback({ isPlaying: true, currentMs: now - started });
                frame = owner.requestAnimationFrame(advancePhase);
            }
            frame = owner.requestAnimationFrame(advancePhase);
        });
    }

    return { sync, hide };
}

export function startCollectionMusic(url) {
    const audio = new Audio(url);
    const playback = audio.play();
    void playback.catch(() => {});
    let context;
    const AudioContext = window.AudioContext ?? window.webkitAudioContext;
    if (AudioContext && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
        try {
            context = new AudioContext();
            void context.resume().catch(() => {});
        } catch {
            // The media element can play independently of the graph.
        }
    }
    return {
        audio, playback, context, url,
        destroy() {
            audio.pause();
            audio.removeAttribute('src');
            audio.load();
            if (context) void context.close().catch(() => {});
        },
    };
}

export function mountFullscreenMusic(hero, signal, collectionTracks = null, startedMusic = null) {
    const audio = startedMusic?.audio ?? new Audio();
    const bannerGraph = musicGraphView(hero.querySelector('[data-feature-music-graph]'));
    const desktopBanner = matchMedia('(min-width: 691px)');
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    let audioContext = startedMusic?.context;
    let audioSource;
    let graphLoader;
    let createBannerGraph;
    let pipGraph;
    let createPipGraph;
    let notifyPipPlayback;
    let tracks = collectionTracks ?? [];
    let storage;
    let browserTracks = [];
    let importedBrowserTracks = false;
    let playlistVersion = 0;
    let playlistLoading;
    let currentId;
    let sourceUrl;
    let attempt = 0;
    let starting = false;
    let busy = false;
    let driveTransfer;
    let opening = false;
    let reopenAfterClose;
    let dialog;
    let view;
    let message = '';
    function syncGraph() {
        if (signal.aborted) return;
        const active = !audio.paused && !audio.ended && !reducedMotion.matches;
        const showInBanner = !document.fullscreenElement && desktopBanner.matches && hero.hasAttribute('data-discover-banner');
        bannerGraph.sync(active && (showInBanner || document.fullscreenElement === hero), createBannerGraph, audioSource);
        pipGraph?.sync(active, createPipGraph, audioSource);
    }

    function prepareGraph() {
        const AudioContext = window.AudioContext ?? window.webkitAudioContext;
        if (reducedMotion.matches || !AudioContext) return;
        graphLoader ??= prepareHelpers('ui.audio.audiograph').then(loader => loader.get('ui.audio.audiograph')).then(factory => {
            createBannerGraph = factory;
            syncGraph();
        }).catch(error => console.warn('The banner audio graph could not load.', error));
        if (audioSource && audioContext.state === 'running') return;
        try {
            audioContext ??= new AudioContext();
            // Connect the player's output independently so hiding the graph leaves playback intact.
            void audioContext.resume().then(() => {
                if (signal.aborted) return;
                if (!audioSource) {
                    audioSource = audioContext.createMediaElementSource(audio);
                    audioSource.connect(audioContext.destination);
                }
                syncGraph();
            }).catch(error => console.warn('The banner audio graph could not connect.', error));
        } catch (error) {
            console.warn('The banner audio graph could not start.', error);
        }
    }

    function showPlayback() {
        if (signal.aborted) return;
        hero.toggleAttribute('data-music-playing', !audio.paused);
        const playing = !audio.paused && !audio.ended;
        const playbackBusy = busy && !driveTransfer;
        const editingBusy = busy || Boolean(driveTransfer);
        notifyPipPlayback?.({
            playing,
            disabled: playbackBusy || starting || (!tracks.length && !playing),
            message,
        });
        if (!view) return;
        const label = starting ? 'Starting music' : audio.paused ? 'Play music' : 'Pause music';
        view.play.setAttribute('aria-label', label);
        view.play.title = label;
        view.playIcon.toggleAttribute('hidden', !audio.paused);
        view.pauseIcon.toggleAttribute('hidden', audio.paused);
        view.play.disabled = playbackBusy || starting || !tracks.length;
        view.previous.disabled = view.next.disabled = playbackBusy || starting || tracks.length < 2;
        view.add.disabled = editingBusy || (storage && !storage.limitBytes);
        view.importTracks.disabled = editingBusy;
        view.driveImport?.control.setAttribute('aria-disabled', String(editingBusy));
        if (busy && !driveTransfer) view.list.setAttribute('aria-busy', 'true');
        else view.list.removeAttribute('aria-busy');
        for (const row of view.list.children) {
            if (!row.dataset.id) continue;
            const current = row.dataset.id === currentId;
            row.toggleAttribute('data-current', current);
            const trackButton = row.querySelector('.feature-music-track');
            trackButton.setAttribute('aria-current', String(current));
            trackButton.disabled = playbackBusy;
            const grip = row.querySelector('[data-collection-grip]');
            if (grip) grip.disabled = editingBusy || tracks.length < 2;
            const remove = row.querySelector('[data-action="remove"]');
            if (remove) remove.disabled = editingBusy;
            row.querySelector('.feature-music-playing').hidden = !(current && !audio.paused && !audio.ended && !starting);
        }
        view.message.textContent = message;
        view.message.toggleAttribute('data-info', busy || message === importCompleteMessage);
    }

    function pause() {
        attempt += 1;
        starting = false;
        audio.pause();
        syncGraph();
        showPlayback();
    }

    function clearSource() {
        pause();
        audio.removeAttribute('src');
        audio.load();
        if (sourceUrl?.startsWith('blob:')) URL.revokeObjectURL(sourceUrl);
        sourceUrl = undefined;
        currentId = undefined;
    }

    async function play(id, initialPlayback) {
        if (!id || signal.aborted) return;
        prepareGraph();
        if (currentId !== id) clearSource();
        currentId = id;
        const ticket = ++attempt;
        starting = true;
        message = '';
        showPlayback();
        try {
            if (!sourceUrl) {
                if (collectionTracks) {
                    sourceUrl = tracks.find(track => track.id === id).url;
                } else if (storage) {
                    sourceUrl = accountMusicUrl('file', { id });
                } else {
                    const file = await readMusic(id);
                    if (ticket !== attempt) return;
                    if (!file) throw new Error('MP3 is unavailable.');
                    sourceUrl = URL.createObjectURL(file);
                }
                audio.src = sourceUrl;
            }
            if (audio.ended) audio.currentTime = 0;
            await (initialPlayback ?? audio.play());
        } catch (error) {
            if (ticket !== attempt) return;
            message = error.name === 'NotAllowedError'
                ? 'Playback was blocked. Select Play music to try again.'
                : 'This track could not play. Try another MP3.';
        } finally {
            if (ticket === attempt) {
                starting = false;
                showPlayback();
            }
        }
    }

    audio.addEventListener('play', showPlayback);
    audio.addEventListener('pause', showPlayback);
    for (const event of ['playing', 'pause', 'ended']) audio.addEventListener(event, syncGraph);
    reducedMotion.addEventListener('change', () => {
        if (!reducedMotion.matches && !audio.paused) prepareGraph();
        syncGraph();
    }, { signal });
    function advanceTrack(direction) {
        if (!tracks.length) return;
        const index = tracks.findIndex(track => track.id === currentId);
        const start = index === -1 && direction < 0 ? 0 : index;
        const next = (start + direction + tracks.length) % tracks.length;
        void play(tracks[next].id);
    }

    function togglePlayback() {
        if ((busy && !driveTransfer) || starting) return;
        if (!audio.paused && !audio.ended) {
            pause();
            return;
        }
        const current = tracks.find(track => track.id === currentId) ?? tracks[0];
        if (current) void play(current.id);
    }

    audio.addEventListener('ended', () => advanceTrack(1));
    audio.addEventListener('error', () => {
        if (!sourceUrl || !audio.error) return;
        message = 'This track could not play. Try another MP3.';
        showPlayback();
    });

    function setAccountPlaylist(result) {
        storage = result.storage;
        tracks = result.tracks;
    }

    async function refreshPlaylist() {
        const version = ++playlistVersion;
        const result = hero.hasAttribute('data-customer-music') ? await accountMusic('list', { signal }) : null;
        const local = await readMusic(playlistKey).catch(error => {
            if (!result?.storage.limitBytes && !result?.tracks.length) throw error;
            return [];
        });
        if (signal.aborted || version !== playlistVersion) return;
        browserTracks = local ?? [];
        if (result && (result.storage.limitBytes || result.tracks.length)) {
            setAccountPlaylist(result);
        } else {
            storage = undefined;
            tracks = browserTracks;
        }
        if (currentId && !tracks.some(track => track.id === currentId)) clearSource();
        renderPlaylist();
    }

    async function loadPlaylist() {
        if (busy || collectionTracks) return;
        playlistLoading ??= refreshPlaylist().finally(() => { playlistLoading = undefined; });
        await playlistLoading;
    }

    function renderPlaylist() {
        if (!view) return;
        const focused = document.activeElement;
        const focusId = focused?.closest('[data-id]')?.dataset.id;
        const focusAction = focused?.dataset.action;
        view.stopOrdering?.();
        view.list.replaceChildren();
        view.empty.hidden = Boolean(tracks.length || driveTransfer);
        view.importTracks.hidden = !storage?.limitBytes || !browserTracks.length || importedBrowserTracks;
        view.summary.textContent = collectionTracks ? 'Tracks loop in the collection’s saved order.' : storage
            ? 'Tracks are saved to your account and loop in playlist order.'
            : 'Tracks stay in this browser and loop in playlist order.';
        view.usage.textContent = storage ? musicStorageLabel(storage) + ' across music and images' : '';
        view.usage.hidden = !storage;
        if (storage && !storage.limitBytes) view.summary.textContent = 'Upgrade to Plus or Pro to upload more tracks.';
        for (const [index, track] of tracks.entries()) {
            const row = element('li');
            row.dataset.id = track.id;
            const name = button(track.name, 'ui-button ui-button-borderless feature-music-track');
            name.title = 'Play ' + track.name;
            name.disabled = busy;
            name.addEventListener('click', () => { void play(track.id); });
            const label = element('div', null, 'feature-music-track-label');
            const playing = element('span', 'Playing', 'feature-music-playing');
            playing.hidden = true;
            label.append(name, playing);
            row.append(label);
            if (collectionTracks) {
                view.list.append(row);
                continue;
            }
            const grip = button('', 'ui-button ui-button-borderless feature-music-grip');
            grip.dataset.collectionGrip = '';
            grip.dataset.action = 'move';
            grip.setAttribute('aria-label', 'Reorder ' + track.name);
            grip.setAttribute('aria-keyshortcuts', 'ArrowUp ArrowDown');
            grip.title = 'Drag or use the up and down arrow keys to reorder';
            grip.disabled = busy || tracks.length < 2;
            grip.toggleAttribute('data-can-move-up', index > 0);
            grip.toggleAttribute('data-can-move-down', index < tracks.length - 1);
            row.classList.add('feature-music-orderable-track');
            row.prepend(grip);
            const controls = element('div', null, 'feature-music-track-actions');
            const remove = button('', 'ui-button ui-button-borderless');
            remove.dataset.action = 'remove';
            remove.title = 'Remove';
            remove.setAttribute('aria-label', 'Remove ' + track.name);
            remove.append(view.createIcon('actions.delete', { size: 17, decorative: true }));
            remove.disabled = busy;
            remove.addEventListener('click', () => { void removeTrack(track.id); });
            controls.append(remove);
            row.append(controls);
            view.list.append(row);
        }
        if (driveTransfer) {
            const pending = element('li', null, 'feature-music-pending');
            const filename = element('span', driveTransfer.name, 'feature-music-pending-name');
            const stage = element('span', driveTransfer.stage, 'feature-music-pending-stage');
            pending.append(filename, stage);
            view.list.prepend(pending);
        }
        view.transferStatus.textContent = driveTransfer ? `${driveTransfer.name}. ${driveTransfer.stage}` : '';
        if (focusId && !busy) {
            const row = Array.from(view.list.children).find(item => item.dataset.id === focusId);
            const target = Array.from(row?.querySelectorAll('button') ?? [])
                .find(control => control.dataset.action === focusAction && !control.disabled);
            (target ?? row?.querySelector('button') ?? view.add).focus({ preventScroll: true });
        }
        showPlayback();
    }

    async function showImportError(message, title, control, currentView = view) {
        if (signal.aborted || !currentView || view !== currentView) return;
        await currentView.alert(message, {
            title, variant: 'danger', parent: currentView.parent, workspaceBridge: false,
        });
        if (view === currentView && control?.isConnected) control.focus({ preventScroll: true });
    }

    async function updatePlaylist(change, progress = '', onError) {
        if (busy) return false;
        let failure;
        busy = true;
        playlistVersion += 1;
        message = progress;
        showPlayback();
        try {
            await change();
            return true;
        } catch (error) {
            failure = error.name === 'QuotaExceededError'
                ? 'Browser storage is full. Remove a track and try again.'
                : error.message || 'The playlist could not be saved. Try again.';
            message = onError ? '' : failure;
            return false;
        } finally {
            busy = false;
            renderPlaylist();
            if (failure && onError) await onError(failure);
        }
    }

    async function removeTrack(id) {
        if (driveTransfer) return;
        const oldIndex = tracks.findIndex(track => track.id === id);
        const saved = await updatePlaylist(async () => {
            if (storage) {
                setAccountPlaylist(await accountMusic('edit', {
                    method: 'POST', body: new URLSearchParams({ id, operation: 'remove' }), signal,
                }));
                return;
            }
            tracks = await savePlaylist((items, store) => {
                store.delete(id);
                return items.filter(track => track.id !== id);
            });
        });
        if (saved && currentId && !tracks.some(track => track.id === currentId)) {
            const wasPlaying = !audio.paused || starting;
            clearSource();
            showPlayback();
            if (wasPlaying) void play((tracks[oldIndex] ?? tracks[0])?.id);
        }
    }

    async function moveTrack(grip, placement, target) {
        const id = grip.closest('[data-id]').dataset.id;
        const index = tracks.findIndex(track => track.id === id);
        if (busy || driveTransfer || collectionTracks || index < 0) return;
        const adjacent = placement === 'up' || placement === 'down';
        const targetId = adjacent
            ? tracks[index + (placement === 'up' ? -1 : 1)]?.id : target.dataset.id;
        if (!targetId || targetId === id) return;
        const insertAfter = placement === 'after' || placement === 'down';
        const activeView = view;
        const saved = await updatePlaylist(async () => {
            if (storage) {
                setAccountPlaylist(await accountMusic('edit', {
                    method: 'POST',
                    body: new URLSearchParams({
                        id, operation: 'move', targetId, placement: insertAfter ? 'after' : 'before',
                    }),
                    signal,
                }));
                return;
            }
            tracks = await savePlaylist(items => {
                const from = items.findIndex(track => track.id === id);
                const to = items.findIndex(track => track.id === targetId);
                if (from < 0 || to < 0) return items;
                const destination = to + Number(insertAfter) - Number(from < to);
                if (destination === from) return items;
                const [track] = items.splice(from, 1);
                items.splice(destination, 0, track);
                return items;
            });
        });
        const newPosition = tracks.findIndex(track => track.id === id) + 1;
        if (saved && newPosition && newPosition !== index + 1 && view && view === activeView) {
            const row = Array.from(view.list.children).find(item => item.dataset.id === id);
            row?.querySelector('[data-collection-grip]')?.focus({ preventScroll: true });
            view.orderStatus.textContent = tracks[newPosition - 1].name
                + ` moved to position ${newPosition} of ${tracks.length}.`;
        }
    }

    async function uploadTrack(file, name) {
        setAccountPlaylist(await uploadAccountTrack(file, { name, signal }));
    }

    function driveImportControl(playlist) {
        if (!storage?.limitBytes || !hero.hasAttribute('data-drive-music-import') || typeof BroadcastChannel !== 'function') {
            return null;
        }
        const control = button('Drive', 'ui-button feature-music-source');
        control.setAttribute('aria-label', 'Import from Google Drive');
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('width', '18');
        svg.setAttribute('height', '18');
        svg.setAttribute('aria-hidden', 'true');
        for (const [fill, points] of [
            ['#0f9d58', '8,2 12,9 4,23 0,16'],
            ['#f4b400', '8,2 16,2 24,16 16,16'],
            ['#4285f4', '8,16 24,16 20,23 4,23'],
        ]) {
            const polygon = document.createElementNS(svg.namespaceURI, 'polygon');
            polygon.setAttribute('fill', fill);
            polygon.setAttribute('points', points);
            svg.append(polygon);
        }
        control.prepend(svg);
        const panel = element('div', null, 'feature-drive-panel');
        panel.hidden = true;
        let attempt;
        const backButton = () => dialog?.refs.header.querySelector('.feature-drive-back');
        function backToPlaylist() {
            attempt?.retire(true);
            prepare();
        }
        function handleEscape(event) {
            if (panel.hidden) return;
            if (event.key !== 'Escape') return;
            event.preventDefault();
            backToPlaylist();
        }
        control.addEventListener('click', () => {
            if (busy || driveTransfer) return;
            message = '';
            showPlayback();
            const current = prepare();
            playlist.hidden = true;
            panel.hidden = false;
            backButton()?.focus();
            const pick = current.frame.contentDocument?.getElementById('pick');
            // A ready same-origin frame shares this activation. Never launch consent later from an async event.
            if (current.ready && pick && !pick.disabled) {
                pick.focus();
                if (current.frame.contentWindow?.navigator.userActivation?.isActive) pick.click();
            }
        });
        function prepare() {
            if (attempt) return attempt;
            const id = crypto.randomUUID();
            const channel = new BroadcastChannel('quotes-drive-music-' + id);
            const frame = element('iframe', null, 'feature-drive-frame');
            frame.title = 'Google Drive file picker';
            frame.tabIndex = 0;
            const current = { frame, ready: false, retire };
            function showPlaylist(restoreFocus) {
                panel.hidden = true;
                playlist.hidden = false;
                if (restoreFocus) control.focus();
            }
            function retire(restoreFocus = false) {
                if (attempt !== current) return;
                attempt = undefined;
                clearTimeout(timeout);
                channel.close();
                frame.remove();
                if (current.transfer && current.transfer === driveTransfer && !current.transfer.saving) driveTransfer = undefined;
                showPlaylist(restoreFocus);
            }
            const fail = error => {
                const visible = !panel.hidden;
                const downloading = current.transfer && current.transfer === driveTransfer;
                retire(visible);
                if (!visible && !downloading) return;
                renderPlaylist();
                prepare();
                void showImportError(error, 'Google Drive import failed', control);
            };
            let timeout = setTimeout(() => fail('Google Drive import could not load. Try again.'), 20_000);
            attempt = current;
            channel.addEventListener('message', async ({ data }) => {
                if (attempt !== current) return;
                if (data?.type === 'ready') {
                    current.ready = true;
                    clearTimeout(timeout);
                    timeout = setTimeout(() => fail('Google Drive import timed out. Try again.'), 10 * 60_000);
                    if (document.activeElement === backButton()) frame.contentDocument?.getElementById('pick')?.focus();
                    return;
                }
                if (data?.type === 'cancel') {
                    if (typeof data.error === 'string' && data.error) fail(data.error);
                    else if (!panel.hidden || current.transfer) {
                        const visible = !panel.hidden;
                        retire(visible);
                        renderPlaylist();
                        prepare();
                    }
                    else retire();
                    return;
                }
                if (data?.type === 'selected' && !panel.hidden && !driveTransfer) {
                    const name = typeof data.name === 'string' ? data.name.trim().slice(0, 255) : '';
                    current.transfer = driveTransfer = { name: name || 'Selected MP3', stage: 'Downloading from Google Drive…' };
                    showPlaylist(true);
                    renderPlaylist();
                    return;
                }
                if (data?.type !== 'save-mp3' || !current.transfer || current.transfer !== driveTransfer
                    || !(data.file instanceof File)) return;
                if (busy) {
                    fail('The playlist is busy. Try importing again shortly.');
                    return;
                }
                driveTransfer.saving = true;
                driveTransfer.stage = 'Saving…';
                driveTransfer.name = data.file.name;
                retire();
                renderPlaylist();
                const currentView = view;
                await updatePlaylist(async () => {
                    try {
                        await uploadTrack(data.file, data.file.name);
                    } finally {
                        driveTransfer = undefined;
                    }
                }, '', error => showImportError(error, 'Google Drive import failed', control, currentView));
                if (control.isConnected && !signal.aborted && view?.driveImport?.control === control) prepare();
            });
            frame.src = '/drive-music-import/#' + id;
            frame.addEventListener('load', () => {
                if (attempt === current && !frame.contentDocument?.getElementById('drive-music-import')) {
                    fail('Google Drive import is unavailable. Try again.');
                }
            });
            panel.append(frame);
            return current;
        }
        return { control, panel, prepare, backToPlaylist, handleEscape, close: () => attempt?.retire() };
    }

    function importBrowserPlaylist() {
        if (driveTransfer) return;
        const currentView = view;
        return updatePlaylist(async () => {
            for (const { id, name } of browserTracks) {
                const file = await readMusic(id);
                if (!file) throw new Error(`“${name}” is missing from this browser.`);
                try {
                    await uploadTrack(file, file.name ?? name + '.mp3');
                } catch (error) {
                    throw new Error(`Could not import “${name}”. ${error.message}`);
                }
            }
            importedBrowserTracks = true;
            message = importCompleteMessage;
        }, 'Importing tracks…', error => showImportError(error, 'Playlist import failed', currentView?.importTracks, currentView));
    }

    async function addFiles(input) {
        const files = Array.from(input.files);
        input.value = '';
        if (!files.length || driveTransfer) return;
        const currentView = view;
        const report = error => showImportError(error, 'MP3 upload failed', currentView?.add, currentView);
        if (files.some(file => !/\.mp3$/i.test(file.name) || file.size === 0)) {
            await report('Choose non-empty MP3 files and try again.');
            return;
        }
        await updatePlaylist(async () => {
            if (storage) {
                const errors = [];
                for (const file of files) {
                    if (signal.aborted) return;
                    try {
                        await uploadTrack(file, file.name);
                    } catch (error) {
                        errors.push(`${file.name} — ${error.message}`);
                    }
                }
                if (errors.length) throw new Error(errors.join(' '));
                return;
            }
            tracks = await savePlaylist((items, store) => {
                for (const file of files) {
                    const id = crypto.randomUUID();
                    store.put(file, id);
                    items.push({ id, name: file.name.replace(/\.mp3$/i, '') || file.name });
                }
                return items;
            });
        }, storage ? 'Uploading tracks…' : '', report);
    }

    async function openDialog(trigger = hero.querySelector('[data-feature-music]')) {
        if (signal.aborted || opening) return;
        if (dialog) {
            // The toolbar can receive a click while Helper finishes closing the dialog.
            reopenAfterClose = trigger;
            return;
        }
        opening = true;
        try {
            const loader = await prepareHelpers('ui.action.modal');
            const [createModal, { createIcon }, alert] = await Promise.all([
                loader.get('ui.action.modal'), loader.get('ui.icons'), loader.get('ui.dialog.alert'),
            ]);
            await loadPlaylist();
            if (signal.aborted) return;
            const content = element('div', null, 'feature-music-settings');
            const playlist = element('div', null, 'feature-music-settings');
            const list = element('ol', null, 'feature-music-list');
            const empty = element('p', 'No tracks added yet.');
            const feedback = element('p', null, 'feature-music-feedback');
            feedback.setAttribute('role', 'status');
            const fileInput = element('input');
            fileInput.type = 'file';
            fileInput.accept = '.mp3,audio/mpeg';
            fileInput.multiple = true;
            fileInput.hidden = true;
            fileInput.addEventListener('change', () => { void addFiles(fileInput); });
            function iconButton(label, icon) {
                const control = button('', 'ui-button ui-button-borderless feature-music-control');
                control.setAttribute('aria-label', label);
                control.title = label;
                control.append(createIcon(icon, { size: 20, decorative: true }));
                return control;
            }
            const add = button('Upload', 'ui-button feature-music-source');
            add.setAttribute('aria-label', 'Upload MP3 files');
            add.prepend(createIcon('data.upload', { size: 18, decorative: true }));
            add.addEventListener('click', () => {
                if (!busy) fileInput.click();
            });
            const previous = iconButton('Previous track', 'media.previous-track');
            previous.addEventListener('click', () => advanceTrack(-1));
            const playback = iconButton('Play music', 'media.play');
            const playIcon = playback.firstElementChild;
            const pauseIcon = createIcon('media.pause', { size: 20, decorative: true });
            playback.append(pauseIcon);
            playback.addEventListener('click', togglePlayback);
            const next = iconButton('Next track', 'media.next-track');
            next.addEventListener('click', () => advanceTrack(1));
            const transport = element('div', null, 'feature-music-transport');
            transport.setAttribute('role', 'group');
            transport.setAttribute('aria-label', 'Music playback');
            transport.append(previous, playback, next);
            const toolbar = element('div', null, 'feature-music-toolbar');
            const driveImport = collectionTracks ? null : driveImportControl(playlist);
            if (!collectionTracks) toolbar.append(add, fileInput);
            if (driveImport) toolbar.append(driveImport.control);
            toolbar.append(transport);
            const summary = element('p');
            const usage = element('p');
            usage.setAttribute('role', 'status');
            const importTracks = button('Import tracks from this browser');
            importTracks.addEventListener('click', () => { void importBrowserPlaylist(); });
            const orderStatus = element('p', null, 'sr');
            orderStatus.setAttribute('role', 'status');
            const transferStatus = element('p', null, 'sr');
            transferStatus.setAttribute('role', 'status');
            playlist.append(summary, usage, toolbar, importTracks, empty, list, orderStatus, transferStatus, feedback);
            content.append(playlist);
            if (driveImport) content.append(driveImport.panel);
            // Keep the page hero behind the sticky navbar. Fullscreen and collection players keep their own dialog.
            const parent = document.fullscreenElement === hero || hero.closest('.collection-slideshow-overlay')
                ? hero : document.body;
            view = { add, previous, play: playback, playIcon, pauseIcon, next, empty, list, orderStatus, message: feedback,
                createIcon, summary, usage, importTracks, driveImport, transferStatus, alert, parent };
            dialog = createModal({
                title: 'Background music', content, parent, workspaceBridge: false, className: 'feature-music-dialog',
                initialFocus: collectionTracks || (storage && !storage.limitBytes) ? playback : add,
                headerActions: driveImport ? [{
                    id: 'drive-back', label: 'Back to playlist', className: 'feature-drive-back', variant: 'ghost',
                    closeOnClick: false, onClick: driveImport.backToPlaylist,
                }] : [],
                actions: [{ id: 'close', label: 'Close', variant: 'ghost' }],
                onClose() {
                    closeDialog();
                    const returnFocus = trigger?.isConnected ? trigger : hero.querySelector('[data-feature-music]');
                    returnFocus?.focus({ preventScroll: true });
                    if (reopenAfterClose) {
                        const nextTrigger = reopenAfterClose;
                        reopenAfterClose = undefined;
                        void openDialog(nextTrigger);
                    }
                },
            });
            if (driveImport) dialog.refs.panel.addEventListener('keydown', driveImport.handleEscape);
            if (!collectionTracks) {
                view.stopOrdering = bindCollectionOrdering(list, moveTrack, {
                    scroller: dialog.refs.body, rowAttribute: 'data-id', previewRoot: parent,
                });
            }
            renderPlaylist();
            if (dialog.open() === false) throw new Error('The music dialog did not open.');
            driveImport?.prepare();
        } catch (error) {
            if (signal.aborted) return;
            closeDialog();
            const status = hero.querySelector('#feature-status');
            status.classList.remove('sr');
            status.textContent = error.message || 'The music playlist could not open.';
            console.error('Background music:', error);
        } finally {
            opening = false;
        }
    }

    function closeDialog() {
        const closing = dialog;
        dialog = undefined;
        view?.stopOrdering?.();
        view?.driveImport?.close();
        view = undefined;
        closing?.destroy();
    }

    hero.addEventListener('click', event => {
        const trigger = event.target.closest('[data-feature-music]');
        if (trigger) void openDialog(trigger);
    }, { signal });
    document.addEventListener('fullscreenchange', syncGraph, { signal });
    desktopBanner.addEventListener('change', syncGraph, { signal });
    window.addEventListener('pagehide', () => {
        reopenAfterClose = undefined;
        closeDialog();
        clearSource();
    }, { signal });
    signal.addEventListener('abort', () => {
        closeDialog();
        clearSource();
        bannerGraph.hide();
        pipGraph?.hide();
        if (audioContext) void audioContext.close().catch(error => console.warn('Background audio could not close.', error));
    }, { once: true });
    if (location.hash === '#background-music' && hero.querySelector('#background-music')) void openDialog();
    const firstTrack = collectionTracks?.[0];
    if (firstTrack && startedMusic?.url === firstTrack.url) {
        currentId = firstTrack.id;
        sourceUrl = firstTrack.url;
        if (audio.ended) advanceTrack(1);
        else void play(currentId, startedMusic.playback);
    } else if (firstTrack) {
        void play(firstTrack.id);
    } else if (startedMusic) {
        clearSource();
    }
    return {
        openDialog,
        togglePlayback,
        async setPipPlayback(notify) {
            notifyPipPlayback = notify;
            if (!notify) return;
            showPlayback();
            try {
                await loadPlaylist();
                if (notifyPipPlayback !== notify || busy) return;
                showPlayback();
            } catch {
                if (notifyPipPlayback === notify) {
                    const playing = !audio.paused && !audio.ended;
                    notify({ playing, disabled: !tracks.length && !playing, message: 'The saved music playlist could not be loaded.' });
                }
            }
        },
        setPipGraph(host, factory) {
            pipGraph?.hide();
            pipGraph = host ? musicGraphView(host) : undefined;
            createPipGraph = factory;
            syncGraph();
        },
    };
}
