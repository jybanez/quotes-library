import { prepareHelpers } from './helpers-ui.js?v=0.21.349-navbar';

let imageToaster;

function notifyImageChange(message) {
    imageToaster ??= prepareHelpers('ui.toast')
        .then(loader => loader.get('ui.toast'))
        .then(createToast => createToast({ position: 'bottom-right', max: 2, workspaceBridge: false }));
    void imageToaster.then(toast => toast.success(message)).catch(error => {
        imageToaster = undefined;
        console.warn('The saved image confirmation could not be shown.', error);
    });
}

function imageUrl(action, params) {
    return '/?' + new URLSearchParams({ action: 'customer-image-' + action, ...params });
}

export function customerImageUrl(id) {
    return imageUrl('file', { id });
}

async function request(action, params, options = {}) {
    const headers = { Accept: 'application/json', ...options.headers };
    if (options.method) headers['X-CSRF-Token'] = document.querySelector('meta[name="csrf-token"]').content;
    const response = await fetch(imageUrl(action, params), { ...options, headers, cache: 'no-store' });
    if (!response.ok) {
        const result = await response.json().catch(() => ({}));
        throw new Error(result.error || 'The saved images request failed.');
    }
    return response.json();
}

export function loadImage(url) {
    const image = new Image();
    image.src = url;
    return image.decode().then(() => image);
}

export function releaseVideo(video) {
    video.pause();
    video.removeAttribute('src');
    video.load();
}

export async function readMediaDuration(media, signal, url) {
    const done = new AbortController();
    const wait = AbortSignal.any([signal, done.signal, AbortSignal.timeout(20000)]);
    const valid = value => Number.isFinite(value) && value > 0;
    try {
        return await new Promise((resolve, reject) => {
            wait.throwIfAborted();
            const onMetadata = () => {
                if (valid(media.duration)) {
                    resolve(media.duration);
                    return;
                }
                // Some WebM files omit duration. Seeking past the last frame lets the browser find it.
                const endProbe = Number.MAX_SAFE_INTEGER;
                media.addEventListener('seeked', () => {
                    if (valid(media.duration)) resolve(media.duration);
                    else if (valid(media.currentTime) && media.currentTime < endProbe) resolve(media.currentTime);
                    else reject(new Error('The media duration is unavailable.'));
                }, { once: true, signal: wait });
                try {
                    media.currentTime = endProbe;
                } catch (error) {
                    reject(error);
                }
            };
            media.addEventListener('durationchange', () => {
                if (valid(media.duration)) resolve(media.duration);
            }, { signal: wait });
            media.addEventListener('error', reject, { once: true, signal: wait });
            wait.addEventListener('abort', () => reject(wait.reason), { once: true });
            if (media.readyState >= HTMLMediaElement.HAVE_METADATA) onMetadata();
            else media.addEventListener('loadedmetadata', onMetadata, { once: true, signal: wait });
            if (url) media.src = url;
        });
    } finally {
        done.abort();
    }
}

function formatVideoDuration(duration) {
    const seconds = Math.round(duration);
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor(seconds / 60) % 60;
    const time = minutes + ':' + String(seconds % 60).padStart(2, '0');
    return hours ? hours + ':' + time.padStart(5, '0') : time;
}

async function loadVideo(url, signal) {
    const video = document.createElement('video');
    video.muted = video.loop = video.playsInline = true;
    video.preload = 'auto';
    const timeout = AbortSignal.any([signal, AbortSignal.timeout(15000)]);
    try {
        await new Promise((resolve, reject) => {
            timeout.throwIfAborted();
            video.addEventListener('loadeddata', resolve, { once: true, signal: timeout });
            video.addEventListener('error', reject, { once: true, signal: timeout });
            timeout.addEventListener('abort', reject, { once: true });
            video.src = url;
        });
        if (!video.videoWidth || !video.videoHeight) throw new Error('This file has no video track.');
        return video;
    } catch (error) {
        releaseVideo(video);
        throw error;
    }
}

async function showVideoThumbnail(button, url, signal) {
    let video;
    try {
        video = await loadVideo(url, signal);
        if (signal.aborted || !button.isConnected) return;
        const canvas = document.createElement('canvas');
        canvas.width = 240;
        canvas.height = 180;
        canvas.setAttribute('aria-hidden', 'true');
        const context = canvas.getContext('2d');
        if (!context) return;
        const scale = Math.max(canvas.width / video.videoWidth, canvas.height / video.videoHeight);
        const width = video.videoWidth * scale;
        const height = video.videoHeight * scale;
        context.drawImage(video, (canvas.width - width) / 2, (canvas.height - height) / 2, width, height);
        button.prepend(canvas);
        button.classList.add('quote-image-video-preview');
        const duration = await readMediaDuration(video, signal);
        if (signal.aborted || !button.isConnected) return;
        const label = document.createElement('span');
        label.className = 'quote-image-video-label';
        label.textContent = formatVideoDuration(duration);
        label.setAttribute('aria-hidden', 'true');
        button.setAttribute('aria-description', 'Duration ' + label.textContent);
        button.append(label);
    } catch {
        // Keep the thumbnail or filename available when preview data cannot be loaded.
    } finally {
        if (video) releaseVideo(video);
    }
}

export function imagePickerFields(label, kind = 'image') {
    const accept = kind === 'video' ? '.mp4,.webm,.mov,video/mp4,video/webm,video/quicktime' : '.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp';
    return `
        <div class="quote-image-thumbnails" data-image-options></div>
        <input type="file" accept="${accept}" multiple hidden>
        <button type="button" class="ui-button" data-add-images>${label}</button>
        <p role="status" data-image-status></p>`;
}

export async function openImageLibrary(signal) {
    const initial = await request('list', {}, { signal });
    let pending = Promise.resolve();
    let storageLabel;

    function updateStorage(storage) {
        const units = new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 });
        const { usedBytes, limitBytes } = storage;
        const scale = usedBytes >= 1_000_000_000 ? 1_000_000_000 : usedBytes >= 1_000_000 ? 1_000_000 : usedBytes >= 1000 ? 1000 : 1;
        const unit = { 1: 'B', 1000: 'KB', 1000000: 'MB', 1000000000: 'GB' }[scale];
        storageLabel.textContent = limitBytes || usedBytes
            ? `${units.format(usedBytes / scale)} ${unit} used of ${units.format(limitBytes / 1_000_000_000)} GB`
            : 'Saving images requires Plus or Pro.';
    }

    function change(action, params, options) {
        const next = pending.then(async () => {
            const result = await request(action, params, { ...options, signal });
            if (storageLabel) updateStorage(result.storage);
            return result;
        });
        pending = next.catch(() => {});
        return next;
    }

    return {
        signal,
        ...initial,
        mountUsage(label) {
            storageLabel = label;
            updateStorage(initial.storage);
        },
        add(kind, file) {
            const video = kind === 'video';
            const maxMB = video ? 32 : 16;
            if (file.size > maxMB * 1_000_000) return Promise.reject(new Error(`Choose ${video ? 'a video' : 'an image'} up to ${maxMB} MB.`));
            return change('add', { kind }, {
                method: 'PUT', body: file,
                headers: { 'Content-Type': 'application/octet-stream', 'X-Image-Name': encodeURIComponent(file.name) },
            });
        },
        remove(id) {
            return change('delete', {}, { method: 'POST', body: new URLSearchParams({ id }) });
        },
    };
}

async function confirmRemoval(title, video) {
    const loader = await prepareHelpers('ui.action.modal');
    const createModal = await loader.get('ui.action.modal');
    const message = document.createElement('p');
    message.className = 'quote-image-delete-message';
    message.textContent = `Delete “${title}” from your account?`;
    return new Promise((resolve, reject) => {
        let confirmed = false;
        const modal = createModal({
            title: video ? 'Delete saved video' : 'Delete saved image',
            content: message, size: 'sm', className: 'quote-image-delete-confirmation',
            draggable: false, workspaceBridge: false,
            actions: [
                { id: 'cancel', label: 'Cancel', autoFocus: true },
                { id: 'delete', label: video ? 'Delete video' : 'Delete image', variant: 'danger', onClick: () => { confirmed = true; } },
            ],
            onClose() {
                modal.destroy();
                resolve(confirmed);
            },
        });
        if (!modal.open()) {
            modal.destroy();
            reject(new Error('The confirmation could not open.'));
        }
    });
}

export function mountImagePicker(fieldset, library, kind, options = [], defaultImage = null, onSelect = null,
    { selectedId = null, selectedOption = 0, allowMissingSelection = false, allowDeletion = true, loadFullImage = true } = {}) {
    const gallery = fieldset.querySelector('[data-image-options]');
    const picker = fieldset.querySelector('input[type=file]');
    const upload = fieldset.querySelector('[data-add-images]');
    const status = fieldset.querySelector('[data-image-status]');
    const tiles = new Map();
    const videoPicker = kind === 'video';
    const videoPreviews = new WeakMap();
    const previewObserver = videoPicker ? new IntersectionObserver(entries => {
        for (const { target, isIntersecting } of entries) {
            if (!isIntersecting || !target.isConnected) continue;
            previewObserver.unobserve(target);
            void showVideoThumbnail(target, videoPreviews.get(target), library.signal);
        }
    }) : null;
    if (previewObserver) library.signal.addEventListener('abort', () => previewObserver.disconnect(), { once: true });
    let selected;
    let selection = 0;

    function showSelected(button) {
        selected?.setAttribute('aria-pressed', 'false');
        selected = button;
        selected?.setAttribute('aria-pressed', 'true');
    }

    function select(button, media, id = null, option = null) {
        showSelected(button);
        onSelect(media, id, option);
    }

    async function choose(button, url, version, id, option, video = false) {
        if (!url || !loadFullImage) {
            if (!library.signal.aborted) select(button, null, id, option);
            return;
        }
        try {
            const media = video ? await loadVideo(url, library.signal) : await loadImage(url);
            if (!library.signal.aborted && version === selection && gallery.contains(button)) select(button, media, id, option);
            else if (video) releaseVideo(media);
        } catch {
            if (!library.signal.aborted && version === selection) status.textContent = video ? 'That video could not be opened.' : 'That image could not be opened.';
        }
    }

    function addTile(title, preview, full, id, placeholder, option, video = false) {
        const tile = document.createElement('div');
        tile.className = 'quote-image-tile';
        tile.toggleAttribute('data-background-video', video);
        const thumbnail = document.createElement(onSelect ? 'button' : 'div');
        thumbnail.className = 'quote-image-thumbnail';
        thumbnail.title = title;
        tile.append(thumbnail);
        if (preview) {
            const image = document.createElement('img');
            if (id !== undefined) image.loading = 'lazy';
            image.src = preview;
            image.alt = onSelect ? '' : title;
            thumbnail.append(image);
        } else if (video) {
            const filename = document.createElement('span');
            filename.className = 'quote-image-video-filename';
            filename.textContent = title;
            thumbnail.append(filename);
            videoPreviews.set(thumbnail, full);
            previewObserver.observe(thumbnail);
        } else {
            thumbnail.textContent = title;
        }
        if (onSelect) {
            thumbnail.type = 'button';
            thumbnail.setAttribute('aria-label', title);
            thumbnail.setAttribute('aria-pressed', 'false');
            thumbnail.addEventListener('click', () => {
                status.textContent = '';
                void choose(thumbnail, id === undefined ? options[option][0] : full, ++selection, id, option, video);
            });
        }
        if (placeholder) placeholder.replaceWith(tile);
        else gallery.append(tile);
        if (id === undefined || !allowDeletion) return thumbnail;

        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'quote-image-remove';
        remove.textContent = '×';
        remove.title = 'Delete ' + title;
        remove.setAttribute('aria-label', remove.title);
        tile.append(remove);
        remove.addEventListener('click', async () => {
            remove.disabled = true;
            status.textContent = '';
            try {
                if (!await confirmRemoval(title, video) || library.signal.aborted) return;
                await library.remove(id);
                if (library.signal.aborted) return;
                const neighbor = tile.nextElementSibling ?? tile.previousElementSibling;
                previewObserver?.unobserve(thumbnail);
                tile.remove();
                tiles.delete(id);
                if (selected === thumbnail) {
                    select(defaultButtons[0], defaultImage, null, 0);
                }
                updateEmpty();
                const focus = neighbor?.querySelector('button') ?? (upload.disabled ? fieldset : upload);
                focus.focus({ preventScroll: true });
                notifyImageChange(video ? 'Video deleted.' : 'Image deleted.');
            } catch (error) {
                if (!library.signal.aborted) status.textContent = error.message;
            } finally {
                remove.disabled = false;
                if (tile.contains(remove) && tile.isConnected) remove.focus({ preventScroll: true });
            }
        });
        return thumbnail;
    }

    function addAsset(asset, placeholder) {
        const id = String(asset.id);
        if (!tiles.has(id)) {
            const video = asset.kind === 'video';
            const url = customerImageUrl(id);
            tiles.set(id, addTile(asset.name, video ? null : imageUrl('file', { id, thumbnail: 1 }), url, id, placeholder, null, video));
        }
        return tiles.get(id);
    }

    function updateEmpty() {
        if (!onSelect) status.textContent = gallery.childElementCount ? '' : 'No saved images.';
    }

    const defaultButtons = options.map(([url, name], index) => addTile(name, url, url, undefined, undefined, index));
    library.images.filter(asset => asset.kind === kind).forEach(asset => addAsset(asset));
    selected = tiles.get(String(selectedId));
    if (!selected && (selectedId === null || !allowMissingSelection)) selected = defaultButtons[selectedOption];
    selected?.setAttribute('aria-pressed', 'true');
    updateEmpty();
    upload.disabled = library.storage.limitBytes === 0;
    upload.addEventListener('click', () => picker.click());
    picker.addEventListener('change', () => {
        const files = Array.from(picker.files);
        picker.value = '';
        void uploadFiles(files);
    });

    async function uploadFiles(files) {
        if (!files.length) return;
        upload.disabled = true;
        status.textContent = '';
        gallery.setAttribute('aria-busy', 'true');
        const placeholders = files.map(file => {
            const placeholder = document.createElement('div');
            placeholder.className = 'quote-image-thumbnail quote-image-upload-placeholder';
            placeholder.setAttribute('role', 'img');
            placeholder.setAttribute('aria-label', 'Uploading ' + file.name);
            return placeholder;
        });
        gallery.append(...placeholders);
        const version = ++selection;
        const errors = [];
        let first;
        let uploaded = 0;
        try {
            for (const [index, file] of files.entries()) {
                if (library.signal.aborted) return;
                try {
                    const { image, created } = await library.add(kind, file);
                    if (library.signal.aborted) return;
                    const thumbnail = addAsset(image, placeholders[index]);
                    first ??= { thumbnail, id: image.id };
                    if (created) uploaded += 1;
                } catch (error) {
                    errors.push(`${file.name} — ${error.message}`);
                } finally {
                    placeholders[index].remove();
                }
            }
            if (library.signal.aborted) return;
            if (first && onSelect && version === selection) {
                await choose(first.thumbnail, customerImageUrl(first.id), version, first.id, null, videoPicker);
            }
            if (library.signal.aborted) return;
            if (errors.length) status.textContent = errors.join(' ');
            else if (!status.textContent) updateEmpty();
            if (uploaded && videoPicker) {
                notifyImageChange(uploaded === 1 ? 'Video saved to Media Storage.' : 'Videos saved to Media Storage.');
            } else if (uploaded) {
                notifyImageChange(uploaded === 1 ? 'Image uploaded.' : `${uploaded} images uploaded.`);
            }
        } finally {
            placeholders.forEach(placeholder => placeholder.remove());
            gallery.removeAttribute('aria-busy');
            upload.disabled = false;
        }
    }

    return {
        uploadFiles,
        async selectSaved(id) {
            const button = tiles.get(String(id));
            if (button) await choose(button, customerImageUrl(id), ++selection, id, null, videoPicker);
        },
        setDefaultImage(url, image) {
            options[0][0] = url;
            defaultImage = image;
            const button = defaultButtons[0];
            button.querySelector('img').src = url;
            return selected === button;
        },
    };
}

export async function openSavedImages() {
    const controller = new AbortController();
    try {
        const [library, loader] = await Promise.all([openImageLibrary(controller.signal), prepareHelpers('ui.action.modal')]);
        const createModal = await loader.get('ui.action.modal');
        const content = document.createElement('div');
        content.className = 'quote-image-library';
        content.innerHTML = `
            <p data-image-storage role="status"></p>
            <fieldset tabindex="-1"><legend>Backgrounds</legend>${imagePickerFields('Upload backgrounds')}</fieldset>
            <fieldset class="quote-image-icon-options" tabindex="-1"><legend>Brand icons</legend>${imagePickerFields('Upload icons')}</fieldset>`;
        library.mountUsage(content.querySelector('[data-image-storage]'));
        const [backgrounds, icons] = content.querySelectorAll('fieldset');
        mountImagePicker(backgrounds, library, 'background');
        mountImagePicker(icons, library, 'icon');
        await new Promise((resolve, reject) => {
            const modal = createModal({
                title: 'Saved images', content, workspaceBridge: false, size: 'md',
                actions: [{ id: 'close', label: 'Close', autoFocus: true }],
                onClose() {
                    modal.destroy();
                    resolve();
                },
            });
            if (!modal.open()) {
                modal.destroy();
                reject(new Error('Saved images could not open.'));
            }
        });
    } finally {
        controller.abort();
    }
}
