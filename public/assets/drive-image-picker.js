import { el } from './office-form.js';

function driveIcon() {
    const namespace = 'http://www.w3.org/2000/svg';
    const icon = document.createElementNS(namespace, 'svg');
    icon.setAttribute('viewBox', '0 0 24 24');
    icon.setAttribute('width', '18');
    icon.setAttribute('height', '18');
    icon.setAttribute('aria-hidden', 'true');
    for (const [color, points] of [
        ['#0f9d58', '8,2 12,9 4,23 0,16'],
        ['#f4b400', '8,2 16,2 24,16 16,16'],
        ['#4285f4', '8,16 24,16 20,23 4,23'],
    ]) {
        const shape = document.createElementNS(namespace, 'polygon');
        shape.setAttribute('fill', color);
        shape.setAttribute('points', points);
        icon.append(shape);
    }
    return icon;
}

export function imageSourceButtons(fields, createIcon, label, { above = false, toolbarHost } = {}) {
    const upload = fields.querySelector('[data-add-images]');
    const toolbar = el('div', null, 'image-source-toolbar');
    upload.classList.add('image-source-button');
    upload.setAttribute('aria-label', 'Upload ' + label);
    upload.prepend(createIcon('data.upload', { size: 18, decorative: true }));
    if (toolbarHost) toolbarHost.append(toolbar);
    else if (above) fields.querySelector('[data-image-options]').before(toolbar);
    else upload.before(toolbar);
    toolbar.append(upload);
    return { upload, status: fields.querySelector('[data-image-status]'), label };
}

export function mountDriveImagePicker(content, gallery, library, enabled, sources, backLabel) {
    if (!enabled || !library.storage.limitBytes || typeof BroadcastChannel !== 'function'
        || typeof crypto.randomUUID !== 'function') return () => false;

    const chooser = el('div', null, 'image-drive-chooser');
    const back = el('button', backLabel, 'ui-button');
    back.type = 'button';
    chooser.hidden = true;
    chooser.append(back);
    content.append(chooser);

    let attempt;
    let active;

    function showGallery(source) {
        chooser.hidden = true;
        gallery.hidden = false;
        source.drive.focus({ preventScroll: true });
    }

    function prepare(kind = 'image') {
        if (attempt?.kind === kind) return attempt;
        attempt?.close();
        const id = crypto.randomUUID();
        const music = kind === 'music';
        const channel = new BroadcastChannel((music ? 'quotes-drive-music-' : 'quotes-drive-image-') + id);
        const frame = el('iframe', null, 'image-drive-frame');
        frame.title = 'Google Drive media picker';
        const current = { frame, kind, ready: false, close, begin };
        attempt = current;
        let deadline;

        function close() {
            clearTimeout(deadline);
            channel.close();
            frame.remove();
            attempt = undefined;
        }

        function finish(error) {
            const source = active;
            close();
            if (!source) return;
            active = undefined;
            source.upload.disabled = false;
            source.drive.removeAttribute('aria-disabled');
            source.status.textContent = error || '';
            showGallery(source);
        }

        function begin() {
            clearTimeout(deadline);
            deadline = setTimeout(() => finish('Google Drive import timed out. Try again.'), current.ready ? 600_000 : 20_000);
        }

        channel.addEventListener('message', async ({ data }) => {
            if (attempt !== current || library.signal.aborted) return;
            if (data?.type === 'ready') {
                current.ready = true;
                if (active) {
                    begin();
                    if (document.activeElement === back) frame.contentDocument?.getElementById('pick')?.focus();
                }
                return;
            }
            if (data?.type === 'cancel') {
                finish(data.error);
                return;
            }
            if (!active) return;
            const source = active;
            if (data?.type === 'selected' && !chooser.hidden) {
                showGallery(source);
                const filename = typeof data.name === 'string' ? data.name.trim().slice(0, 255) : '';
                source.status.textContent = filename ? 'Downloading ' + filename + ' from Google Drive…' : 'Downloading from Google Drive…';
                return;
            }
            if (data?.type !== (music ? 'save-mp3' : 'save-image') || !chooser.hidden || !(data.file instanceof File)) return;
            close();
            try {
                await (source.uploadFiles ?? source.imagePicker.uploadFiles)([data.file], kind === 'background');
            } finally {
                active = undefined;
                if (!library.signal.aborted) source.drive.removeAttribute('aria-disabled');
            }
        });
        frame.src = '/drive-music-import/?kind=' + kind + '#' + id;
        chooser.append(frame);
        return current;
    }

    back.addEventListener('click', () => {
        const source = active;
        attempt?.close();
        active = undefined;
        source.upload.disabled = false;
        source.drive.removeAttribute('aria-disabled');
        showGallery(source);
        prepare();
    });

    for (const source of sources) {
        const drive = el('button', 'Drive', 'ui-button image-source-button');
        drive.type = 'button';
        drive.setAttribute('aria-label', 'Import ' + source.label + ' from Google Drive');
        drive.prepend(driveIcon());
        source.upload.after(drive);
        source.drive = drive;
        drive.addEventListener('click', () => {
            if (active || source.upload.disabled) return;
            const current = prepare(source.driveKind?.() ?? 'image');
            active = source;
            source.upload.disabled = true;
            drive.setAttribute('aria-disabled', 'true');
            gallery.hidden = true;
            chooser.hidden = false;
            back.focus();
            current.begin();
            const pick = current.frame.contentDocument?.getElementById('pick');
            if (current.ready && pick && !pick.disabled) pick.click();
        });
    }
    library.signal.addEventListener('abort', () => attempt?.close(), { once: true });
    prepare();
    return () => Boolean(active);
}
