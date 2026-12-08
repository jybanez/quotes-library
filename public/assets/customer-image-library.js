import { prepareHelpers } from './helpers-ui.js?v=0.21.342-navbar';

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

export function imagePickerFields(label) {
    return `
        <div class="quote-image-thumbnails" data-image-options></div>
        <input type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple hidden>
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
            if (file.size > 16_000_000) return Promise.reject(new Error('Choose an image up to 16 MB.'));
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

async function confirmRemoval(title) {
    const loader = await prepareHelpers('ui.action.modal');
    const createModal = await loader.get('ui.action.modal');
    const message = document.createElement('p');
    message.className = 'quote-image-delete-message';
    message.textContent = `Delete “${title}” from your account?`;
    return new Promise((resolve, reject) => {
        let confirmed = false;
        const modal = createModal({
            title: 'Delete saved image',
            content: message, size: 'sm', className: 'quote-image-delete-confirmation',
            draggable: false, workspaceBridge: false,
            actions: [
                { id: 'cancel', label: 'Cancel', autoFocus: true },
                { id: 'delete', label: 'Delete image', variant: 'danger', onClick: () => { confirmed = true; } },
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
    let selected;
    let selection = 0;

    function select(button, image, id = null, option = null) {
        selected?.setAttribute('aria-pressed', 'false');
        selected = button;
        button.setAttribute('aria-pressed', 'true');
        onSelect(image, id, option);
    }

    async function choose(button, url, version, id, option) {
        if (!url || !loadFullImage) {
            if (!library.signal.aborted) select(button, null, id, option);
            return;
        }
        try {
            const image = await loadImage(url);
            if (!library.signal.aborted && version === selection && gallery.contains(button)) select(button, image, id, option);
        } catch {
            if (!library.signal.aborted && version === selection) status.textContent = 'That image could not be opened.';
        }
    }

    function addTile(title, preview, full, id, placeholder, option) {
        const tile = document.createElement('div');
        tile.className = 'quote-image-tile';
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
        } else {
            thumbnail.textContent = title;
        }
        if (onSelect) {
            thumbnail.type = 'button';
            thumbnail.setAttribute('aria-label', title);
            thumbnail.setAttribute('aria-pressed', 'false');
            thumbnail.addEventListener('click', () => {
                status.textContent = '';
                void choose(thumbnail, full, ++selection, id, option);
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
                if (!await confirmRemoval(title) || library.signal.aborted) return;
                await library.remove(id);
                if (library.signal.aborted) return;
                const neighbor = tile.nextElementSibling ?? tile.previousElementSibling;
                tile.remove();
                tiles.delete(id);
                if (selected === thumbnail) select(defaultButtons[0], defaultImage, null, 0);
                updateEmpty();
                const focus = neighbor?.querySelector('button') ?? (upload.disabled ? fieldset : upload);
                focus.focus({ preventScroll: true });
                notifyImageChange('Image deleted.');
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
            tiles.set(id, addTile(asset.name, imageUrl('file', { id, thumbnail: 1 }), imageUrl('file', { id }), id, placeholder));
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
                await choose(first.thumbnail, imageUrl('file', { id: first.id }), version, first.id);
            }
            if (library.signal.aborted) return;
            if (errors.length) status.textContent = errors.join(' ');
            else if (!status.textContent) updateEmpty();
            if (uploaded) notifyImageChange(uploaded === 1 ? 'Image uploaded.' : `${uploaded} images uploaded.`);
        } finally {
            placeholders.forEach(placeholder => placeholder.remove());
            gallery.removeAttribute('aria-busy');
            upload.disabled = false;
        }
    }

    return { uploadFiles };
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
