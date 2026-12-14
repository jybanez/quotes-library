const sizeFormatter = new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 });

function fileSize(bytes) {
    for (const [unit, scale] of [['GB', 1e9], ['MB', 1e6], ['KB', 1e3]]) {
        if (bytes >= scale) return sizeFormatter.format(bytes / scale) + ' ' + unit;
    }
    return sizeFormatter.format(bytes) + ' B';
}

function fileUrl(kind, id) {
    return '/?' + new URLSearchParams({ action: 'customer-' + kind + '-file', id });
}

async function openVisualMedia(file, trigger, uiLoader) {
    const createMediaViewer = await uiLoader.get('ui.media.viewer');
    const host = document.createElement('div');
    document.body.append(host);
    const viewer = createMediaViewer(host, {
        items: [{ type: file.kind === 'video' ? 'video' : 'image', src: fileUrl('image', file.id), title: file.name }],
        showCounter: false,
        showPrevNext: false,
        onClose() {
            viewer.destroy();
            host.remove();
            trigger.focus({ preventScroll: true });
        },
    });
    viewer.open();
}

async function openAudio(file, trigger, uiLoader) {
    const [createModal, createAudioPlayer] = await Promise.all([
        uiLoader.get('ui.action.modal'), uiLoader.get('ui.audio.player'),
    ]);
    const content = document.createElement('div');
    const controls = document.createElement('div');
    const status = document.createElement('p');
    status.setAttribute('role', 'status');
    content.append(controls, status);

    const audio = new Audio(fileUrl('music', file.id));
    audio.preload = 'metadata';
    const player = createAudioPlayer(controls, {}, {
        onTogglePlay(play) {
            if (play) void audio.play().catch(() => { status.textContent = 'The track could not play.'; });
            else audio.pause();
        },
        onSeek(ms) { audio.currentTime = ms / 1000; },
    });
    const events = new AbortController();
    const update = () => player.update({
        durationMs: Number.isFinite(audio.duration) ? audio.duration * 1000 : 0,
        currentMs: audio.currentTime * 1000,
        isPlaying: !audio.paused && !audio.ended,
    });
    for (const event of ['durationchange', 'timeupdate', 'play', 'pause', 'ended']) {
        audio.addEventListener(event, update, { signal: events.signal });
    }
    audio.addEventListener('error', () => { status.textContent = 'The track could not be loaded.'; }, { signal: events.signal });
    function close() {
        events.abort();
        audio.pause();
        audio.removeAttribute('src');
        audio.load();
        player.destroy();
        modal.destroy();
        trigger.focus({ preventScroll: true });
    }
    const modal = createModal({
        title: file.name, content, size: 'sm', draggable: false, workspaceBridge: false, onClose: close,
        actions: [{ id: 'close', label: 'Close', variant: 'ghost' }],
    });
    if (!modal.open()) {
        close();
        throw new Error('The audio viewer could not be opened.');
    }
}

async function confirmFileDeletion(file, uiLoader, remove) {
    const createModal = await uiLoader.get('ui.form.modal');
    return new Promise((resolve, reject) => {
        let deleted = false;
        const modal = createModal({
            title: 'Delete stored file?',
            rows: [[{ type: 'text', content: 'Delete “' + file.name + '” from your account?' }]],
            size: 'sm', workspaceBridge: false, submitLabel: 'Delete file', submitVariant: 'danger',
            async onSubmit(values, context) {
                try {
                    await remove();
                    deleted = true;
                    return true;
                } catch (error) {
                    context.setFormError(error.message || 'The file could not be deleted.');
                    return false;
                }
            },
            onClose() {
                modal.destroy();
                resolve(deleted);
            },
        });
        if (!modal.open()) {
            modal.destroy();
            reject(new Error('The file deletion confirmation could not open.'));
        }
    });
}

export async function mountMediaStorage(layout, { request, uiLoader }) {
    const summary = layout.querySelector('[data-media-summary]');
    const files = layout.querySelector('[data-media-files]');
    const feedback = files.querySelector('[data-media-feedback]');
    const filters = [...summary.querySelectorAll('[data-media-filter]')];
    const more = files.querySelector('[data-media-more]');
    const retry = files.querySelector('[data-media-retry]');
    let opening = false;
    let deleting = false;
    try {
        const [createSplitter, createGrid, createDropdown, { createIcon }] = await Promise.all([
            uiLoader.get('ui.splitter'), uiLoader.get('ui.grid'), uiLoader.get('ui.dropdown'), uiLoader.get('ui.icons'),
        ]);
        createSplitter(layout, {
            paneA: summary, paneB: files, chrome: false, panePadding: 4,
            initialRatio: .32, minRatio: .23, maxRatio: .56,
        });
        for (const [pane, label] of [[summary, 'Storage summary'], [files, 'Stored files']]) {
            pane.parentElement.tabIndex = 0;
            pane.parentElement.setAttribute('role', 'region');
            pane.parentElement.setAttribute('aria-label', label);
        }
        let kind = '';
        let query = { search: '', sortBy: 'name', sortDir: 'asc' };
        let rows = [];
        let next = null;
        let revision = 0;
        let loading = false;
        let activeMenu;
        let menuTrigger;
        function clearMenu() {
            activeMenu?.destroy();
            activeMenu = undefined;
            menuTrigger = undefined;
        }
        async function refreshStorage() {
            const storage = await request('customer-media-storage');
            for (const label of summary.querySelectorAll('[data-media-value]')) {
                label.textContent = storage.labels[label.dataset.mediaValue];
            }
            const progress = summary.querySelector('progress');
            if (progress) progress.value = Math.min(storage.usedBytes, storage.limitBytes);
        }
        async function deleteFile(row, button) {
            if (deleting) return;
            deleting = true;
            try {
                const action = { music: 'customer-music-edit', font: 'customer-font-delete' }[row.kind] ?? 'customer-image-delete';
                const deleted = await confirmFileDeletion(row, uiLoader, () => request(
                    action,
                    { body: new URLSearchParams({ id: row.id, ...(row.kind === 'music' ? { operation: 'remove' } : {}) }) },
                ));
                if (deleted) {
                    await refreshFiles();
                    await refreshStorage();
                    files.parentElement.focus({ preventScroll: true });
                } else if (button.isConnected) {
                    button.focus({ preventScroll: true });
                }
            } catch (error) {
                feedback.textContent = error.message || 'The file list could not be refreshed.';
            } finally {
                deleting = false;
            }
        }
        const observer = new IntersectionObserver(entries => {
            if (next && entries.some(entry => entry.isIntersecting)) void loadFiles();
        });
        const grid = createGrid(files.querySelector('[data-media-grid]'), [], {
            mode: 'remote', enableSearch: true, enableSort: true, enablePagination: false,
            chrome: false, enableColumnResize: true,
            sortBy: query.sortBy, sortDir: query.sortDir,
            rowKey: 'key', searchPlaceholder: 'Search files', emptyText: 'No files found.',
            onQueryChange(newQuery) {
                query = newQuery;
                void refreshFiles();
            },
            columns: [
                { key: 'name', label: 'Name', sortable: true, width: '300px', renderCell({ row }) {
                    if (row.kind === 'font') return document.createTextNode(row.name);
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'ui-button ui-button-borderless customer-media-file-name';
                    button.textContent = row.name;
                    button.addEventListener('click', async () => {
                        if (opening) return;
                        opening = true;
                        feedback.textContent = '';
                        try {
                            await (row.kind === 'music' ? openAudio : openVisualMedia)(row, button, uiLoader);
                        } catch (error) {
                            feedback.textContent = error.message || 'The file preview could not be opened.';
                        } finally {
                            opening = false;
                        }
                    });
                    return button;
                } },
                { key: 'type', label: 'Type', sortable: true, width: '145px' },
                { key: 'bytes', label: 'Size', sortable: true, width: '90px', renderCell: ({ row }) => fileSize(row.bytes) },
                { key: 'actions', label: 'Actions', sortable: false, width: '88px', renderCell({ row }) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'ui-button ui-button-borderless ui-button-icon';
                    button.setAttribute('aria-label', 'Actions for ' + row.name);
                    button.setAttribute('aria-haspopup', 'menu');
                    button.append(createIcon('actions.more-horizontal', { size: 20, decorative: true }));
                    button.addEventListener('click', () => {
                        if (menuTrigger === button) return;
                        clearMenu();
                        menuTrigger = button;
                        activeMenu = createDropdown(button, [
                            { id: 'download', label: 'Download' },
                            { id: 'delete', label: 'Delete', danger: true },
                        ], {
                            ariaLabel: 'File actions', placement: 'bottom-end',
                            onSelect({ id }) {
                                if (id === 'delete') {
                                    void deleteFile(row, button);
                                    return;
                                }
                                const link = document.createElement('a');
                                link.href = fileUrl(['music', 'font'].includes(row.kind) ? row.kind : 'image', row.id);
                                link.download = row.name;
                                link.click();
                            },
                        });
                        activeMenu.open();
                    });
                    return button;
                } },
            ],
        });
        async function loadFiles() {
            if (loading) return;
            const current = revision;
            loading = true;
            observer.disconnect();
            retry.hidden = true;
            feedback.textContent = next ? 'Loading more files…' : 'Loading stored files…';
            try {
                const batch = await request('customer-media-files', { params: {
                    kind, search: query.search, sort: query.sortBy, direction: query.sortDir, after: next,
                } });
                if (current !== revision) return;
                rows = rows.concat(batch.files.map(file => ({ ...file, key: file.kind + '-' + file.id })));
                next = batch.next;
                clearMenu();
                grid.update(rows);
                feedback.textContent = '';
                if (next) observer.observe(more);
            } catch (error) {
                if (current !== revision) return;
                feedback.textContent = error.message || 'Stored files could not be loaded.';
                retry.hidden = false;
            } finally {
                if (current === revision) loading = false;
            }
        }
        function refreshFiles() {
            revision += 1;
            loading = false;
            rows = [];
            next = null;
            clearMenu();
            grid.update(rows);
            files.parentElement.scrollTop = 0;
            return loadFiles();
        }
        for (const filter of filters) {
            filter.addEventListener('click', () => {
                if (filter.dataset.mediaFilter === kind) return;
                kind = filter.dataset.mediaFilter;
                for (const item of filters) item.setAttribute('aria-pressed', String(item === filter));
                void refreshFiles();
            });
        }
        retry.addEventListener('click', () => { void loadFiles(); });
        await refreshFiles();
    } catch (error) {
        feedback.textContent = error.message || 'Stored files could not be loaded.';
    }
}
