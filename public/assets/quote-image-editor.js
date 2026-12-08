import { lockedFeatureUpgrade, upgradeModalOptions } from './locked-feature-upgrade.js?v=2';
import { prepareHelpers } from './helpers-ui.js?v=0.21.342-navbar';
import { quoteImageRegions, renderQuoteImage } from './quote-image-canvas.js?v=7';
import { openGoogleFontBrowser } from './quote-google-fonts.js?v=7';
import { quotationIcon } from './quotation-brand.js?v=835.3';

import { imagePickerFields, loadImage, mountImagePicker, openImageLibrary } from './customer-image-library.js?v=0.21.342-navbar';
import { imageSourceButtons, mountDriveImagePicker } from './drive-image-picker.js?v=2';

let opening = false;
const shareLabel = 'Share PNG';
const copyLabel = 'Copy PNG';
const shareUnavailable = 'Sharing PNG files isn’t currently available in this browser.';
const shareIcon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V3m-4 4 4-4 4 4M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7"/></svg>';
const unlockMessage = 'Downloading quote images requires the Pro plan.';
const minImageDimension = 256;
const maxImageDimension = 4096;
const quoteFontDefault = 'Georgia, serif';
const attributionFontDefault = '"Segoe UI", Arial, sans-serif';
const cardFonts = {
    lora: { label: 'Lora', face: '"Quote Card Lora"', fallback: 'Georgia, serif' },
    inter: { label: 'Inter', face: '"Quote Card Inter"', fallback: '"Segoe UI", Arial, sans-serif' },
};
const fontOptions = Object.entries(cardFonts)
    .map(([value, font]) => `<option value="${value}">${font.label}</option>`).join('');

function fontFamily(font, defaultFamily) {
    return font ? `${font.face}, ${font.fallback ?? defaultFamily}` : defaultFamily;
}

async function loadCardFont(font, weight) {
    if (!font) return;
    try {
        const faces = await document.fonts.load(`${weight} 16px ${font.face}`);
        if (!faces.length || faces.some(face => face.status !== 'loaded')) {
            throw new Error('The selected font face is unavailable.');
        }
    } catch (cause) {
        throw new Error(`Could not load ${font.label}. Choose another font or reload the page to retry.`, { cause });
    }
}

function statusFor(trigger) {
    return trigger.closest('.quote-controls').querySelector('[data-quote-image-status]');
}

export function mountQuoteImageIcon(root) {
    const trigger = root.querySelector('[data-quote-image]');
    if (trigger) trigger.hidden = false;
}

function editorContent(createIcon) {
    const content = document.createElement('div');
    content.className = 'quote-image-editor';
    content.innerHTML = `
        <form class="quote-image-settings" aria-label="Image settings">
            <fieldset data-background-settings aria-labelledby="quote-image-background-heading">
                <div class="quote-image-section-heading">
                    <span id="quote-image-background-heading">Background</span>
                </div>
                ${imagePickerFields('Upload')}
                <label>Horizontal crop <input type="range" name="cropX" min="0" max="100" value="50"></label>
                <label>Vertical crop <input type="range" name="cropY" min="0" max="100" value="50"></label>
                <label>Background shade <input type="range" name="shade" min="0" max="85" value="59"></label>
            </fieldset>
            <fieldset>
                <legend>Size and layout</legend>
                <label>Image size
                    <select name="size" class="ui-input">
                        <optgroup label="Social media">
                            <option value="1080x1350" selected>Feed portrait · 1080 × 1350</option>
                            <option value="1080x1080">Feed square · 1080 × 1080</option>
                            <option value="1080x1440">Tall feed photo · 1080 × 1440</option>
                            <option value="1080x1920">Story · 1080 × 1920</option>
                            <option value="1200x628">Feed landscape · 1200 × 628</option>
                        </optgroup>
                        <optgroup label="Presentations">
                            <option value="1920x1080">Presentation widescreen · 1920 × 1080</option>
                            <option value="1440x1080">Presentation standard (4:3) · 1440 × 1080</option>
                        </optgroup>
                        <option value="custom">Custom size</option>
                    </select>
                </label>
                <div class="quote-image-custom-size" hidden>
                    <label>Width (px)
                        <input class="ui-input" type="number" name="customWidth" inputmode="numeric" step="1"
                            min="${minImageDimension}" max="${maxImageDimension}" aria-describedby="quote-image-size-error" required disabled>
                    </label>
                    <label>Height (px)
                        <input class="ui-input" type="number" name="customHeight" inputmode="numeric" step="1"
                            min="${minImageDimension}" max="${maxImageDimension}" aria-describedby="quote-image-size-error" required disabled>
                    </label>
                    <p id="quote-image-size-error" role="status"></p>
                </div>
                <label>Text alignment
                    <select name="align" class="ui-input">
                        <option value="left">Left</option><option value="center">Center</option><option value="right">Right</option>
                    </select>
                </label>
                <label>Text position
                    <select name="position" class="ui-input">
                        <option value="top">Top</option><option value="center" selected>Middle</option><option value="bottom">Bottom</option>
                    </select>
                </label>
                <label>Reserve space
                    <select name="reserveSide" class="ui-input">
                        <option value="none" selected>None</option>
                        <option value="top">Top</option>
                        <option value="bottom">Bottom</option>
                        <option value="left">Left</option>
                        <option value="right">Right</option>
                    </select>
                </label>
                <div class="quote-image-reserve-controls" hidden>
                    <label data-reserve-amount>
                        <span>Space to reserve <span data-reserve-percent aria-hidden="true">30%</span></span>
                        <input type="range" name="reservePercent" min="10" max="60" value="30" disabled>
                    </label>
                    <label><input type="checkbox" name="showReserveGuide" checked> Show reserved space guide</label>
                </div>
            </fieldset>
            <fieldset aria-labelledby="quote-image-typography-heading">
                <div class="quote-image-section-heading">
                    <span id="quote-image-typography-heading">Typography</span>
                    <div class="image-source-toolbar quote-image-font-actions">
                        <label class="ui-button image-source-button">
                            ${createIcon('data.upload', { size: 18, decorative: true }).outerHTML} Upload
                            <input name="fontUpload" type="file" aria-label="Upload font" accept=".ttf,.otf,.woff2,font/ttf,font/otf,font/woff2">
                        </label>
                        <button type="button" class="ui-button image-source-button" data-browse-fonts aria-label="Browse Google Fonts">
                            <img src="/assets/google-sign-in.svg" alt="" width="18" height="18"> Fonts
                        </button>
                    </div>
                </div>
                <p>TTF, OTF, or WOFF2 up to 5 MB. Saved fonts use your media storage.</p>
                <label>Quote font
                    <select name="quoteFont" class="ui-input">
                        <option value="default">Georgia (default)</option>
                        ${fontOptions}
                    </select>
                </label>
                <label>Attribution font
                    <select name="attributionFont" class="ui-input">
                        <option value="default">System sans-serif (default)</option>
                        ${fontOptions}
                    </select>
                </label>
                <label>Text effect
                    <select name="effect" class="ui-input">
                        <option value="none">None</option>
                        <option value="shadow">Soft shadow</option>
                        <option value="outline">Outline</option>
                    </select>
                </label>
            </fieldset>
            <fieldset data-branding-settings class="quote-image-icon-options" aria-labelledby="quote-image-branding-heading">
                <div class="quote-image-section-heading">
                    <span id="quote-image-branding-heading">Branding</span>
                </div>
                ${imagePickerFields('Upload')}
                <label>Domain or brand
                    <input class="ui-input" type="text" name="brand" maxlength="120">
                </label>
                <label>Branding position
                    <select name="brandPosition" class="ui-input">
                        <option value="top-left">Top left</option>
                        <option value="top-center">Top center</option>
                        <option value="top-right">Top right</option>
                        <option value="bottom-left" selected>Bottom left</option>
                        <option value="bottom-center">Bottom center</option>
                        <option value="bottom-right">Bottom right</option>
                    </select>
                </label>
            </fieldset>
            <fieldset>
                <legend>Attribution</legend>
                <label><input type="checkbox" name="author" checked aria-describedby="quote-image-author-note"> Show author</label>
                <p id="quote-image-author-note"></p>
                <label data-translator-option><input type="checkbox" name="translator" checked> Show translator</label>
                <p id="quote-image-translator-note" hidden>Translator attribution is required for this quote.</p>
                <label data-source-option><input type="checkbox" name="source" checked> Show source</label>
                <label data-details-option><input type="checkbox" name="details" checked> Show source details</label>
            </fieldset>
        </form>
        <section class="quote-image-preview" aria-label="Image preview">
            <div class="quote-image-preview-viewport" tabindex="0" aria-label="Preview. Pinch or scroll to zoom. Drag or use the arrow keys to pan when zoomed in.">
                <div class="quote-image-preview-artwork">
                    <canvas role="img" aria-label="Quote image preview"></canvas>
                    <div class="quote-image-reserved-guide" aria-hidden="true" hidden></div>
                </div>
            </div>
            <div class="quote-image-zoom" role="group" aria-label="Preview zoom">
                <button type="button" class="ui-button quote-image-zoom-toggle" aria-label="Zoom controls"
                    aria-expanded="false" aria-controls="quote-image-zoom-controls"></button>
                <div class="quote-image-zoom-controls" id="quote-image-zoom-controls">
                    <button type="button" class="ui-button" data-zoom="out" aria-label="Zoom out">−</button>
                    <output aria-label="Preview zoom level"></output>
                    <button type="button" class="ui-button" data-zoom="in" aria-label="Zoom in">+</button>
                </div>
                <button type="button" class="ui-button" data-zoom="fit">Fit</button>
            </div>
            <p class="quote-image-error" role="status" data-render-status></p>
        </section>`;
    content.querySelector('.quote-image-zoom-toggle').append(createIcon('actions.search', { size: 17, decorative: true }));
    return content;
}

function bindPreview(content, canvas) {
    const viewport = content.querySelector('.quote-image-preview-viewport');
    const artwork = content.querySelector('.quote-image-preview-artwork');
    const guide = content.querySelector('.quote-image-reserved-guide');
    const output = content.querySelector('.quote-image-zoom output');
    const zoomIn = content.querySelector('[data-zoom="in"]');
    const zoomOut = content.querySelector('[data-zoom="out"]');
    const zoomToggle = content.querySelector('.quote-image-zoom-toggle');
    const limits = [1, 1.25, 1.5, 2, 3, 4];
    const maxZoom = limits.at(-1);
    const pointers = new Map();
    let zoom = 1;
    let x = 0;
    let y = 0;
    function update() {
        const inset = parseFloat(getComputedStyle(viewport).getPropertyValue('--quote-image-fit-inset')) || 12;
        const fit = Math.max(0, Math.min((viewport.clientWidth - 2 * inset) / canvas.width, (viewport.clientHeight - 2 * inset) / canvas.height));
        const width = fit * canvas.width * zoom;
        const height = fit * canvas.height * zoom;
        const maxX = Math.max(0, (width - viewport.clientWidth) / 2 + inset);
        const maxY = Math.max(0, (height - viewport.clientHeight) / 2 + inset);
        x = Math.max(-maxX, Math.min(x, maxX));
        y = Math.max(-maxY, Math.min(y, maxY));
        artwork.style.width = width + 'px';
        artwork.style.transform = `translate(-50%, -50%) translate(${x}px, ${y}px)`;
        viewport.toggleAttribute('data-pannable', zoom > 1);
        output.value = Math.round(zoom * 100) + '%';
        zoomOut.disabled = zoom === 1;
        zoomIn.disabled = zoom === maxZoom;
    }
    const observer = new ResizeObserver(update);
    observer.observe(viewport);
    function setView(scale, anchorX, anchorY, panX = 0, panY = 0) {
        const next = Math.max(1, Math.min(maxZoom, scale));
        const ratio = next / zoom;
        x = anchorX + (x - anchorX) * ratio + panX;
        y = anchorY + (y - anchorY) * ratio + panY;
        zoom = next;
        update();
    }
    function changeZoom(direction, anchorX = 0, anchorY = 0) {
        const next = direction > 0
            ? limits.find(scale => scale > zoom + 0.0001) ?? maxZoom
            : limits.findLast(scale => scale < zoom - 0.0001) ?? 1;
        if (next !== zoom) setView(next, anchorX, anchorY);
    }
    function pointerFrame() {
        const [first, second] = pointers.values();
        if (!second) return { x: first.clientX, y: first.clientY, distance: 0 };
        return {
            x: (first.clientX + second.clientX) / 2,
            y: (first.clientY + second.clientY) / 2,
            distance: Math.hypot(first.clientX - second.clientX, first.clientY - second.clientY),
        };
    }
    content.querySelector('[data-zoom="fit"]').addEventListener('click', () => {
        zoom = 1;
        x = y = 0;
        update();
        if (zoomToggle.offsetWidth) zoomToggle.focus({ preventScroll: true });
    });
    zoomToggle.addEventListener('click', () => {
        zoomToggle.setAttribute('aria-expanded', String(zoomToggle.getAttribute('aria-expanded') === 'false'));
    });
    zoomOut.addEventListener('click', () => changeZoom(-1));
    zoomIn.addEventListener('click', () => changeZoom(1));
    viewport.addEventListener('wheel', event => {
        if (event.ctrlKey || event.metaKey || !event.deltaY) return;
        event.preventDefault();
        const bounds = viewport.getBoundingClientRect();
        changeZoom(event.deltaY < 0 ? 1 : -1, event.clientX - bounds.left - bounds.width / 2,
            event.clientY - bounds.top - bounds.height / 2);
    }, { passive: false });
    viewport.addEventListener('pointerdown', event => {
        if (event.button !== 0 || pointers.size >= 2) return;
        const first = pointers.values().next().value;
        if ((first && (first.pointerType !== 'touch' || event.pointerType !== 'touch'))
            || (event.pointerType !== 'touch' && zoom === 1)) return;
        pointers.set(event.pointerId, event);
        viewport.setPointerCapture(event.pointerId);
    });
    viewport.addEventListener('pointermove', event => {
        if (!pointers.has(event.pointerId)) return;
        const before = pointerFrame();
        pointers.set(event.pointerId, event);
        if (pointers.size === 1 && zoom === 1) return;
        const after = pointerFrame();
        const bounds = viewport.getBoundingClientRect();
        const scale = before.distance && after.distance ? zoom * after.distance / before.distance : zoom;
        setView(scale, before.x - bounds.left - bounds.width / 2, before.y - bounds.top - bounds.height / 2,
            after.x - before.x, after.y - before.y);
    });
    for (const type of ['pointerup', 'pointercancel', 'lostpointercapture']) {
        viewport.addEventListener(type, event => pointers.delete(event.pointerId));
    }
    viewport.addEventListener('keydown', event => {
        const delta = { ArrowLeft: [40, 0], ArrowRight: [-40, 0], ArrowUp: [0, 40], ArrowDown: [0, -40] }[event.key];
        if (!delta || zoom === 1) return;
        event.preventDefault();
        x += delta[0];
        y += delta[1];
        update();
    });
    return {
        update,
        setReservedArea(area) {
            guide.hidden = !area;
            if (!area) return;
            guide.style.left = area.x / canvas.width * 100 + '%';
            guide.style.top = area.y / canvas.height * 100 + '%';
            guide.style.width = area.width / canvas.width * 100 + '%';
            guide.style.height = area.height / canvas.height * 100 + '%';
        },
        destroy: () => observer.disconnect(),
    };
}

function createEditor(quote, categoryImage, appIcon, library, createIcon, alert, createModal) {
    const content = editorContent(createIcon);
    const canvas = content.querySelector('canvas');
    const form = content.querySelector('form');
    const fonts = new Map(Object.entries(cardFonts));
    const fontFaces = [];
    const fontSelectors = [form.elements.quoteFont, form.elements.attributionFont];
    function appendFont({ id, name, imported }) {
        const value = `custom-${id}`;
        if (fonts.has(value)) {
            if (Number(imported)) fonts.get(value).weight = 400;
            return;
        }
        const family = `QuoteCardCustom${id}`;
        const url = '/?' + new URLSearchParams({ action: 'customer-font-file', id });
        const face = new FontFace(family, `url("${url}")`);
        fontFaces.push(face);
        document.fonts.add(face);
        fonts.set(value, { label: name, face: `"${family}"`, weight: Number(imported) ? 400 : undefined });
        for (const selector of fontSelectors) selector.add(new Option(name, value));
    }
    quote.fonts.forEach(appendFont);
    const renderStatus = content.querySelector('[data-render-status]');
    const customSize = content.querySelector('.quote-image-custom-size');
    const sizeError = content.querySelector('#quote-image-size-error');
    const reserveControls = form.querySelector('.quote-image-reserve-controls');
    const reserveValue = form.querySelector('[data-reserve-percent]');
    const preview = bindPreview(content, canvas);
    let background = categoryImage;
    let brandIcon = appIcon;
    let disposed = false;
    let ready = false;
    let customSizeInitialized = false;
    let downloadButton;
    let shareButton;
    let copyButton;
    let pngFile;
    let pendingRender;
    let encodeTimer;
    let revision = 0;
    let preparingPng = false;
    let downloading = false;
    let sharing = false;
    let copying = false;
    const supportsShare = typeof navigator.share === 'function' && typeof navigator.canShare === 'function';
    const supportsCopy = typeof ClipboardItem === 'function' && typeof navigator.clipboard?.write === 'function'
        && ClipboardItem.supports?.('image/png') !== false;
    form.elements.brand.value = location.hostname;
    const authorRequired = quote.authorRequired !== false;
    form.elements.author.disabled = authorRequired;
    const authorNote = content.querySelector('#quote-image-author-note');
    if (authorRequired) {
        authorNote.textContent = 'Author attribution is required for this quote.';
    } else if (quote.credits?.length) {
        authorNote.textContent = 'Required source credits are included.';
    } else {
        authorNote.hidden = true;
        form.elements.author.removeAttribute('aria-describedby');
    }
    const translatorControl = form.elements.translator;
    translatorControl.disabled = quote.translatorRequired !== false || !quote.translator;
    content.querySelector('[data-translator-option]').hidden = !quote.translator;
    if (quote.translator && translatorControl.disabled) {
        content.querySelector('#quote-image-translator-note').hidden = false;
        translatorControl.setAttribute('aria-describedby', 'quote-image-translator-note');
    }
    content.querySelector('[data-source-option]').hidden = !quote.source;
    content.querySelector('[data-details-option]').hidden = !quote.details;

    async function createPng() {
        const name = `quote-${quote.id}-${canvas.width}x${canvas.height}.png`;
        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
        if (!blob) throw new Error('The PNG could not be created.');
        return new File([blob], name, { type: 'image/png' });
    }

    function showStatus(message = '', success = false) {
        renderStatus.toggleAttribute('data-success', success);
        renderStatus.textContent = message;
    }

    function syncExportButtons() {
        if (downloadButton) downloadButton.disabled = (!ready && !pendingRender) || downloading;
        if (shareButton) {
            shareButton.disabled = !ready || (supportsShare && (preparingPng || sharing));
            shareButton.title = supportsShare && preparingPng ? 'Preparing PNG…' : shareLabel;
        }
        if (copyButton) {
            copyButton.disabled = !ready || (supportsCopy && (preparingPng || copying));
            copyButton.title = supportsCopy && preparingPng ? 'Preparing PNG…' : copyLabel;
        }
    }

    function setReady(value) {
        ready = value;
        const current = ++revision;
        clearTimeout(encodeTimer);
        pngFile = undefined;
        preparingPng = ready && (supportsShare || supportsCopy);
        if (preparingPng) {
            // Prepare the file before the click so sharing and clipboard writes can use that click's activation.
            encodeTimer = setTimeout(async () => {
                try {
                    const file = await createPng();
                    if (!disposed && current === revision) {
                        pngFile = file;
                    }
                } catch {
                    // The export action can report a failed encode without blocking Download PNG.
                } finally {
                    if (!disposed && current === revision) {
                        preparingPng = false;
                        syncExportButtons();
                    }
                }
            }, 150);
        }
        syncExportButtons();
    }

    function redraw() {
        const { size, customWidth, customHeight, align, position, cropX, cropY, shade, author, translator, source, details,
            brand, brandPosition, reserveSide, reservePercent, quoteFont, attributionFont, effect } = form.elements;
        const side = reserveSide.value;
        const percent = reservePercent.valueAsNumber;
        reserveControls.hidden = reservePercent.disabled = side === 'none';
        reserveValue.textContent = percent + '%';
        const axis = side === 'left' || side === 'right' ? 'width' : 'height';
        reservePercent.setAttribute('aria-valuetext', `${percent}% of image ${axis}`);
        const custom = size.value === 'custom';
        customSize.hidden = !custom;
        if (custom && !customSizeInitialized) {
            customWidth.value = canvas.width;
            customHeight.value = canvas.height;
            customSizeInitialized = true;
        }
        customWidth.disabled = customHeight.disabled = !custom;
        const invalidWidth = custom && !customWidth.validity.valid;
        const invalidHeight = custom && !customHeight.validity.valid;
        customWidth.setAttribute('aria-invalid', String(invalidWidth));
        customHeight.setAttribute('aria-invalid', String(invalidHeight));
        sizeError.textContent = invalidWidth || invalidHeight
            ? `Enter whole numbers from ${minImageDimension} to ${maxImageDimension} pixels.`
            : '';
        pendingRender = undefined;
        setReady(false);
        if (invalidWidth || invalidHeight) {
            showStatus();
            return;
        }
        const [width, height] = custom ? [customWidth.valueAsNumber, customHeight.valueAsNumber] : size.value.split('x').map(Number);
        const quoteFace = fonts.get(quoteFont.value);
        const attributionFace = fonts.get(attributionFont.value);
        const settings = {
            align: align.value, position: position.value, cropX: Number(cropX.value), cropY: Number(cropY.value),
            shade: Number(shade.value), author: author.checked, translator: translator.checked,
            source: source.checked, details: details.checked, reserveSide: side, effect: effect.value,
            quoteFont: fontFamily(quoteFace, quoteFontDefault), quoteWeight: quoteFace?.weight ?? 700,
            attributionFont: fontFamily(attributionFace, attributionFontDefault), attributionWeight: attributionFace?.weight ?? 500,
            branding: { icon: brandIcon, text: brand.value.trim(), position: brandPosition.value },
        };
        const current = revision;
        showStatus(quoteFace || attributionFace ? 'Loading fonts…' : '');
        pendingRender = renderCurrent();
        syncExportButtons();

        async function renderCurrent() {
            let rendered = false;
            try {
                await Promise.all([loadCardFont(quoteFace, settings.quoteWeight), loadCardFont(attributionFace, settings.attributionWeight)]);
                if (disposed || current !== revision) return;
                canvas.width = width;
                canvas.height = height;
                const regions = quoteImageRegions(width, height, side, percent);
                renderQuoteImage(canvas, quote, background, settings, regions);
                preview.setReservedArea(regions.reserved);
                preview.update();
                showStatus();
                rendered = true;
            } catch (error) {
                if (!disposed && current === revision) showStatus(error.message);
            } finally {
                if (!disposed && current === revision) {
                    pendingRender = undefined;
                    setReady(rendered);
                }
            }
        }
    }

    const backgroundFields = form.querySelector('[data-background-settings]');
    const brandingFields = form.querySelector('[data-branding-settings]');
    const backgroundSource = imageSourceButtons(backgroundFields, createIcon, 'background images', {
        toolbarHost: backgroundFields.querySelector('.quote-image-section-heading'),
    });
    const brandingSource = imageSourceButtons(brandingFields, createIcon, 'branding icons', {
        toolbarHost: brandingFields.querySelector('.quote-image-section-heading'),
    });
    backgroundSource.imagePicker = mountImagePicker(backgroundFields, library, 'background',
        [[quote.scene, 'Category scene']], categoryImage, image => { background = image; redraw(); });
    brandingSource.imagePicker = mountImagePicker(brandingFields, library, 'icon',
        [[quotationIcon, 'App icon'], [null, 'No icon']], appIcon, image => { brandIcon = image; redraw(); });
    const shell = document.createElement('div');
    shell.className = 'quote-image-editor-shell';
    shell.append(content);
    mountDriveImagePicker(shell, content, library, quote.driveImageImport === true,
        [backgroundSource, brandingSource], 'Back to quote card');
    function selectSavedFont(saved) {
        if (disposed) return;
        appendFont(saved);
        form.elements.quoteFont.value = `custom-${saved.id}`;
        redraw();
    }
    form.querySelector('[data-browse-fonts]').addEventListener('click', async () => {
        try {
            openGoogleFontBrowser(createModal, quote.text, selectSavedFont);
        } catch (error) {
            if (!disposed) await alert(error.message, { title: 'Browse Google Fonts', workspaceBridge: false });
        }
    });
    const upload = form.elements.fontUpload;
    upload.addEventListener('change', async () => {
        const [file] = upload.files;
        if (!file) return;
        upload.disabled = true;
        try {
            if (file.size > 5_000_000) throw new Error('Choose a font up to 5 MB.');
            try {
                await new FontFace('QuoteCardUploadValidation', await file.arrayBuffer()).load();
            } catch {
                throw new Error('The browser could not open this font file.');
            }
            if (disposed) return;
            const response = await fetch('/?action=customer-font-add', {
                method: 'PUT',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/octet-stream',
                    'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content,
                    'X-Font-Name': encodeURIComponent(file.name),
                },
                body: file,
            });
            const saved = await response.json();
            if (!response.ok) throw new Error(saved.error || 'The font could not be saved.');
            selectSavedFont(saved);
        } catch (error) {
            if (!disposed) await alert(error.message, { title: 'Could not upload font', workspaceBridge: false });
        } finally {
            upload.value = '';
            upload.disabled = false;
        }
    });
    redraw();
    form.addEventListener('submit', event => event.preventDefault());
    form.addEventListener('input', event => {
        if (!event.target.matches('input[type=file], [name="showReserveGuide"]')) redraw();
    });

    return {
        content: shell,
        bindExportButtons(download, share, copy) {
            downloadButton = download;
            shareButton = share;
            copyButton = copy;
            syncExportButtons();
        },
        async download() {
            if ((!ready && !pendingRender) || downloading) return;
            downloading = true;
            syncExportButtons();
            try {
                while (pendingRender && !disposed) await pendingRender;
                if (!ready || disposed) return;
                showStatus();
                const file = pngFile ?? await createPng();
                if (disposed) return;
                const link = document.createElement('a');
                link.href = URL.createObjectURL(file);
                link.download = file.name;
                link.click();
                setTimeout(() => URL.revokeObjectURL(link.href), 60_000);
            } catch (error) {
                if (!disposed) showStatus(error.message);
            } finally {
                downloading = false;
                if (!disposed) syncExportButtons();
            }
        },
        async share() {
            if (!ready || sharing || (supportsShare && preparingPng)) return;
            showStatus();
            sharing = true;
            syncExportButtons();
            let restoreFocus = false;
            try {
                if (supportsShare && !pngFile) throw new Error('The PNG could not be prepared.');
                if (!supportsShare || !navigator.canShare({ files: [pngFile] })) {
                    await alert(shareUnavailable, { title: shareLabel, workspaceBridge: false });
                    restoreFocus = true;
                    return;
                }
                await navigator.share({ files: [pngFile] });
            } catch (error) {
                if (!disposed && error.name !== 'AbortError') {
                    showStatus('Could not share the card. Try again or use Download PNG.');
                    console.error('Quote card sharing:', error);
                }
            } finally {
                sharing = false;
                if (!disposed) {
                    syncExportButtons();
                    if (restoreFocus) shareButton?.focus({ preventScroll: true });
                }
            }
        },
        async copy() {
            if (!ready || copying) return;
            showStatus();
            if (!supportsCopy) {
                showStatus('This browser can’t copy PNG images to the clipboard. Use Download PNG to save the card.');
                return;
            }
            if (preparingPng) return;
            copying = true;
            syncExportButtons();
            try {
                if (!pngFile) throw new Error('The PNG could not be prepared.');
                await navigator.clipboard.write([new ClipboardItem({ 'image/png': pngFile })]);
                if (!disposed) showStatus('PNG copied to clipboard.', true);
            } catch (error) {
                if (!disposed) {
                    const denied = error.name === 'NotAllowedError' || error.name === 'SecurityError';
                    showStatus(denied
                        ? 'Clipboard access was denied. Allow clipboard access and try again, or use Download PNG.'
                        : 'Could not copy the card. Try again or use Download PNG.');
                }
            } finally {
                copying = false;
                if (!disposed) syncExportButtons();
            }
        },
        destroy() {
            for (const face of fontFaces) document.fonts.delete(face);
            disposed = true;
            clearTimeout(encodeTimer);
            preview.destroy();
        },
    };
}

export async function openQuoteImageEditor(trigger) {
    if (!trigger || opening || trigger.hasAttribute('data-auth')) return;
    opening = true;
    trigger.setAttribute('aria-busy', 'true');
    const status = statusFor(trigger);
    status.textContent = '';
    let modal;
    let editor;
    const background = [];
    const controller = new AbortController();
    function close() {
        controller.abort();
        editor?.destroy();
        modal?.destroy();
        background.forEach(element => { element.inert = false; });
        opening = false;
        trigger.focus({ preventScroll: true });
    }
    try {
        const url = new URL('/', location.href);
        url.search = new URLSearchParams({ action: 'quote-image-editor', quote_id: trigger.dataset.quoteImage });
        const [loader, response] = await Promise.all([
            prepareHelpers('ui.action.modal'),
            fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' }),
        ]);
        const createModal = await loader.get('ui.action.modal');
        const quote = await response.json();
        if (!response.ok) {
            if (response.status !== 403 || quote.error !== unlockMessage) throw new Error(quote.error || 'The image editor could not open.');
            modal = createModal({
                title: 'Create Quote Card',
                ...upgradeModalOptions(lockedFeatureUpgrade('quote-cards'), await loader.get('ui.icons')),
                onClose: close,
            });
        } else {
            const [categoryImage, appIcon, library, { createIcon }, alert] = await Promise.all([
                loadImage(quote.scene), loadImage(quotationIcon), openImageLibrary(controller.signal),
                loader.get('ui.icons'), loader.get('ui.dialog.alert'),
            ]);
            editor = createEditor(quote, categoryImage, appIcon, library, createIcon, alert, createModal);
            modal = createModal({
                title: 'Create Quote Card', content: editor.content, size: 'full', className: 'quote-image-editor-modal',
                draggable: false, workspaceBridge: false, autoBusy: false, initialFocus: 'select[name="size"]',
                headerActions: [
                    { id: 'share', label: 'Share', className: 'quote-image-export quote-image-share',
                        icon: shareIcon, closeOnClick: false, onClick: editor.share },
                    { id: 'copy', label: 'Copy', className: 'quote-image-export quote-image-copy-png',
                        icon: createIcon('actions.copy', { size: 20, decorative: true }).outerHTML,
                        closeOnClick: false, onClick: editor.copy },
                    { id: 'download', label: 'Download', variant: 'primary', className: 'quote-image-export quote-image-save-png',
                        icon: createIcon('actions.download', { size: 20, decorative: true }).outerHTML,
                        closeOnClick: false, onClick: editor.download },
                ],
                onClose: close,
            });
            const { headerActions } = modal.refs;
            editor.bindExportButtons(headerActions.querySelector('.quote-image-save-png'),
                headerActions.querySelector('.quote-image-share'), headerActions.querySelector('.quote-image-copy-png'));
        }
        if (!modal.open()) throw new Error('The image editor could not open.');
        for (const element of document.querySelectorAll('body > :is(header, main, footer, .skip)')) {
            if (!element.inert) {
                element.inert = true;
                background.push(element);
            }
        }
    } catch (error) {
        close();
        status.textContent = error.message;
        console.error('Quote image editor:', error);
    } finally {
        trigger.removeAttribute('aria-busy');
    }
}
