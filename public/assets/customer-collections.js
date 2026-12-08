import { el } from './office-form.js';
import { bindCollectionOrdering } from './collection-ordering.js?v=3';
import { uploadAccountTrack } from './fullscreen-music.js?v=0.21.342-navbar';
import { imagePickerFields, mountImagePicker, openImageLibrary } from './customer-image-library.js?v=saved-cards';

import { imageSourceButtons, mountDriveImagePicker } from './drive-image-picker.js?v=1';

export async function mountCustomerCollections(root, uiLoader, showError) {
    const [createFormModal, createInlineText, createModal, createSearch, createEmpty, { createIcon }, createToast] = await Promise.all([
        'ui.form.modal', 'ui.inline.text', 'ui.action.modal', 'ui.search', 'ui.empty.state', 'ui.icons', 'ui.toast',
    ].map(name => uiLoader.get(name)));
    const url = new URL(root.dataset.collectionPath, location.href);
    if (root.dataset.page !== '1') url.searchParams.set('page', root.dataset.page);
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const title = root.querySelector('[data-collection-title]');
    const description = root.querySelector('[data-collection-description]');
    const picker = root.querySelector('[data-collection-picker]');
    const create = root.querySelector('[data-collection-create]');
    const saved = root.querySelector('[data-collection-saved]');
    const count = root.querySelector('[data-collection-count]');
    const visibility = root.querySelector('[data-collection-visibility]');
    const status = root.querySelector('[data-collection-status]');
    const undo = root.querySelector('[data-collection-undo]');
    const more = root.querySelector('[data-collection-menu]');
    let changing = false;
    let openingPlayback = false;
    let openingCover = false;
    let collectionMenu;
    let gripMenus = [];

    function collectionMenuItems() {
        return [
            { id: 'cover', label: 'Edit cover' },
            { id: 'description', label: 'Edit description' },
            { id: 'playback', label: 'Playback settings' },
            { id: 'share', label: 'Share' },
            { id: 'visibility', label: more.dataset.visibility === 'public' ? 'Unpublish collection' : 'Publish collection' },
            { id: 'delete', label: 'Delete collection', danger: true },
        ];
    }

    function openDialog(open, trigger) {
        try {
            open(trigger);
        } catch (error) {
            showError(error);
        }
    }

    async function request({ query, playback, intent, values = {}, signal } = {}) {
        const path = new URL(url);
        if (query !== undefined) path.searchParams.set('q', query);
        if (playback) path.searchParams.set('playback', '1');
        const options = { headers: { Accept: 'application/json' }, signal };
        if (intent) {
            options.method = 'POST';
            options.body = new URLSearchParams({ csrf: token, intent, ...values });
        }
        const response = await fetch(path, options);
        if (!response.headers.get('content-type')?.includes('application/json')) {
            throw new Error(`The collection request returned HTTP ${response.status}.`);
        }
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || `The collection request returned HTTP ${response.status}.`);
        return data;
    }

    async function openCover(trigger) {
        if (openingCover) return;
        openingCover = true;
        const lifetime = new AbortController();
        let modal;
        try {
            const [collection, library] = await Promise.all([request({ signal: lifetime.signal }), openImageLibrary(lifetime.signal)]);
            const content = el('div', null, 'customer-collection-dialog');
            const fields = el('div');
            fields.innerHTML = imagePickerFields('Upload');
            const coverSource = imageSourceButtons(fields, createIcon, 'cover images', { above: true });
            const { upload } = coverSource;
            const usage = el('p', null, 'customer-byline');
            library.mountUsage(usage);
            const error = el('p', null, 'form-error');
            error.setAttribute('role', 'alert');
            content.append(el('p', 'The cover appears on collection cards and pages. Anyone with a published link can see it. Slideshow quotes keep their own artwork.'),
                fields, usage, error);
            let selectedId = collection.cover_image_id;
            coverSource.imagePicker = mountImagePicker(fields, library, 'background', [['', 'Default cover']], null, (_image, id) => {
                selectedId = id ?? null;
            }, { selectedId, allowDeletion: false, loadFullImage: false });
            const choosingDrive = mountDriveImagePicker(content, fields, library,
                root.hasAttribute('data-drive-cover-import'), [coverSource], 'Back to covers');

            modal = createModal({
                title: 'Edit collection cover', content, workspaceBridge: false, autoBusy: true,
                className: 'customer-cover-modal',
                actions: [
                    { id: 'cancel', label: 'Cancel' },
                    { id: 'save', label: 'Save cover', variant: 'primary', async onClick() {
                        if (choosingDrive() || (upload.disabled && library.storage.limitBytes > 0)) return false;
                        try {
                            const result = await request({ intent: 'cover', values: { image_id: selectedId ?? '' } });
                            const cover = root.querySelector('[data-collection-cover]');
                            if (result.cover_url) cover.src = result.cover_url;
                            else cover.removeAttribute('src');
                            cover.hidden = !result.cover_url;
                            status.textContent = result.cover_url ? 'Cover saved.' : 'Default cover restored.';
                        } catch (failure) {
                            error.textContent = failure.message;
                            return false;
                        }
                    } },
                ],
                onClose() {
                    lifetime.abort();
                    modal.destroy();
                    openingCover = false;
                    trigger.focus();
                },
            });
            if (modal.open() === false) throw new Error('The collection cover dialog could not open.');
        } catch (error) {
            lifetime.abort();
            modal?.destroy();
            openingCover = false;
            throw error;
        }
    }

    async function openPlayback(trigger) {
        if (openingPlayback) return;
        openingPlayback = true;
        try {
            const [settings, createAudioPlayer] = await Promise.all([
                request({ playback: true }), uiLoader.get('ui.audio.player'),
            ]);
            const names = new Map(settings.availableTracks.map(track => [track.id, track.name]));
            const trackIds = settings.tracks.map(track => track.id);
            const form = el('form', null, 'customer-collection-dialog');
            form.innerHTML = `
                <label class="customer-playback-interval">Seconds per quote
                    <input class="ui-input" type="number" name="seconds" min="5" max="120" step="1" required>
                </label>
                <label class="customer-playback-option"><input type="checkbox" name="autoplay"> Autoplay quotes</label>
                <label class="customer-playback-option"><input type="checkbox" name="music"> Play background music</label>
                <fieldset class="customer-playback-playlist">
                    <legend>Collection playlist</legend>
                    <p>Anyone with the published collection link can play these tracks when background music is on.</p>
                    <ol role="list" aria-label="Playlist order"></ol>
                    <p class="customer-sr" role="status" data-playlist-order-status></p>
                    <p data-empty-playlist>No tracks selected.</p>
                    <div class="customer-playback-add">
                        <select class="ui-input" aria-label="Track from your uploads"></select>
                        <button type="button" class="ui-button">Add track</button>
                        <button type="button" class="ui-button" data-upload-tracks aria-label="Upload MP3 files" title="Upload MP3 files"></button>
                    </div>
                    <input type="file" accept=".mp3,audio/mpeg" multiple hidden>
                    <p class="customer-byline" role="status" data-track-upload-status></p>
                    <p class="form-error" role="alert" data-track-upload-error></p>
                    <p class="form-error" role="alert" data-track-preview-error></p>
                </fieldset>
                <p class="form-error" role="alert" data-playback-save-error></p>`;
            const { seconds, autoplay, music } = form.elements;
            seconds.value = settings.seconds;
            autoplay.checked = settings.autoplay;
            music.checked = settings.musicEnabled;
            const list = form.querySelector('ol');
            const empty = form.querySelector('[data-empty-playlist]');
            const select = form.querySelector('select');
            const add = form.querySelector('.customer-playback-add button');
            const error = form.querySelector('[data-playback-save-error]');
            const orderStatus = form.querySelector('[data-playlist-order-status]');
            const upload = form.querySelector('[data-upload-tracks]');
            upload.append(createIcon('data.upload', { size: 18, decorative: true }));
            const filesInput = form.querySelector('input[type=file]');
            const uploadStatus = form.querySelector('[data-track-upload-status]');
            const uploadError = form.querySelector('[data-track-upload-error]');
            const previewError = form.querySelector('[data-track-preview-error]');
            const uploads = new AbortController();
            const audio = new Audio();
            const trackPlayers = new Map();
            let previewId;
            let previewAttempt = 0;
            let uploading = false;
            let trackMenus = [];

            function syncPreview() {
                const preview = trackPlayers.get(previewId);
                if (!preview) return;
                const isPlaying = !audio.paused && !audio.ended;
                preview.row.toggleAttribute('data-preview-playing', isPlaying);
                preview.player.update({
                    isPlaying,
                    currentMs: audio.currentTime * 1000,
                    durationMs: Number.isFinite(audio.duration) ? audio.duration * 1000 : 0,
                });
            }

            function stopPreview() {
                previewAttempt += 1;
                const preview = trackPlayers.get(previewId);
                preview?.row.removeAttribute('data-preview-playing');
                preview?.player.update({ isPlaying: false, currentMs: 0, durationMs: 0 });
                previewId = undefined;
                audio.pause();
                audio.removeAttribute('src');
                audio.load();
                previewError.textContent = '';
            }

            function reportPreviewError() {
                if (previewId) previewError.textContent = 'Could not play the preview for ' + names.get(previewId) + '.';
            }

            function togglePreview(id, playing) {
                if (!playing) {
                    previewAttempt += 1;
                    audio.pause();
                    syncPreview();
                    return;
                }
                if (previewId !== id) {
                    if (previewId) stopPreview();
                    previewId = id;
                    audio.src = '/?' + new URLSearchParams({ action: 'customer-music-file', id });
                }
                previewError.textContent = '';
                const attempt = ++previewAttempt;
                void audio.play().catch(() => {
                    if (attempt !== previewAttempt) return;
                    syncPreview();
                    reportPreviewError();
                });
            }

            for (const event of ['play', 'pause', 'ended', 'timeupdate', 'loadedmetadata', 'durationchange']) {
                audio.addEventListener(event, syncPreview, { signal: uploads.signal });
            }
            audio.addEventListener('error', () => {
                if (audio.error) reportPreviewError();
            }, { signal: uploads.signal });

            function destroyTrackControls() {
                trackMenus.forEach(menu => menu.destroy());
                trackMenus = [];
                trackPlayers.forEach(({ player }) => player.destroy());
                trackPlayers.clear();
            }

            function renderPlaylist() {
                destroyTrackControls();
                list.replaceChildren();
                empty.hidden = trackIds.length > 0;
                for (const [index, id] of trackIds.entries()) {
                    const name = names.get(id);
                    const row = el('li', null, 'customer-playback-track');
                    row.dataset.playbackTrack = id;
                    const grip = el('button', null, 'ui-button ui-button-borderless customer-collection-grip');
                    grip.type = 'button';
                    grip.dataset.collectionGrip = '';
                    grip.setAttribute('aria-label', 'Reorder ' + name);
                    grip.setAttribute('aria-keyshortcuts', 'ArrowUp ArrowDown');
                    grip.toggleAttribute('data-can-move-up', index > 0);
                    grip.toggleAttribute('data-can-move-down', index < trackIds.length - 1);
                    grip.disabled = trackIds.length === 1;
                    const remove = el('button', null, 'ui-button ui-button-borderless');
                    remove.type = 'button';
                    remove.setAttribute('aria-label', 'Remove ' + name);
                    remove.append(createIcon('actions.delete', { size: 18, decorative: true }));
                    remove.addEventListener('click', () => {
                        if (previewId === id) stopPreview();
                        trackIds.splice(index, 1);
                        renderPlaylist();
                        const neighbor = list.children[Math.min(index, trackIds.length - 1)];
                        (neighbor?.querySelector(':scope > button:last-of-type') ?? add).focus();
                    });
                    const playerHost = el('div', null, 'customer-playback-audio');
                    const trackBody = el('div', null, 'customer-playback-track-body');
                    const trackName = el('span', name, 'customer-playback-track-name');
                    trackName.title = name;
                    trackBody.append(playerHost, trackName);
                    row.append(grip, trackBody, remove);
                    list.append(row);
                    const player = createAudioPlayer(playerHost, {}, {
                        compact: true,
                        ariaLabel: name + ' preview',
                        playLabel: 'Play preview of ' + name,
                        pauseLabel: 'Pause preview of ' + name,
                        seekLabel: 'Seek preview of ' + name,
                        onTogglePlay(playing) { togglePreview(id, playing); },
                        onSeek(currentMs) {
                            if (previewId === id && Number.isFinite(audio.duration)) audio.currentTime = currentMs / 1000;
                        },
                    });
                    trackPlayers.set(id, { row, player });
                    if (!grip.disabled) {
                        trackMenus.push(createDropdown(grip, [
                            { id: 'up', label: 'Move up', disabled: index === 0 },
                            { id: 'down', label: 'Move down', disabled: index === trackIds.length - 1 },
                        ], { ariaLabel: 'Reorder ' + name, placement: 'bottom-start', onSelect({ id }) { moveTrack(grip, id); } }));
                    }
                }
                syncPreview();
                select.replaceChildren();
                for (const [id, name] of names) {
                    if (trackIds.includes(id)) continue;
                    const option = el('option', name);
                    option.value = id;
                    select.append(option);
                }
                select.disabled = add.disabled = !select.options.length || trackIds.length >= 100;
                if (!select.options.length) select.append(el('option', names.size ? 'All tracks selected' : 'No uploaded tracks'));
            }

            function moveTrack(grip, placement, target) {
                const id = grip.closest('[data-playback-track]').dataset.playbackTrack;
                const index = trackIds.indexOf(id);
                const targetIndex = target ? trackIds.indexOf(target.dataset.playbackTrack) : -1;
                if (index < 0 || (target && targetIndex < 0)) return;
                let next = index + (placement === 'up' ? -1 : 1);
                if (target) {
                    next = targetIndex + (placement === 'after' ? 1 : 0) - (index < targetIndex ? 1 : 0);
                }
                if (next < 0 || next >= trackIds.length || next === index) return;
                trackIds.splice(index, 1);
                trackIds.splice(next, 0, id);
                renderPlaylist();
                list.children[next].querySelector('[data-collection-grip]').focus({ preventScroll: true });
                orderStatus.textContent = `${names.get(id)} moved to position ${next + 1} of ${trackIds.length}.`;
            }
            add.addEventListener('click', () => {
                const id = select.value;
                trackIds.push(id);
                renderPlaylist();
                (add.disabled ? list.lastElementChild.querySelector('button:not(:disabled)') : select).focus();
            });
            renderPlaylist();
            const modal = createModal({
                title: 'Playback settings', content: form, workspaceBridge: false,
                initialFocus: seconds,
                actions: [
                    { id: 'cancel', label: 'Cancel' },
                    { id: 'save', label: 'Save', variant: 'primary', className: 'customer-playback-save', async onClick() {
                        if (uploading || !form.reportValidity()) return false;
                        error.textContent = '';
                        try {
                            const saved = await request({ intent: 'playback', values: { seconds: seconds.value, autoplay: Number(autoplay.checked),
                                music_enabled: Number(music.checked), track_ids: JSON.stringify(trackIds) } });
                            root.querySelector('[data-play-collection]').dataset.collectionStartTrack = saved.start_track ?? '';
                            toaster.success('Playback settings saved.');
                            return true;
                        } catch (failure) {
                            error.textContent = failure.message;
                            return false;
                        }
                    } },
                ],
                onClose() {
                    uploads.abort();
                    stopOrdering();
                    stopPreview();
                    destroyTrackControls();
                    modal.destroy();
                    trigger.focus();
                },
            });
            const stopOrdering = bindCollectionOrdering(list, moveTrack, {
                scroller: modal.refs.body, rowAttribute: 'data-playback-track',
            });
            const saveButton = modal.refs.footer.querySelector('.customer-playback-save');
            upload.addEventListener('click', () => filesInput.click());
            filesInput.addEventListener('change', async () => {
                const files = Array.from(filesInput.files);
                filesInput.value = '';
                if (!files.length || uploading) return;
                uploading = upload.disabled = saveButton.disabled = true;
                uploadStatus.textContent = files.length === 1 ? 'Uploading track…' : 'Uploading tracks…';
                uploadError.textContent = '';
                const errors = [];
                let added = 0;
                let savedToLibrary = 0;
                try {
                    for (const file of files) {
                        if (uploads.signal.aborted) return;
                        try {
                            const result = await uploadAccountTrack(file, { signal: uploads.signal });
                            if (uploads.signal.aborted) return;
                            for (const track of result.tracks) names.set(track.id, track.name);
                            if (!trackIds.includes(result.trackId) && trackIds.length < 100) {
                                trackIds.push(result.trackId);
                                added += 1;
                            } else if (result.created) {
                                savedToLibrary += 1;
                            }
                        } catch (failure) {
                            errors.push(`${file.name} — ${failure.message}`);
                        }
                    }
                    if (uploads.signal.aborted) return;
                    renderPlaylist();
                    uploadError.textContent = errors.join(' ');
                    const messages = [];
                    if (added) messages.push(added === 1 ? 'Track added to the playlist.' : `${added} tracks added to the playlist.`);
                    if (savedToLibrary) messages.push('The playlist is full. Extra tracks are in your music library.');
                    if (!messages.length && !errors.length) messages.push('The selected tracks are already in the playlist.');
                    uploadStatus.textContent = messages.join(' ');
                } finally {
                    uploading = upload.disabled = saveButton.disabled = false;
                }
            });
            form.addEventListener('submit', event => {
                event.preventDefault();
                saveButton.click();
            });
            if (!modal.open()) {
                uploads.abort();
                destroyTrackControls();
                modal.destroy();
                throw new Error('Playback settings could not open.');
            }
        } finally {
            openingPlayback = false;
        }
    }

    function openCreate(trigger) {
        const modal = createFormModal({
            title: 'New collection', size: 'sm', workspaceBridge: false, submitLabel: 'Create collection',
            rows: [[{ type: 'input', input: 'text', name: 'name', label: 'Collection name', required: true, maxLength: 100 }]],
            async onSubmit({ name }, context) {
                try {
                    const result = await request({ intent: 'create', values: { name } });
                    location.assign(result.path);
                    return true;
                } catch (error) {
                    context.setFormError(error.message);
                    return false;
                }
            },
            onClose() { trigger.focus(); },
        });
        if (modal.open() === false) throw new Error('The new collection dialog could not open.');
    }

    function renderEmpty() {
        const host = root.querySelector('[data-collection-empty]');
        if (!host) return;
        const list = host.dataset.collectionEmpty === 'list';
        const label = list ? 'New collection' : 'Add quotes';
        createEmpty(host, { title: list ? 'No collections yet' : 'No saved quotes yet', actions: [{ id: 'open', label }] }, {
            className: 'customer-collection-empty',
            onActionClick() {
                const trigger = host.querySelector('button');
                openDialog(list ? openCreate : openPicker, trigger);
            },
        });
    }

    function enableQuoteControls() {
        saved.querySelectorAll('[data-collection-remove]').forEach(button => {
            button.replaceChildren(createIcon('actions.delete', { size: 26, decorative: true }));
            button.disabled = false;
        });
        gripMenus = Array.from(saved.querySelectorAll('[data-collection-grip]'), grip => {
            grip.disabled = false;
            return createDropdown(grip, [
                { id: 'up', label: 'Move up', disabled: !grip.hasAttribute('data-can-move-up') },
                { id: 'down', label: 'Move down', disabled: !grip.hasAttribute('data-can-move-down') },
            ], {
                ariaLabel: 'Reorder quote', placement: 'bottom-start',
                onSelect({ id }) { void moveQuote(grip, id); },
            });
        });
    }

    async function updateSaved(intent, values) {
        if (changing) throw new Error('A saved quote is already being updated. Try again in a moment.');
        changing = true;
        saved.setAttribute('aria-busy', 'true');
        try {
            const result = await request({ intent, values });
            gripMenus.forEach(menu => menu.destroy());
            saved.innerHTML = result.saved_html;
            count.textContent = result.count_label;
            undo.hidden = !result.can_undo;
            enableQuoteControls();
            renderEmpty();
            status.textContent = '';
            toaster.success({
                'add-quote': 'Quote added.', 'remove-quote': 'Quote removed.', 'undo-remove': 'Quote restored.', 'move-quote': 'Quote moved.',
            }[intent]);
            if (result.page !== Number(root.dataset.page)) {
                root.dataset.page = result.page;
                const current = new URL(location.href);
                for (const path of [url, current]) {
                    if (result.page > 1) path.searchParams.set('page', result.page);
                    else path.searchParams.delete('page');
                }
                history.replaceState(history.state, '', current);
            }
        } finally {
            saved.removeAttribute('aria-busy');
            changing = false;
        }
    }

    async function moveQuote(grip, placement, targetId) {
        if (changing) return;
        const quoteId = grip.closest('[data-saved-quote]').dataset.savedQuote;
        const values = { quote_id: quoteId, placement };
        if (targetId !== undefined) values.target_id = targetId;
        try {
            await updateSaved('move-quote', values);
            saved.querySelector('[data-saved-quote="' + quoteId + '"] [data-collection-grip]')?.focus();
        } catch (error) {
            status.textContent = error.message;
            grip.focus({ preventScroll: true });
        }
    }

    function editName() {
        const host = root.querySelector('[data-collection-rename]');
        createInlineText(host, {
            label: 'Collection name', value: title.textContent, required: true, maxLength: 100, actionsPlacement: 'inline',
            async onSave(name) {
                const result = await request({ intent: 'rename', values: { name } });
                title.textContent = result.name;
            },
            onStateChange({ active }) {
                if (active) return;
                const pencil = host.querySelector('.ui-inline-view');
                pencil.replaceChildren(createIcon('actions.edit', { size: 17, decorative: true }));
                pencil.setAttribute('aria-label', 'Rename collection');
                pencil.title = 'Rename collection';
            },
        });
    }

    function openPicker(trigger) {
        const content = el('div', null, 'customer-quote-picker');
        const form = el('form', null, 'customer-quote-picker-search');
        const results = el('ul', null, 'customer-quote-picker-results');
        const searchPrompt = 'Search to find quotes to add.';
        const info = el('p', searchPrompt);
        info.setAttribute('role', 'status');
        let search;
        const field = createSearch({
            placeholder: 'Search by quote, author, or quote ID',
            onChange(value) {
                if (value.trim()) return;
                search?.abort();
                results.replaceChildren();
                info.textContent = searchPrompt;
            },
        });
        field.input.setAttribute('aria-label', 'Search by quote, author, or quote ID');
        field.input.required = true;
        field.input.maxLength = 100;
        field.clearButton.replaceChildren(createIcon('actions.close', { size: 16, decorative: true }));
        field.clearButton.title = 'Clear search';
        field.bind({ on(target, event, listener) {
            if (event !== 'keydown') target.addEventListener(event, listener);
        } });
        const searchButton = el('button', 'Search', 'ui-button');
        searchButton.type = 'submit';
        form.append(field.wrap, searchButton);
        content.append(el('p', title.textContent), form, info, results);

        function showResults(matches) {
            info.textContent = !matches.length ? 'No matching quotes.' : matches.length > 20 ? 'Refine your search to see fewer results.' : '';
            for (const quote of matches.slice(0, 20)) {
                const words = Array.from(quote.exact_text);
                const excerpt = words.slice(0, 180).join('') + (words.length > 180 ? '…' : '');
                const button = el('button', null, 'ui-button customer-quote-toggle');
                button.type = 'button';
                const error = el('p', '', 'form-error');
                error.setAttribute('role', 'alert');
                const row = el('li');
                const description = el('div');
                description.append(el('p', `“${excerpt}”`), el('p', quote.author, 'customer-quote-picker-author'), error);
                let isSaved = Boolean(quote.saved);
                function updateButton() {
                    const label = isSaved ? 'Remove' : 'Add';
                    button.classList.toggle('customer-quote-add', !isSaved);
                    button.classList.toggle('customer-quote-remove', isSaved);
                    button.classList.toggle('ui-button-danger', isSaved);
                    button.replaceChildren();
                    if (!isSaved) button.append(createIcon('actions.add', { size: 17, decorative: true }));
                    button.setAttribute('aria-label', `${label} ${excerpt}${quote.author ? ` by ${quote.author}` : ''}`);
                    button.title = isSaved ? 'Remove quote' : 'Add quote';
                }
                updateButton();
                button.addEventListener('click', async () => {
                    if (changing) return;
                    button.setAttribute('aria-disabled', 'true');
                    searchButton.disabled = true;
                    error.textContent = '';
                    try {
                        await updateSaved(isSaved ? 'remove-quote' : 'add-quote', { quote_id: quote.id });
                        isSaved = !isSaved;
                        updateButton();
                    } catch (failure) {
                        error.textContent = failure.message;
                    } finally {
                        button.removeAttribute('aria-disabled');
                        searchButton.disabled = false;
                    }
                });
                row.append(description, button);
                results.append(row);
            }
        }

        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (changing) return;
            const query = field.input.value.trim();
            search?.abort();
            results.replaceChildren();
            if (!query) {
                info.textContent = 'Enter a quote, author, or quote ID.';
                field.input.focus();
                return;
            }
            const pending = new AbortController();
            search = pending;
            info.textContent = 'Searching…';
            try {
                const { matches } = await request({ query, signal: pending.signal });
                if (!pending.signal.aborted) showResults(matches);
            } catch (error) {
                if (!pending.signal.aborted) info.textContent = error.message;
            }
        });
        const modal = createModal({
            title: 'Add quotes', content, workspaceBridge: false,
            actions: [{ id: 'done', label: 'Done', variant: 'primary' }],
            onClose() {
                search?.abort();
                modal.destroy();
                (trigger.isConnected ? trigger : picker).focus();
            },
        });
        if (modal.open() === false) throw new Error('The quote picker could not open.');
        requestAnimationFrame(() => field.input.focus());
    }

    function openDescription(trigger) {
        const field = el('textarea', null, 'ui-input');
        field.id = 'collection-description-field';
        field.name = 'description';
        field.rows = 5;
        field.maxLength = 500;
        field.value = description.textContent;
        const label = el('label', 'Collection description');
        label.htmlFor = field.id;
        const note = el('p', 'Optional. This description will be visible when the collection is published.');
        const error = el('p', '', 'form-error');
        error.setAttribute('role', 'alert');
        const content = el('div', null, 'customer-collection-dialog');
        content.append(label, field, note, error);
        const modal = createModal({
            title: 'Edit collection description', content, workspaceBridge: false, autoBusy: true, initialFocus: field,
            actions: [
                { id: 'cancel', label: 'Cancel', variant: 'ghost' },
                { id: 'save', label: 'Save', variant: 'primary', async onClick() {
                    error.textContent = '';
                    try {
                        const result = await request({ intent: 'description', values: { description: field.value } });
                        description.textContent = result.description;
                        description.hidden = !result.description;
                        status.textContent = 'Collection description saved.';
                        return true;
                    } catch (failure) {
                        error.textContent = failure.message;
                        return false;
                    }
                } },
            ],
            onClose() {
                modal.destroy();
                trigger.focus({ preventScroll: true });
            },
        });
        if (modal.open() === false) throw new Error('The description editor could not open.');
    }

    function openShare(trigger, visibilityOnly = false) {
        const isPublic = trigger.dataset.visibility === 'public';
        const visibilityLabel = isPublic ? 'Unpublish collection' : 'Publish collection';
        const content = el('div', null, 'customer-collection-dialog');
        const description = el('p', isPublic
            ? (visibilityOnly ? 'Unpublishing makes this collection private, removes it from the directory and public profile, and disables its current public link.'
                : 'This collection is public and appears in the Collections directory. Anyone can view its title, description, cover and public quotes.')
            : 'This collection is private. Publishing adds it to the Collections directory and makes its title, description, cover and public quotes visible to anyone.');
        const message = el('p');
        message.setAttribute('role', 'status');
        const error = el('p', '', 'form-error');
        error.setAttribute('role', 'alert');
        content.append(description);
        const actions = [{ id: 'close', label: visibilityOnly ? 'Cancel' : 'Close', variant: 'ghost', autoFocus: true }];

        if (isPublic && !visibilityOnly) {
            const label = el('label', 'Public link');
            const link = el('input', null, 'ui-input');
            link.readOnly = true;
            link.value = trigger.dataset.publicUrl;
            link.addEventListener('focus', () => link.select());
            label.append(link);
            content.append(label);
            const shareData = { title: title.textContent, url: link.value };
            const canShare = typeof navigator.share === 'function'
                && (typeof navigator.canShare !== 'function' || navigator.canShare(shareData));
            actions.push({ id: 'copy', label: 'Copy link', variant: canShare ? 'ghost' : 'primary', async onClick() {
                error.textContent = '';
                message.textContent = '';
                try {
                    await navigator.clipboard.writeText(link.value);
                    message.textContent = 'Link copied.';
                } catch {
                    link.focus();
                    error.textContent = 'Could not copy automatically. Copy the selected link.';
                }
                return false;
            } });
            if (canShare) {
                actions.push({ id: 'share', label: 'Share', variant: 'primary', async onClick() {
                    error.textContent = '';
                    message.textContent = '';
                    try {
                        await navigator.share(shareData);
                        return true;
                    } catch (failure) {
                        if (failure.name !== 'AbortError') error.textContent = 'Could not share the collection. You can use Copy link.';
                        return false;
                    }
                } });
            }
        }
        const intent = isPublic ? 'revoke' : 'publish';
        actions.splice(1, 0, { id: intent, label: isPublic && !visibilityOnly ? 'Make private' : visibilityLabel,
            variant: isPublic && !visibilityOnly ? 'ghost' : 'primary', async onClick() {
                error.textContent = '';
                try {
                    const result = await request({ intent });
                    trigger.dataset.visibility = result.visibility;
                    trigger.dataset.publicUrl = result.public_url ?? '';
                    visibility.dataset.collectionVisibility = result.visibility;
                    visibility.textContent = result.visibility === 'public' ? 'Published' : 'Unpublished';
                    collectionMenu.update(collectionMenuItems());
                    status.textContent = isPublic ? 'Collection is private. The old link has been revoked.' : 'Collection is now public.';
                    return true;
                } catch (failure) {
                    error.textContent = failure.message;
                    return false;
                }
            } });
        content.append(message, error);
        const modal = createModal({
            title: visibilityOnly ? visibilityLabel : 'Share collection', content, actions, workspaceBridge: false, autoBusy: true,
            onClose() {
                modal.destroy();
                trigger.focus();
                if (!visibilityOnly && !isPublic && trigger.dataset.visibility === 'public') openDialog(openShare, trigger);
            },
        });
        if (modal.open() === false) {
            modal.destroy();
            throw new Error('The share dialog could not open.');
        }
    }

    function openDelete(trigger) {
        const name = title.textContent;
        const content = el('div', null, 'customer-collection-dialog');
        const error = el('p', '', 'form-error');
        error.setAttribute('role', 'alert');
        content.append(el('p', `Permanently delete “${name}”?`),
            el('p', 'This removes the collection and its saved entries and disables any public link. The quotes remain in the library.'), error);
        const modal = createModal({
            title: 'Delete collection', content, workspaceBridge: false, autoBusy: true,
            actions: [
                { id: 'cancel', label: 'Cancel', variant: 'ghost', autoFocus: true },
                { id: 'delete', label: 'Delete collection', variant: 'danger', async onClick() {
                    error.textContent = '';
                    try {
                        const result = await request({ intent: 'delete', values: { confirm_name: name } });
                        location.assign(result.path);
                        return true;
                    } catch (failure) {
                        error.textContent = failure.message;
                        return false;
                    }
                } },
            ],
            onClose() { modal.destroy(); trigger.focus(); },
        });
        if (modal.open() === false) {
            modal.destroy();
            throw new Error('The delete dialog could not open.');
        }
    }

    function confirmRemoveQuote(trigger) {
        const quote = trigger.closest('li').querySelector('.customer-quote-link')?.textContent;
        const content = el('div', null, 'customer-collection-dialog');
        const error = el('p', '', 'form-error');
        error.setAttribute('role', 'alert');
        content.append(el('p', `Remove this quote from “${title.textContent}”?`));
        if (quote) content.append(el('p', quote));
        content.append(el('p', 'The quote will remain in the library.'), error);
        const modal = createModal({
            title: 'Remove quote', content, workspaceBridge: false, autoBusy: true,
            actions: [
                { id: 'cancel', label: 'Cancel', variant: 'ghost', autoFocus: true },
                { id: 'remove', label: 'Remove quote', variant: 'danger', async onClick() {
                    error.textContent = '';
                    try {
                        await updateSaved('remove-quote', { quote_id: trigger.dataset.collectionRemove });
                        return true;
                    } catch (failure) {
                        error.textContent = failure.message;
                        return false;
                    }
                } },
            ],
            onClose() {
                modal.destroy();
                const fallback = undo.hidden ? picker : undo;
                (trigger.isConnected ? trigger : fallback).focus();
            },
        });
        if (modal.open() === false) {
            modal.destroy();
            throw new Error('The remove quote dialog could not open.');
        }
    }

    renderEmpty();
    if (create) {
        create.disabled = false;
        create.addEventListener('click', () => openDialog(openCreate, create));
        return;
    }

    const createDropdown = await uiLoader.get('ui.dropdown');
    const toaster = createToast({ position: 'top-right', max: 2, workspaceBridge: false });
    editName();
    if (location.hash === '#edit-collection') {
        const edit = root.querySelector('[data-collection-rename] .ui-inline-view');
        edit?.click();
    }
    enableQuoteControls();
    bindCollectionOrdering(saved, (grip, placement, target) => moveQuote(grip, placement, target?.dataset.savedQuote));
    picker.disabled = false;
    picker.addEventListener('click', () => openDialog(openPicker, picker));
    if (more) {
        more.append(createIcon('actions.more-horizontal', { size: 20, decorative: true }));
        collectionMenu = createDropdown(more, collectionMenuItems(), {
            ariaLabel: 'Collection actions', placement: 'bottom-end',
            onSelect({ id }) {
                if (id === 'description') openDialog(openDescription, more);
                else if (id === 'cover') void openCover(more).catch(showError);
                else if (id === 'playback') void openPlayback(more).catch(showError);
                else if (id === 'delete') openDialog(openDelete, more);
                else openDialog(trigger => openShare(trigger, id === 'visibility'), more);
            },
        });
        more.hidden = false;
    }
    saved.addEventListener('click', event => {
        const remove = event.target.closest('[data-collection-remove]');
        if (!remove || changing) return;
        openDialog(confirmRemoveQuote, remove);
    });
    undo.addEventListener('click', async () => {
        if (changing) return;
        undo.disabled = true;
        try {
            await updateSaved('undo-remove');
            picker.focus();
        } catch (error) {
            status.textContent = error.message;
        } finally {
            undo.disabled = false;
        }
    });
}
