import { bindCollectionOrdering } from './collection-ordering.js?v=audio-track-cards';
import { lockedFeatureUpgrade, upgradeModalOptions } from './locked-feature-upgrade.js?v=saved-cards';
import { prepareHelpers } from './helpers-ui.js?v=0.21.349-navbar';
import { cardFontOptions, downloadQuoteCard, drawQuoteCard, quoteCardFonts, quoteCardPng } from './quote-card-render.js?v=helper-audiograph-styles';
import { previewQuoteCardPdf, printPixelsPerInch, quoteCardPdf } from './quote-card-pdf.js?v=card-types';
import { clipTime, exportQuoteCard, loadMediaDuration, loopFade, loopOverlap, overlapFrames, prepareQuoteCardPlayback } from './quote-card-video.js?v=compact-preview-player';
import { cardFontFields, cardFontKey, missingAssetsText, renderFontKey, resolveCardImages, savedQuoteCards } from './saved-quote-cards-api.js?v=personal-quotes';
import { cardNameDialog } from './saved-quote-card-dialogs.js?v=1-helper347';
import { mountQuoteCardMenu } from './quote-card-menu.js?v=quote-card-menubar';
import { openGoogleFontBrowser } from './quote-google-fonts.js?v=7';
import { quotationIcon } from './quotation-brand.js?v=835.3';

import { imagePickerFields, loadImage, mountImagePicker, openImageLibrary, releaseVideo } from './customer-image-library.js?v=mov-upload';
import { openQuoteSearch } from './public-search.js?v=personal-quotes';
import { openPersonalQuotePicker } from './personal-quotes.js?v=personal-authors';
import { imageSourceButtons, mountDriveImagePicker } from './drive-image-picker.js?v=video-section';
import { accountMusicUrl, loadAccountMusic, uploadAccountTrack } from './fullscreen-music.js?v=card-media';
import { audiographStyles } from './quote-card-audiograph.js?v=helper-styles';

let opening = false;
const shareLabel = 'Share via device';
const chromeShareByteLimit = 50 * 1024 * 1024;
const shareSizeFormatter = new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 });

function shareFileSize(bytes) {
    if (bytes >= 1_000_000) return shareSizeFormatter.format(bytes / 1_000_000) + ' MB';
    if (bytes >= 1_000) return shareSizeFormatter.format(bytes / 1_000) + ' KB';
    return shareSizeFormatter.format(bytes) + ' B';
}
const shareUnavailable = 'This browser can’t share files via the device. Use Download As to save the card.';
const unlockMessage = 'Downloading quote images requires the Pro plan.';
const minImageDimension = 256;
const maxImageDimension = 4096;
function formatAutoDuration(duration) {
    const totalSeconds = Math.round(duration);
    if (!totalSeconds) return 'Less than 1 sec';
    const units = [
        [Math.floor(totalSeconds / 3600), 'hour', 'hours'],
        [Math.floor(totalSeconds / 60) % 60, 'min', 'mins'],
        [totalSeconds % 60, 'sec', 'secs'],
    ];
    return new Intl.ListFormat('en').format(units.filter(([value]) => value)
        .map(([value, single, plural]) => value + ' ' + (value === 1 ? single : plural)));
}

function statusFor(trigger) {
    return trigger.closest('.quote-controls, [data-saved-quote-cards], [data-personal-quotes]')
        ?.querySelector('[data-quote-image-status], [data-personal-quote-status]');
}

export function mountQuoteImageIcon(root) {
    const trigger = root.querySelector('[data-quote-image]');
    if (trigger) trigger.hidden = false;
}

function editorContent(createIcon, socialSizes) {
    const content = document.createElement('div');
    content.className = 'quote-image-editor';
    content.innerHTML = `
        <form class="quote-image-settings" aria-label="Image settings">
            <p class="quote-image-error quote-card-missing-media" role="status" data-card-missing-media hidden></p>
            <fieldset data-settings-section="quote" data-quote-selection aria-labelledby="quote-card-quote-heading">
                <div class="quote-image-section-heading">
                    <span id="quote-card-quote-heading">Quote</span>
                    <button type="button" class="ui-button" data-change-quote>Change quote</button>
                </div>
                <p data-current-quote dir="auto"></p>
                <p data-current-quote-author dir="auto"></p>
            </fieldset>
            <fieldset data-settings-section="type" aria-labelledby="quote-card-type-heading">
                <div class="quote-image-section-heading">
                    <span id="quote-card-type-heading">Card Type</span>
                </div>
                <div class="quote-card-type-options"></div>
                <label data-video-duration hidden>Duration
                    <select name="videoDuration" class="ui-input" aria-describedby="quote-card-auto-duration">
                        <option value="auto" selected>Auto</option>
                        <option value="5">5 seconds</option>
                        <option value="10">10 seconds</option>
                        <option value="15">15 seconds</option>
                        <option value="30">30 seconds</option>
                        <option value="45">45 seconds</option>
                        <option value="60">1 minute</option>
                        <option value="180">3 minutes</option>
                        <option value="custom">Custom</option>
                    </select>
                </label>
                <label data-custom-video-duration hidden>Duration (seconds)
                    <input type="number" name="customVideoDuration" class="ui-input" value="30" min="1" step="1"
                        aria-describedby="quote-card-duration-error" required disabled>
                </label>
                <p id="quote-card-duration-error" class="quote-image-error" role="status" hidden></p>
                <p id="quote-card-auto-duration" role="status" hidden></p>
            </fieldset>
            <fieldset data-settings-section="background" data-background-settings aria-labelledby="quote-image-background-heading">
                <div class="quote-image-section-heading">
                    <span id="quote-image-background-heading">Background</span>
                </div>
                ${imagePickerFields('Upload')}
                <label>Horizontal crop <input type="range" name="cropX" min="0" max="100" value="50"></label>
                <label>Vertical crop <input type="range" name="cropY" min="0" max="100" value="50"></label>
                <label>Background shade <input type="range" name="shade" min="0" max="85" value="59"></label>
            </fieldset>
            <fieldset data-settings-section="video" data-video-clip aria-labelledby="quote-card-video-heading" hidden>
                <div class="quote-image-section-heading">
                    <span id="quote-card-video-heading">Video</span>
                </div>
                ${imagePickerFields('Upload', 'video')}
                <p>MP4, WebM, or MOV up to 32 MB. MOV files are converted to MP4. Choose No video to use the background image.</p>
                <fieldset data-video-framing disabled>
                    <label>Video fit <select name="videoFit" class="ui-input"><option value="fill">Fill</option><option value="fit">Fit</option></select></label>
                    <label>Horizontal position <input type="range" name="videoX" min="0" max="100" value="50"></label>
                    <label>Vertical position <input type="range" name="videoY" min="0" max="100" value="50"></label>
                    <label>Loop transition
                        <select name="loopTransition" class="ui-input">
                            <option value="cut">Cut</option>
                            <option value="crossfade">Crossfade</option>
                            <option value="background">Fade through background</option>
                            <option value="black">Dip to black</option>
                        </select>
                    </label>
                    <label>Video volume <input type="range" name="clipVolume" min="0" max="100" value="50" aria-valuetext="50%"></label>
                </fieldset>
            </fieldset>
            <fieldset data-settings-section="audio" data-video-music aria-labelledby="quote-card-music-heading" hidden>
                <div class="quote-image-section-heading">
                    <span id="quote-card-music-heading">Audio</span>
                </div>
                <div data-audio-tracks></div>
                <p id="quote-card-audio-order-help" class="quote-card-audio-assistive">Drag to reorder, or press Up or Down on a focused grip.</p>
                <p class="quote-card-audio-assistive" role="status" data-audio-order-status></p>
                <div class="quote-card-audio-add">
                    <select name="videoMusic" class="ui-input" aria-label="Choose track"><option value="">Choose track</option></select>
                    <button type="button" class="ui-button" data-add-track disabled>Add track</button>
                </div>
                <label><input type="checkbox" name="showAudiograph"> Show audiograph</label>
                <fieldset data-audiograph-options aria-label="Audiograph options" hidden disabled>
                    <label>Audiograph style
                        <select name="audiographStyle" class="ui-input">
                            ${audiographStyles.map(([value, label]) => `<option value="${value}">${label}</option>`).join('')}
                        </select>
                    </label>
                    <label>Audiograph location
                        <select name="audiographLocation" class="ui-input">
                            <option value="top">Top</option><option value="middle">Middle</option><option value="bottom" selected>Bottom</option>
                        </select>
                    </label>
                    <label>Audiograph position
                        <select name="audiographPosition" class="ui-input">
                            <option value="left">Left</option><option value="center" selected>Center</option><option value="right">Right</option>
                        </select>
                    </label>
                </fieldset>
                <input type="file" name="musicUpload" accept=".mp3,audio/mpeg" multiple hidden>
                <button type="button" class="ui-button" data-add-images>Upload</button>
                <p role="status" data-image-status></p>
            </fieldset>
            <fieldset data-settings-section="layout">
                <legend>Size and layout</legend>
                <label data-image-size>Image size
                    <select name="size" class="ui-input">
                        <optgroup label="General sizes">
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
                <div data-video-layout hidden>
                    <label>Video size
                        <select name="videoSize" class="ui-input">
                            <option value="1080x1920">Vertical · 1080 × 1920</option>
                            <option value="1080x1080">Square · 1080 × 1080</option>
                            <option value="1920x1080">Widescreen · 1920 × 1080</option>
                        </select>
                    </label>
                </div>
                <div data-print-layout hidden>
                    <label>Paper size
                        <select name="paperSize" class="ui-input">
                            <option value="4x6">4 × 6 in</option>
                            <option value="5x7">5 × 7 in</option>
                            <option value="210x297mm" selected>A4 · 210 × 297 mm</option>
                            <option value="148x210mm">A5 · 148 × 210 mm</option>
                            <option value="8.5x11">US Letter · 8.5 × 11 in</option>
                            <option value="8.5x14">US Legal · 8.5 × 14 in</option>
                            <option value="8.5x13">Folio · 8.5 × 13 in</option>
                            <option value="custom">Custom paper size</option>
                        </select>
                    </label>
                    <label>Orientation
                        <select name="paperOrientation" class="ui-input">
                            <option value="portrait">Portrait</option>
                            <option value="landscape">Landscape</option>
                        </select>
                    </label>
                    <div data-custom-paper hidden>
                        <label>Width (in) <input class="ui-input" type="number" name="paperWidth" min="1" max="16" step="any" value="5" required></label>
                        <label>Height (in) <input class="ui-input" type="number" name="paperHeight" min="1" max="16" step="any" value="7" required></label>
                        <p role="status" data-paper-error></p>
                    </div>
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
                    <label class="quote-card-field-row quote-card-compact-field">
                        <span>Reserved Space</span>
                        <span class="quote-card-range-with-value">
                            <span aria-hidden="true" data-reserve-percent>30%</span>
                            <input type="range" name="reservePercent" min="10" max="60" value="30" disabled>
                        </span>
                    </label>
                    <label><input type="checkbox" name="showReserveGuide" checked> Show reserved space guide</label>
                </div>
            </fieldset>
            <fieldset data-settings-section="typography" aria-labelledby="quote-image-typography-heading">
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
                        ${cardFontOptions}
                    </select>
                </label>
                <label>Attribution font
                    <select name="attributionFont" class="ui-input">
                        <option value="default">System sans-serif (default)</option>
                        ${cardFontOptions}
                    </select>
                </label>
                <div class="quote-card-field-row quote-card-compact-field">
                    <label for="quote-card-text-color">Text color</label>
                    <div class="quote-image-text-color">
                        <input id="quote-card-text-color" name="textColor" class="ui-input" type="color" value="#ffffff">
                        <button type="button" class="ui-button" aria-label="Reset text color" data-reset-text-color>Reset</button>
                    </div>
                </div>
                <label>Text effect
                    <select name="effect" class="ui-input">
                        <option value="none">None</option>
                        <option value="shadow">Soft shadow</option>
                        <option value="outline">Outline</option>
                    </select>
                </label>
            </fieldset>
            <fieldset data-settings-section="branding" data-branding-settings class="quote-image-icon-options" aria-labelledby="quote-image-branding-heading">
                <div class="quote-image-section-heading">
                    <span id="quote-image-branding-heading">Branding</span>
                </div>
                ${imagePickerFields('Upload')}
                <label class="quote-card-field-row quote-card-compact-field" data-logo-size>
                    <span>Logo size</span>
                    <span class="quote-card-range-with-value">
                        <span data-logo-percent aria-hidden="true">100%</span>
                        <input name="logoScale" type="range" min="50" max="1000" step="1" value="100">
                    </span>
                </label>
                <label class="quote-card-field-row quote-card-compact-field">Brand
                    <input class="ui-input" type="text" name="brand" maxlength="120">
                </label>
                <label class="quote-card-field-row quote-card-compact-field">Position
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
            <fieldset data-settings-section="attribution">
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
            <div class="quote-card-transport" hidden></div>
            <p class="quote-image-error" role="status" data-render-status></p>
        </section>`;
    content.querySelector('.quote-image-zoom-toggle').append(createIcon('actions.search', { size: 17, decorative: true }));
    const size = content.querySelector('select[name="size"]');
    const customSize = size.querySelector('option[value="custom"]');
    for (const [platform, presets] of Object.entries(socialSizes)) {
        const group = document.createElement('optgroup');
        group.label = platform;
        for (const [key, [use, dimensions]] of Object.entries(presets)) {
            const option = new Option(`${platform} ${use} · ${dimensions.replace('x', ' × ')}`, key);
            option.dataset.dimensions = dimensions;
            group.append(option);
        }
        size.insertBefore(group, customSize);
    }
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

function createEditor(quote, categoryImage, appIcon, library, createIcon, alert, createModal, createToggleGroup, createMediaPlayer, createBusyOverlay, createAccordion, createSwitch,
    { card, restored, onSaved }) {
    const content = editorContent(createIcon, quote.socialSizes);
    const canvas = content.querySelector('canvas');
    const form = content.querySelector('form');
    const switchAppearance = {
        showLabels: false,
        onColors: { track: '#15803d', border: '#15803d', thumb: '#fff' },
        offColors: { track: '#b91c1c', border: '#b91c1c', thumb: '#fff' },
    };
    const switches = Array.from(form.querySelectorAll('input[type=checkbox]'), input => createSwitch(input, switchAppearance));
    const missingStatus = content.querySelector('[data-card-missing-media]');
    const fonts = quoteCardFonts([]);
    const fontSelectors = [form.elements.quoteFont, form.elements.attributionFont];
    const textColorInput = form.elements.textColor;
    let textColor = card?.design.textColor ?? null;
    textColorInput.value = textColor ?? '#ffffff';
    function appendFont(font) {
        if (fonts.add(font)) {
            for (const selector of fontSelectors) selector.add(new Option(font.name, `custom-${font.id}`));
        }
    }
    quote.fonts.forEach(appendFont);
    const renderStatus = content.querySelector('[data-render-status]');
    const customSize = content.querySelector('.quote-image-custom-size');
    const sizeError = content.querySelector('#quote-image-size-error');
    const reserveControls = form.querySelector('.quote-image-reserve-controls');
    const reserveValue = form.querySelector('[data-reserve-percent]');
    const logoSize = form.querySelector('[data-logo-size]');
    const logoValue = form.querySelector('[data-logo-percent]');
    const preview = bindPreview(content, canvas);
    let background = restored ? restored.background : categoryImage;
    let brandIcon = restored ? restored.icon : appIcon;
    const missing = restored?.missing ?? new Set();
    for (const field of card?.unavailableAssets ?? []) missing.add(field);
    let backgroundId = card?.design.backgroundId ?? null;
    let iconMode = card?.design.iconMode ?? 'app';
    let iconId = card?.design.iconId ?? null;
    const presets = {
        quoteFont: card?.design.quoteFontPreset ?? 'default',
        attributionFont: card?.design.attributionFontPreset ?? 'default',
    };
    let disposed = false;
    let ready = false;
    let customSizeInitialized = Boolean(card);
    let setVideoBusy;
    let currentDesign;
    let savedSnapshot;
    let saving = false;
    let pngFile;
    let pendingRender;
    let encodeTimer;
    let revision = 0;
    let preparingPng = false;
    let downloading = false;
    let sharing = false;
    let copying = false;
    let paper;
    let clip;
    let clipId = card?.design.video?.clipId ?? null;
    let previewIncoming;
    let playback;
    let timelinePosition = 0;
    let resumeAfterSeek = false;
    const audioTracks = [];
    const audioBuffers = new Map();
    let drawCurrent;
    const outputLifetime = new AbortController();
    const transport = content.querySelector('.quote-card-transport');
    const previewBusy = createBusyOverlay(transport.closest('.quote-image-preview'), {
        visible: false, text: 'Loading preview…',
    });
    const durationField = form.elements.videoDuration;
    const customDurationField = form.elements.customVideoDuration;
    const customDurationLabel = form.querySelector('[data-custom-video-duration]');
    const durationError = form.querySelector('#quote-card-duration-error');
    const durationStatus = form.querySelector('#quote-card-auto-duration');
    const mediaDurations = new Map();
    let autoDuration = 10;
    let autoDurationState = 'ready';
    const validCustomDuration = () => customDurationField.validity.valid
        && Number.isSafeInteger(customDurationField.valueAsNumber);
    function duration() {
        if (durationField.value === 'auto') return autoDuration;
        if (durationField.value === 'custom') return validCustomDuration() ? customDurationField.valueAsNumber : 0;
        return Number(durationField.value);
    }
    const waitingForDuration = () => cardType() === 'video' && (
        (durationField.value === 'auto' && autoDurationState !== 'ready')
        || (durationField.value === 'custom' && !validCustomDuration())
    );
    const player = createMediaPlayer(transport, { durationMs: 0, disabled: true }, {
        ariaLabel: 'Video playback',
        seekLabel: 'Playback position',
        compact: true,
        showVolume: false,
        onTogglePlay(playing) {
            if (playing) return playVideoPreview();
            stopVideoPreview();
        },
        onRestart() {
            const playing = Boolean(playback);
            stopVideoPreview();
            seekPreview(0);
            if (playing) return playVideoPreview();
        },
        onSeek(ms, { eventName }) {
            resumeAfterSeek ||= Boolean(playback);
            stopVideoPreview();
            seekPreview(ms / 1000);
            if (eventName !== 'input') {
                const resume = resumeAfterSeek;
                resumeAfterSeek = false;
                if (resume) return playVideoPreview();
            }
        },
    });
    player.refs.restartButton.replaceChildren(createIcon('actions.refresh', { size: 16, decorative: true }));
    const activeType = card?.design.cardType ?? 'image';
    const cardTypes = createToggleGroup(form.querySelector('.quote-card-type-options'), {
        name: 'Card Type',
        variant: 'segmented',
        multi: false,
        allowNone: false,
        items: [
            { id: 'image', label: 'Image', iconName: 'media.image', pressed: activeType === 'image' },
            { id: 'video', label: 'Video', iconName: 'media.video', pressed: activeType === 'video' },
            { id: 'print', label: 'Print', iconName: 'assets.document', pressed: activeType === 'print' },
        ].map(({ iconName, ...item }) => ({
            ...item,
            icon: createIcon(iconName, { size: 16, decorative: true }).outerHTML,
        })),
        onChange: redraw,
    });
    const cardType = () => cardTypes.getValue();
    const unavailableForType = () => [...missing].filter(key => cardType() === 'video'
        || (key !== 'videoId' && !key.startsWith('audioTrack:')));
    const supportsShare = typeof navigator.share === 'function' && typeof navigator.canShare === 'function';
    const supportsCopy = typeof ClipboardItem === 'function' && typeof navigator.clipboard?.write === 'function'
        && ClipboardItem.supports?.('image/png') !== false;
    form.elements.brand.value = location.hostname;
    if (card) {
        const { design } = card;
        for (const field of ['size', 'align', 'position', 'cropX', 'cropY', 'shade', 'reserveSide', 'reservePercent', 'effect', 'brand', 'brandPosition']) {
            form.elements[field].value = design[field];
        }
        if (activeType === 'image') {
            form.elements.customWidth.value = design.width;
            form.elements.customHeight.value = design.height;
        } else {
            customSizeInitialized = false;
        }
        if (design.print) {
            form.elements.paperSize.value = design.print.size;
            form.elements.paperOrientation.value = design.print.orientation;
            if (design.print.size === 'custom') {
                form.elements.paperWidth.value = design.print.width;
                form.elements.paperHeight.value = design.print.height;
            }
        }
        if (design.video) {
            const { video } = design;
            const controls = { videoSize: 'size', videoDuration: 'duration', customVideoDuration: 'customDuration',
                videoFit: 'fit', videoX: 'x', videoY: 'y', clipVolume: 'volume', loopTransition: 'loopTransition',
                audiographStyle: 'audiographStyle', audiographLocation: 'audiographLocation', audiographPosition: 'audiographPosition' };
            for (const [field, key] of Object.entries(controls)) {
                if (video[key] !== undefined) form.elements[field].value = video[key];
            }
            form.elements.showAudiograph.checked = video.showAudiograph;
            form.elements.clipVolume.setAttribute('aria-valuetext', video.volume ? video.volume + '%' : 'Muted');
        }
        form.elements.logoScale.value = design.logoScale ?? 100;
        for (const field of ['showReserveGuide', 'author', 'translator', 'source', 'details']) {
            form.elements[field].checked = design[field];
        }
        for (const selector of fontSelectors) {
            const key = cardFontKey(design, selector.name);
            if (!fonts.has(key)) selector.add(new Option('Unavailable saved font', key));
            selector.value = key;
        }
    }
    const authorControl = form.elements.author;
    const translatorControl = form.elements.translator;
    const authorNote = content.querySelector('#quote-image-author-note');
    const translatorNote = content.querySelector('#quote-image-translator-note');
    const attributionPreference = { author: authorControl.checked, translator: translatorControl.checked };
    for (const control of [authorControl, translatorControl]) {
        control.addEventListener('change', () => { attributionPreference[control.name] = control.checked; });
    }

    function syncQuote() {
        content.querySelector('[data-current-quote]').textContent = quote.text;
        content.querySelector('[data-current-quote-author]').textContent = quote.author;
        const personalWithoutAuthor = quote.personalQuoteId && !quote.author;
        authorControl.closest('label').hidden = Boolean(personalWithoutAuthor);
        authorControl.disabled = quote.authorRequired !== false;
        authorControl.checked = authorControl.disabled || attributionPreference.author;
        authorNote.textContent = authorControl.disabled ? 'Author attribution is required for this quote.'
            : quote.credits?.length ? 'Required source credits are included.' : '';
        authorNote.hidden = !authorNote.textContent;
        if (authorNote.hidden) authorControl.removeAttribute('aria-describedby');
        else authorControl.setAttribute('aria-describedby', authorNote.id);

        translatorControl.disabled = quote.translatorRequired !== false || !quote.translator;
        translatorControl.checked = translatorControl.disabled || attributionPreference.translator;
        translatorNote.hidden = !quote.translator || !translatorControl.disabled;
        if (translatorNote.hidden) translatorControl.removeAttribute('aria-describedby');
        else translatorControl.setAttribute('aria-describedby', translatorNote.id);
        content.querySelector('[data-translator-option]').hidden = !quote.translator;
        content.querySelector('[data-source-option]').hidden = !quote.source;
        content.querySelector('[data-details-option]').hidden = !quote.details;
    }
    syncQuote();

    function createPng() {
        return quoteCardPng(canvas, quote.id);
    }

    function showStatus(message = '', success = false) {
        renderStatus.toggleAttribute('data-success', success);
        renderStatus.textContent = message;
    }

    function setReady(value) {
        ready = value;
        if (ready && savedSnapshot === undefined) savedSnapshot = designSnapshot();
        const current = ++revision;
        clearTimeout(encodeTimer);
        pngFile = undefined;
        preparingPng = cardType() === 'image' && ready && unavailableForType().length === 0 && (supportsShare || supportsCopy);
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
                        syncPlayer();
                    }
                }
            }, 150);
        }
        syncPlayer();
    }

    function redraw() {
        stopVideoPreview();
        const mode = cardType();
        const image = mode === 'image';
        const video = mode === 'video';
        const print = mode === 'print';
        form.querySelector('[data-image-size]').hidden = !image;
        form.querySelector('[data-video-duration]').hidden = !video;
        if (mode !== accordionMode) {
            accordionMode = mode;
            accordion.setHidden('video', !video);
            accordion.setHidden('audio', !video);
            accordion.setSummary('type', { image: 'Image', video: 'Video', print: 'Print' }[mode]);
        }
        const graphFields = form.querySelector('[data-audiograph-options]');
        graphFields.hidden = graphFields.disabled = !video || !form.elements.showAudiograph.checked;
        transport.hidden = !video;
        content.querySelector('.quote-image-preview').setAttribute('aria-label', video ? 'Video preview' : 'Image preview');
        syncDuration();
        if (video) void ensureMusic();
        form.querySelector('[data-video-layout]').hidden = !video;
        form.querySelector('[data-print-layout]').hidden = !print;
        const { size, customWidth, customHeight, align, position, cropX, cropY, shade, author, translator, source, details,
            brand, brandPosition, logoScale, reserveSide, reservePercent, quoteFont, attributionFont, effect, showReserveGuide,
            videoSize, paperSize, paperOrientation, paperWidth, paperHeight } = form.elements;
        const side = reserveSide.value;
        const percent = reservePercent.valueAsNumber;
        reserveControls.hidden = reservePercent.disabled = side === 'none';
        reserveValue.textContent = percent + '%';
        const axis = side === 'left' || side === 'right' ? 'width' : 'height';
        reservePercent.setAttribute('aria-valuetext', `${percent}% of image ${axis}`);
        logoSize.hidden = logoScale.disabled = iconMode === 'none';
        logoValue.textContent = `${logoScale.value}%`;
        logoScale.setAttribute('aria-valuetext', `${logoScale.value}% of default size`);
        const custom = image && size.value === 'custom';
        customSize.hidden = !custom;
        if (custom && !customSizeInitialized) {
            customWidth.value = Math.min(maxImageDimension, Math.max(minImageDimension, canvas.width));
            customHeight.value = Math.min(maxImageDimension, Math.max(minImageDimension, canvas.height));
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
        const customPaper = print && paperSize.value === 'custom';
        form.querySelector('[data-custom-paper]').hidden = !customPaper;
        paperWidth.disabled = paperHeight.disabled = !customPaper;
        paperOrientation.disabled = customPaper;
        const paperInvalid = customPaper && (!paperWidth.validity.valid || !paperHeight.validity.valid);
        form.querySelector('[data-paper-error]').textContent = paperInvalid ? 'Enter paper dimensions from 1 to 16 inches.' : '';
        if (invalidWidth || invalidHeight || paperInvalid) {
            showStatus();
            return;
        }
        paper = null;
        if (print) {
            const millimeters = paperSize.value.endsWith('mm');
            paper = customPaper ? [paperWidth.valueAsNumber, paperHeight.valueAsNumber]
                : paperSize.value.replace(/mm$/, '').split('x').map(value => Number(value) / (millimeters ? 25.4 : 1));
            if (!customPaper && paperOrientation.value === 'landscape') paper.reverse();
        }
        const dimensions = video ? videoSize.value : size.selectedOptions[0]?.dataset.dimensions ?? size.value;
        const [width, height] = paper ? paper.map(inches => Math.round(inches * printPixelsPerInch))
            : custom ? [customWidth.valueAsNumber, customHeight.valueAsNumber] : dimensions.split('x').map(Number);
        const settings = currentDesign = {
            schemaVersion: 1, size: size.value, width, height, backgroundId, iconMode, iconId,
            align: align.value, position: position.value, cropX: Number(cropX.value), cropY: Number(cropY.value),
            shade: Number(shade.value), author: author.checked, translator: translator.checked,
            source: source.checked, details: details.checked, reserveSide: side, reservePercent: percent, effect: effect.value, textColor,
            showReserveGuide: showReserveGuide.checked, brand: brand.value.trim(), brandPosition: brandPosition.value,
            logoScale: logoScale.valueAsNumber,
            ...cardFontFields(quoteFont.value, 'quoteFont', presets.quoteFont),
            ...cardFontFields(attributionFont.value, 'attributionFont', presets.attributionFont),
        };
        const quoteKey = renderFontKey(fonts, settings, 'quoteFont', missing);
        const attributionKey = renderFontKey(fonts, settings, 'attributionFont', missing);
        const unavailable = unavailableForType();
        missingStatus.hidden = unavailable.length === 0;
        missingStatus.textContent = unavailable.length
            ? missingAssetsText(unavailable) + ' The preview uses substitutes. Replace the missing items to export.'
            : '';
        const current = revision;
        showStatus(quoteKey !== 'default' || attributionKey !== 'default' ? 'Loading fonts…' : '');
        pendingRender = renderCurrent();
        syncPlayer();

        async function renderCurrent() {
            let rendered = false;
            try {
                const styles = await fonts.textStyles(quoteKey, attributionKey);
                if (disposed || current !== revision) return;
                const framing = video ? {
                    videoFit: form.elements.videoFit.value,
                    videoX: form.elements.videoX.valueAsNumber,
                    videoY: form.elements.videoY.valueAsNumber,
                    loopTransition: form.elements.loopTransition.value,
                    showAudiograph: form.elements.showAudiograph.checked,
                    audiographStyle: form.elements.audiographStyle.value,
                    audiographLocation: form.elements.audiographLocation.value,
                    audiographPosition: form.elements.audiographPosition.value,
                } : {};
                const design = { ...settings, ...framing };
                drawCurrent = (target, media = video ? clip : undefined, layers, fade = currentLoopFade(), incoming, mix, audiograph) =>
                    drawQuoteCard(target, quote, design, background, brandIcon, styles, media, layers, fade, incoming, mix, audiograph);
                const regions = video ? drawPausedVideo() : drawCurrent(canvas);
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
        [[quote.scene, 'Category scene']], categoryImage, (media, id) => {
            background = media;
            backgroundId = id;
            missing.delete('backgroundId');
            redraw();
        }, { selectedId: backgroundId, allowMissingSelection: true });

    const changeQuote = form.querySelector('[data-change-quote]');
    async function useQuote(next, signal) {
        const nextScene = next.scene === quote.scene ? null : await loadImage(next.scene);
        if (signal.aborted) return;
        quote = next;
        syncQuote();
        if (nextScene && backgroundSource.imagePicker.setDefaultImage(next.scene, nextScene)) background = nextScene;
        redraw();
    }
    changeQuote.addEventListener('click', () => {
        stopVideoPreview();
        try {
            openQuoteSearch(changeQuote, createModal, {
                signal: outputLifetime.signal,
                async select(id, signal) {
                    if (id === String(quote.id)) return;
                    await useQuote(await savedQuoteCards.quote(id, signal), signal);
                },
                openPersonalQuotes() {
                    try {
                        openPersonalQuotePicker(changeQuote, createModal, {
                            signal: outputLifetime.signal,
                            async select(id, signal) {
                                await useQuote(await savedQuoteCards.personalQuote(id, signal), signal);
                            },
                        });
                    } catch (error) {
                        showStatus(error.message);
                    }
                },
            });
        } catch (error) {
            showStatus(error.message);
        }
    });

    const videoFields = form.querySelector('[data-video-clip]');
    const videoSource = imageSourceButtons(videoFields, createIcon, 'background videos', {
        toolbarHost: videoFields.querySelector('.quote-image-section-heading'),
    });
    const clipVolume = form.elements.clipVolume;
    videoSource.driveKind = () => 'video';
    videoSource.imagePicker = mountImagePicker(videoFields, library, 'video', [[null, 'No video']], null, (media, id) => {
        releaseClip();
        clip = media;
        clipId = id;
        missing.delete('videoId');
        videoFields.querySelector('[data-video-framing]').disabled = !clip;
        if (clip) {
            clip.addEventListener('seeked', () => {
                if (!playback && cardType() === 'video') drawPausedVideo();
            }, { signal: outputLifetime.signal });
            clip.currentTime = clipTime(clip, timelinePosition, clipDuration());
        }
        redraw();
    }, { selectedId: clipId, allowMissingSelection: true });
    clipVolume.addEventListener('input', () => {
        const volume = clipVolume.valueAsNumber;
        clipVolume.setAttribute('aria-valuetext', volume ? volume + '%' : 'Muted');
        stopVideoPreview();
    });
    brandingSource.imagePicker = mountImagePicker(brandingFields, library, 'icon',
        [[quotationIcon, 'App icon'], [null, 'No icon']], appIcon, (image, id, option) => {
            brandIcon = image;
            iconId = id;
            iconMode = id ? 'custom' : option === 1 ? 'none' : 'app';
            missing.delete('iconId');
            redraw();
        }, { selectedId: iconId, selectedOption: iconMode === 'none' ? 1 : 0, allowMissingSelection: true });

    const musicFields = form.querySelector('[data-video-music]');
    const musicSource = imageSourceButtons(musicFields, createIcon, 'background music', {
        toolbarHost: musicFields.querySelector('.quote-image-section-heading'),
    });
    const musicSelect = form.elements.videoMusic;
    const musicUpload = form.elements.musicUpload;
    let musicList;
    let uploadingMusic = false;
    musicSource.driveKind = () => 'music';
    musicSource.upload.disabled = !library.storage.limitBytes;
    musicSource.upload.addEventListener('click', () => musicUpload.click());

    const trackList = musicFields.querySelector('[data-audio-tracks]');
    const addTrackButton = musicFields.querySelector('[data-add-track]');
    const audioOrderStatus = musicFields.querySelector('[data-audio-order-status]');
    const cancelAudioReorder = bindCollectionOrdering(trackList, moveTrack, {
        scroller: form,
        rowAttribute: 'data-audio-track',
        gripSelector: '[data-audio-grip]',
        previewClass: 'quote-card-audio-drag-preview',
    });

    function updateTrackGrips() {
        audioTracks.forEach(({ grip }, index) => {
            grip.disabled = audioTracks.length < 2;
            grip.toggleAttribute('data-can-move-up', index > 0);
            grip.toggleAttribute('data-can-move-down', index < audioTracks.length - 1);
        });
    }

    function moveTrack(grip, placement, target) {
        const index = audioTracks.findIndex(track => track.grip === grip);
        if (index < 0) return;
        const track = audioTracks[index];
        if (placement === 'up') track.row.previousElementSibling?.before(track.row);
        else if (placement === 'down') track.row.nextElementSibling?.after(track.row);
        else if (placement === 'before') target.before(track.row);
        else target.after(track.row);

        const next = Array.from(trackList.children).indexOf(track.row);
        if (next === index) return;
        audioTracks.splice(index, 1);
        audioTracks.splice(next, 0, track);
        updateTrackGrips();
        grip.focus({ preventScroll: true });
        audioOrderStatus.textContent = track.name + ' moved to position ' + (next + 1) + ' of ' + audioTracks.length + '.';
    }


    function setTracks(tracks) {
        const selected = musicSelect.value;
        musicSelect.replaceChildren(new Option('Choose track', ''), ...tracks.map(track => new Option(track.name, track.id)));
        musicSelect.value = tracks.some(track => String(track.id) === selected) ? selected : '';
        addTrackButton.disabled = !musicSelect.value || uploadingMusic;
    }

    function ensureMusic() {
        musicList ??= loadAccountMusic(library.signal).then(({ tracks }) => {
            if (!disposed && !uploadingMusic) setTracks(tracks);
        }).catch(() => {
            if (!disposed && !uploadingMusic) musicSource.status.textContent = 'Saved tracks could not be loaded. Reopen the editor to try again.';
        });
        return musicList;
    }

    function addTrack(id, name, { volume: level = 100, startAt: offset = 0 } = {}) {
        stopVideoPreview();
        const row = document.createElement('div');
        row.className = 'quote-card-audio-track';
        row.setAttribute('data-audio-track', '');
        row.setAttribute('role', 'group');
        row.setAttribute('aria-label', name);
        row.innerHTML = '<button class="ui-button" type="button" data-audio-grip aria-describedby="quote-card-audio-order-help"></button>'
            + '<div class="quote-card-audio-body"><div class="quote-card-audio-heading">'
            + '<div class="quote-card-audio-name"></div><button class="ui-button" type="button" data-audio-remove></button></div>'
            + '<div class="quote-card-audio-controls">'
            + '<span class="quote-card-audio-control"><input class="ui-input" title="Start at (seconds)" aria-label="Start at (seconds)" type="number" min="0" step="0.1" value="0"></span>'
            + '<span class="quote-card-audio-control"><input title="Volume" aria-label="Volume" type="range" min="0" max="100" value="100" aria-valuetext="100%"></span></div></div>';
        const title = row.querySelector('.quote-card-audio-name');
        title.textContent = title.title = name;
        const [start, volume] = row.querySelectorAll('input');
        start.value = offset;
        volume.value = level;
        volume.setAttribute('aria-valuetext', level + '%');
        start.before(createIcon('time.clock', { size: 14, decorative: true }));
        volume.before(createIcon('actions.volume', { size: 14, decorative: true }));
        const grip = row.querySelector('[data-audio-grip]');
        const remove = row.querySelector('[data-audio-remove]');
        grip.setAttribute('aria-label', 'Reorder ' + name);
        grip.title = 'Reorder track';
        remove.title = 'Remove track';
        remove.append(createIcon('actions.close', { size: 16, decorative: true }));
        const track = { id, row, grip, name, url: accountMusicUrl('file', { id }), volume, start };
        remove.setAttribute('aria-label', 'Remove ' + name);
        remove.addEventListener('click', () => {
            stopVideoPreview();
            audioTracks.splice(audioTracks.indexOf(track), 1);
            if (!audioTracks.some(item => item.id === track.id)) {
                audioBuffers.delete(track.url);
                if (missing.delete('audioTrack:' + track.id)) redraw();
            }
            row.remove();
            updateTrackGrips();
            syncDuration();
            musicSelect.focus();
        });
        row.addEventListener('input', () => {
            volume.setAttribute('aria-valuetext', volume.value + '%');
            stopVideoPreview();
            syncDuration();
        });
        start.addEventListener('change', () => {
            start.value = startAt({ start });
            syncDuration();
        });
        audioTracks.push(track);
        trackList.append(row);
        updateTrackGrips();
        syncDuration();
    }

    musicSource.uploadFiles = async files => {
        if (!files.length || uploadingMusic) return;
        uploadingMusic = true;
        musicSource.upload.disabled = musicSelect.disabled = addTrackButton.disabled = true;
        musicSource.status.textContent = 'Saving music…';
        const errors = [];
        try {
            await ensureMusic();
            for (const file of files) {
                try {
                    const result = await uploadAccountTrack(file, { signal: library.signal });
                    if (disposed) return;
                    setTracks(result.tracks);
                    const saved = result.tracks.find(track => String(track.id) === String(result.trackId));
                    if (saved) addTrack(saved.id, saved.name);
                } catch (error) {
                    if (disposed) return;
                    errors.push(file.name + ' — ' + error.message);
                }
            }
            musicSource.status.textContent = errors.join(' ') || 'Audio added.';
        } finally {
            if (!disposed) {
                uploadingMusic = false;
                musicSource.upload.disabled = !library.storage.limitBytes;
                musicSelect.disabled = false;
                addTrackButton.disabled = !musicSelect.value;
            }
        }
    };
    musicUpload.addEventListener('change', () => {
        const files = [...musicUpload.files];
        musicUpload.value = '';
        void musicSource.uploadFiles(files);
    });
    musicSelect.addEventListener('change', () => { addTrackButton.disabled = !musicSelect.value; });
    addTrackButton.addEventListener('click', () => {
        if (!musicSelect.value) return;
        addTrack(musicSelect.value, musicSelect.selectedOptions[0].text);
        musicSelect.value = '';
        addTrackButton.disabled = true;
        musicSelect.focus();
    });

    function startAt(track) {
        return Math.max(0, track.start.valueAsNumber || 0);
    }

    function clipDuration() {
        if (!clip) return 0;
        return Number.isFinite(clip.duration) && clip.duration > 0
            ? clip.duration : mediaDurations.get(clip.src)?.seconds;
    }

    function readDuration(url, video = false) {
        if (!mediaDurations.has(url)) {
            const entry = {};
            mediaDurations.set(url, entry);
            void loadMediaDuration(url, outputLifetime.signal, video).then(seconds => {
                entry.seconds = seconds;
            }, () => {
                entry.seconds = null;
            }).then(() => {
                if (!outputLifetime.signal.aborted) syncDuration();
            });
        }
        return mediaDurations.get(url).seconds;
    }

    function syncDuration() {
        const video = cardType() === 'video';
        const auto = video && durationField.value === 'auto';
        const custom = video && durationField.value === 'custom';
        customDurationLabel.hidden = customDurationField.disabled = !custom;
        const invalid = custom && !validCustomDuration();
        durationError.hidden = !invalid;
        durationError.textContent = invalid ? 'Enter a whole number of seconds greater than zero.' : '';
        customDurationField.setAttribute('aria-invalid', String(invalid));
        durationStatus.hidden = !auto;
        if (auto) {
            const lengths = audioTracks.filter(track => !missing.has('audioTrack:' + track.id)).map(track => {
                const seconds = readDuration(track.url);
                return typeof seconds === 'number' ? startAt(track) + seconds : seconds;
            });
            if (clip) lengths.push(clipDuration() ?? readDuration(clip.src, true));
            if (lengths.includes(null)) {
                autoDurationState = 'error';
                durationStatus.textContent = 'Could not read a media duration. Remove that file or choose a fixed duration.';
            } else if (lengths.includes(undefined)) {
                autoDurationState = 'loading';
                durationStatus.textContent = 'Reading media duration…';
            } else {
                autoDurationState = 'ready';
                autoDuration = lengths.length ? Math.max(...lengths) : 10;
                durationStatus.textContent = formatAutoDuration(autoDuration);
            }
        }
        updateTimeline(timelinePosition);
        syncPlayer();
    }

    function playbackOptions() {
        const length = duration();
        return {
            clip,
            clipDuration: clipDuration(),
            duration: length,
            loopTransition: form.elements.loopTransition.value,
            showAudiograph: form.elements.showAudiograph.checked,
            clipVolume: clipVolume.valueAsNumber / 100,
            buffers: audioBuffers,
            tracks: audioTracks.filter(track => !missing.has('audioTrack:' + track.id)).map(track => ({
                url: track.url, volume: track.volume.valueAsNumber / 100,
                startAt: startAt(track),
            })).filter(track => track.startAt < length),
        };
    }

    function currentLoopFade() {
        return clip ? loopFade(timelinePosition, clipDuration(), duration(), form.elements.loopTransition.value) : 0;
    }

    function drawPausedVideo() {
        const length = clipDuration();
        const overlap = clip ? loopOverlap(length, duration(), form.elements.loopTransition.value) : 0;
        if (!overlap) return drawCurrent?.(canvas);
        const { time, incomingTime, mix } = overlapFrames(timelinePosition, length, overlap);
        if (Math.abs(clip.currentTime - time) > 0.001) clip.currentTime = time;
        if (incomingTime !== undefined) {
            if (!previewIncoming) {
                previewIncoming = clip.cloneNode();
                previewIncoming.muted = true;
                previewIncoming.preload = 'auto';
                for (const event of ['loadeddata', 'seeked']) {
                    previewIncoming.addEventListener(event, () => {
                        if (!playback && cardType() === 'video') drawPausedVideo();
                    }, { signal: outputLifetime.signal });
                }
            }
            if (Math.abs(previewIncoming.currentTime - incomingTime) > 0.001) previewIncoming.currentTime = incomingTime;
        }
        return drawCurrent?.(canvas, clip, undefined, 0, previewIncoming, mix);
    }

    function updateTimeline(seconds, refreshPlayer = true) {
        const length = duration();
        timelinePosition = Math.min(length, Math.max(0, seconds));
        if (refreshPlayer) player.setCurrent(timelinePosition * 1000);
    }

    function syncPlayer() {
        const video = cardType() === 'video';
        player.update({
            currentMs: timelinePosition * 1000,
            durationMs: video && !waitingForDuration() ? duration() * 1000 : 0,
            isPlaying: Boolean(playback?.media),
            disabled: !video || !ready || downloading || Boolean(playback && !playback.media),
        });
    }

    function seekPreview(seconds) {
        updateTimeline(seconds);
        if (clip && cardType() === 'video') {
            if (loopOverlap(clipDuration(), duration(), form.elements.loopTransition.value)) {
                drawPausedVideo();
                return;
            }
            const next = clipTime(clip, timelinePosition, clipDuration());
            if (Math.abs(clip.currentTime - next) > 0.001) {
                clip.currentTime = next;
                return;
            }
        }
        drawCurrent?.(canvas);
    }

    function stopVideoPreview() {
        if (!playback) return;
        const run = playback;
        playback = undefined;
        const pausedAt = run.media ? run.position + run.media.elapsed() : timelinePosition;
        cancelAnimationFrame(run.frame);
        run.controller.abort();
        if (!run.media) previewBusy.hide();
        seekPreview(pausedAt);
        syncPlayer();
    }

    function releaseClip() {
        stopVideoPreview();
        if (clip) releaseVideo(clip);
        if (previewIncoming) releaseVideo(previewIncoming);
        clip = undefined;
        previewIncoming = undefined;
    }

    async function playVideoPreview() {
        if (disposed || !ready || downloading || playback || waitingForDuration()) return;
        if (timelinePosition >= duration()) seekPreview(0);
        const run = playback = { controller: new AbortController(), position: timelinePosition };
        player.clearError();
        syncPlayer();
        previewBusy.show();
        try {
            const media = await prepareQuoteCardPlayback({ ...playbackOptions(), signal: run.controller.signal });
            await media.start(run.position);
            if (run !== playback) return;
            run.media = media;
            previewBusy.hide();
            syncPlayer();
            let lastPlayerUpdate = -Infinity;
            function tick(now) {
                if (run !== playback) return;
                const next = run.position + media.elapsed();
                if (next >= duration()) {
                    stopVideoPreview();
                    return;
                }
                // Let the Helper finish its 150 ms slider animation between updates.
                const refreshPlayer = now - lastPlayerUpdate >= 150;
                updateTimeline(next, refreshPlayer);
                if (refreshPlayer) lastPlayerUpdate = now;
                if (media.video || form.elements.showAudiograph.checked) {
                    const { video, incoming, mix } = media.frameAt(timelinePosition);
                    drawCurrent(canvas, video, undefined, currentLoopFade(), incoming, mix, media.audiograph(timelinePosition));
                }
                run.frame = requestAnimationFrame(tick);
            }
            tick(performance.now());
        } catch (error) {
            if (run !== playback) return;
            stopVideoPreview();
            player.setError(error.message || 'The preview could not play.');
        }
    }

    const shell = document.createElement('div');
    shell.className = 'quote-image-editor-shell';
    shell.append(content);
    mountDriveImagePicker(shell, content, library, quote.driveImageImport === true,
        [backgroundSource, videoSource, brandingSource, musicSource], 'Back to quote card');
    function selectSavedFont(saved) {
        if (disposed) return;
        appendFont(saved);
        missing.delete('quoteFontId');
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
    const alignmentIcons = [
        'M4 6h16M4 10h10M4 14h16M4 18h10',
        'M4 6h16M7 10h10M4 14h16M7 18h10',
        'M4 6h16M10 10h10M4 14h16M10 18h10',
    ];
    const positionIcons = [
        'M4 3h16M7 7h10M7 10h10',
        'M4 12h16M7 8h10M7 16h10',
        'M4 21h16M7 14h10M7 17h10',
    ];
    const layoutToggles = [
        [form.elements.align, 'Text alignment', alignmentIcons],
        [form.elements.position, 'Text position', positionIcons],
    ].map(([field, name, icons]) => {
        const row = document.createElement('div');
        row.className = 'quote-card-field-row quote-card-icon-field';
        const label = document.createElement('span');
        label.textContent = name;
        const host = document.createElement('div');
        field.hidden = true;
        field.closest('label').replaceWith(row);
        row.append(label, host, field);
        return createToggleGroup(host, {
            name, variant: 'segmented', multi: false, allowNone: false,
            items: Array.from(field.options, (option, index) => ({
                id: option.value, ariaLabel: option.textContent, tooltip: option.textContent, pressed: option.selected,
                icon: `<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                    stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="${icons[index]}"/></svg>`,
            })),
            onChange({ value }) {
                field.value = value;
                redraw();
            },
        });
    });

    for (const label of form.querySelectorAll('label')) {
        const control = label.firstElementChild;
        if (label.childElementCount === 1 && label.firstChild?.textContent.trim()
            && control?.matches('select, input[type="number"], input[type="range"]')) {
            label.classList.add('quote-card-field-row');
        }
    }

    const accordionHost = document.createElement('div');
    accordionHost.className = 'quote-card-settings-accordion';
    const sections = Array.from(form.querySelectorAll('[data-settings-section]'), fields => {
        const heading = fields.querySelector(':scope > legend, :scope > .quote-image-section-heading > span');
        const hidden = fields.hidden;
        fields.hidden = false;
        return { id: fields.dataset.settingsSection, label: heading.textContent, content: fields, hidden };
    });
    form.append(accordionHost);
    const accordion = createAccordion(accordionHost, { initialOpenId: 'quote', items: sections });
    let accordionMode;
    if (restored?.tracks) {
        setTracks(restored.tracks);
        musicList = Promise.resolve();
    }
    redraw();
    const savedClipId = clipId;
    if (savedClipId && !missing.has('videoId')) {
        void videoSource.imagePicker.selectSaved(savedClipId).then(() => {
            if (!disposed && clipId === savedClipId && !clip) {
                missing.add('videoId');
                redraw();
            }
        });
    }
    for (const track of card?.design.video?.audioTracks ?? []) {
        const name = restored.tracks.find(item => String(item.id) === track.id)?.name ?? 'Unavailable audio track';
        addTrack(track.id, name, track);
    }
    form.addEventListener('submit', event => event.preventDefault());
    form.querySelector('[data-reset-text-color]').addEventListener('click', () => {
        textColor = null;
        textColorInput.value = '#ffffff';
        redraw();
    });
    form.addEventListener('input', event => {
        if (event.target === clipVolume || trackList.contains(event.target) || event.target === musicSelect || event.target.matches('input[type=file], [name="showReserveGuide"]')) return;
        if (event.target === textColorInput) textColor = textColorInput.value;
        if (fontSelectors.includes(event.target)) {
            const { name, value } = event.target;
            if (!value.startsWith('custom-')) presets[name] = value;
            missing.delete(name + 'Id');
        }
        redraw();
    });

    function designSettings() {
        const type = cardType();
        const design = { ...currentDesign, cardType: type, showReserveGuide: form.elements.showReserveGuide.checked };
        const fields = form.elements;
        if (type === 'video') {
            design.video = {
                size: fields.videoSize.value, duration: durationField.value,
                ...(durationField.value === 'custom' ? { customDuration: customDurationField.valueAsNumber } : {}),
                clipId, fit: fields.videoFit.value, x: fields.videoX.valueAsNumber, y: fields.videoY.valueAsNumber,
                volume: clipVolume.valueAsNumber, loopTransition: fields.loopTransition.value,
                showAudiograph: fields.showAudiograph.checked, audiographStyle: fields.audiographStyle.value,
                audiographLocation: fields.audiographLocation.value, audiographPosition: fields.audiographPosition.value,
                audioTracks: audioTracks.map(track => ({
                    id: track.id, volume: track.volume.valueAsNumber, startAt: startAt(track),
                })),
            };
        } else if (type === 'print') {
            design.print = { size: fields.paperSize.value, orientation: fields.paperOrientation.value };
            if (design.print.size === 'custom') [design.print.width, design.print.height] = paper;
        }
        return design;
    }

    function designSnapshot(design = designSettings()) {
        return JSON.stringify([String(quote.id), quote.personalQuoteVersion, design]);
    }

    function quoteSource() {
        return quote.personalQuoteId
            ? { personalQuoteId: quote.personalQuoteId, snapshotCardId: quote.snapshotCardId }
            : { quoteId: String(quote.id) };
    }

    const exportFormat = () => ({ image: 'PNG', video: 'MP4', print: 'PDF' })[cardType()];

    async function prepareExport() {
        if (unavailableForType().length || (!ready && !pendingRender) || downloading || waitingForDuration()) {
            throw new Error('Check the current settings and media before exporting.');
        }
        const type = cardType();
        downloading = true;
        form.inert = true;
        stopVideoPreview();
        syncPlayer();
        try {
            if (type === 'video') setVideoBusy('Preparing video…');
            while (pendingRender && !disposed) await pendingRender;
            if (disposed) return null;
            if (!ready) throw new Error('The card preview could not be prepared.');
            if (type === 'print') return await quoteCardPdf(canvas, quote.id, ...paper);
            if (type === 'image') return pngFile ?? await createPng();

            const output = document.createElement('canvas');
            const draw = drawCurrent;
            const layers = clip ? {} : undefined;
            return await exportQuoteCard(output, (media, fade = 0, incoming, mix, audiograph) =>
                draw(output, media, layers, fade, incoming, mix, audiograph), {
                ...playbackOptions(),
                signal: outputLifetime.signal, quoteId: quote.id,
                onProgress: message => { if (!disposed) setVideoBusy(message); },
            });
        } finally {
            downloading = false;
            form.inert = false;
            if (!disposed) {
                if (type === 'video') setVideoBusy();
                syncPlayer();
            }
        }
    }

    function sharePreparedFile(file, format, returnTo) {
        let selectedFile = file;
        const controller = new AbortController();
        const chromium = /(?:Chrome|Chromium)\//.test(navigator.userAgent);
        const content = document.createElement('div');
        content.className = 'quote-card-share-details';
        const size = document.createElement('p');
        const status = document.createElement('p');
        status.setAttribute('role', 'status');
        content.append(size, status);

        function updateFile() {
            const oversized = selectedFile.size > chromeShareByteLimit;
            const canShare = navigator.canShare({ files: [selectedFile] }) && !(chromium && oversized);
            const canCompress = format === 'MP4' && oversized;
            size.textContent = 'File size: ' + shareFileSize(selectedFile.size);
            status.textContent = oversized && (chromium || canCompress)
                ? 'This ' + format + ' exceeds Chrome’s 50 MiB sharing limit.'
                : canShare ? 'Choose Share to open the device share sheet.'
                    : 'This device can’t share this ' + format + '. You can download it and attach it in the destination app.';
            share.hidden = !canShare;
            compress.hidden = !canCompress;
        }

        const modal = createModal({
            title: 'Share ' + format + ' via device', content, size: 'sm', workspaceBridge: false,
            className: 'quote-card-device-share', initialFocus: '.quote-card-device-primary:not([hidden])',
            actions: [
                { id: 'close', label: 'Close' },
                { id: 'download', label: 'Download ' + format, closeOnClick: false,
                    onClick: () => downloadQuoteCard(selectedFile, card?.name) },
                { id: 'compress', label: 'Compress for sharing', variant: 'primary', closeOnClick: false,
                    className: 'quote-card-device-compress quote-card-device-primary' },
                { id: 'share', label: 'Share', variant: 'primary', closeOnClick: false,
                    className: 'quote-card-device-handoff quote-card-device-primary' },
            ],
            onClose() { controller.abort(); modal.destroy(); returnTo?.focus({ preventScroll: true }); },
        });
        const share = modal.refs.footer.querySelector('.quote-card-device-handoff');
        const compress = modal.refs.footer.querySelector('.quote-card-device-compress');
        updateFile();
        compress.addEventListener('click', async () => {
            compress.disabled = share.disabled = true;
            status.textContent = 'Compressing the video to under 50 MB…';
            try {
                const { compressQuoteCardForShare } = await import('./quote-card-share-compression.js?v=1');
                selectedFile = await compressQuoteCardForShare(file, {
                    signal: controller.signal,
                    onProgress(progress, retry) {
                        if (controller.signal.aborted) return;
                        const percent = Math.min(100, Math.floor(progress * 20) * 5);
                        const text = (retry ? 'Compressing at a smaller size… ' : 'Compressing video… ') + percent + '%';
                        if (status.textContent !== text) status.textContent = text;
                    },
                });
                if (controller.signal.aborted) return;
                updateFile();
            } catch (error) {
                if (!controller.signal.aborted) status.textContent = error.message;
            } finally {
                compress.disabled = share.disabled = false;
                if (!controller.signal.aborted && selectedFile !== file && !share.hidden) share.focus();
            }
        });
        share.addEventListener('click', async () => {
            try {
                // Open the native sheet directly from a fresh tap, without a modal action wrapper.
                const pending = navigator.share({ files: [selectedFile] });
                share.disabled = compress.disabled = true;
                status.textContent = 'Opening the device share sheet…';
                await pending;
                await modal.close();
            } catch (error) {
                if (!content.isConnected) return;
                if (error.name === 'AbortError') {
                    status.textContent = 'Sharing was canceled or no app accepted this file. You can retry or download it.';
                } else {
                    status.textContent = 'The browser couldn’t share the file (' + error.name + '). Try again or download it.';
                }
            } finally {
                if (share.isConnected) share.disabled = compress.disabled = false;
            }
        });
        if (!modal.open()) {
            modal.destroy();
            throw new Error('Could not open the device sharing dialog.');
        }
    }

    return {
        content: shell,
        bindVideoBusy(setBusy) { setVideoBusy = setBusy; },
        quoteSource,
        format: exportFormat,
        busy() { return saving || downloading || sharing || copying; },
        hasChanges() { return !ready || designSnapshot() !== savedSnapshot; },
        async saveDesign({ asNew = false, returnTo } = {}) {
            if (!ready || disposed || saving || downloading || (cardType() === 'video' && durationField.value === 'custom' && !validCustomDuration())) {
                if (!disposed) showStatus('Check the current settings before saving.');
                return;
            }
            saving = true;
            const design = designSettings();
            const snapshot = designSnapshot(design);
            const original = card;
            const savingQuote = quote;
            const source = quote.personalQuoteId
                ? { ...quoteSource(), personalQuoteVersion: quote.personalQuoteVersion }
                : quoteSource();
            async function submit(name) {
                const body = original && !asNew
                    ? { intent: 'update', id: original.id, version: original.version, ...source, name, design }
                    : { intent: 'create', ...source, name, design };
                const result = await savedQuoteCards.write(body, library.signal);
                card = result.card;
                if (quote === savingQuote && quote.personalQuoteId) quote.snapshotCardId = card.id;
                savedSnapshot = snapshot;
                onSaved?.(card);
                showStatus('Design saved to My Library.', true);
            }
            try {
                if (original && !asNew) await submit(original.name);
                else await cardNameDialog(createModal, {
                    title: asNew ? 'Save design as' : 'Save design',
                    submitLabel: asNew ? 'Save As' : 'Save design', name: '', returnTo, submit,
                });
            } catch (error) {
                if (!disposed) showStatus(error.message);
            } finally {
                saving = false;
            }
        },
        async download({ preview = true, returnTo } = {}) {
            const format = exportFormat();
            try {
                const file = await prepareExport();
                if (!file || disposed) return false;
                showStatus();
                if (format === 'PDF' && preview) {
                    await previewQuoteCardPdf(createModal, file, () => downloadQuoteCard(file, card?.name), returnTo);
                } else {
                    downloadQuoteCard(file, card?.name);
                    if (format === 'MP4') showStatus('Video ready.', true);
                }
                return !disposed;
            } catch (error) {
                if (!disposed) showStatus(error.message);
                return false;
            }
        },
        async share(returnTo) {
            if (sharing || disposed) return;
            const format = exportFormat();
            sharing = true;
            try {
                if (!supportsShare) {
                    await alert(shareUnavailable, { title: shareLabel, workspaceBridge: false });
                    returnTo?.focus({ preventScroll: true });
                    return;
                }
                showStatus();
                const file = await prepareExport();
                if (file && !disposed) sharePreparedFile(file, format, returnTo);
            } catch (error) {
                if (!disposed && error.name !== 'AbortError') showStatus(error.message);
            } finally {
                sharing = false;
            }
        },
        async copy() {
            if (cardType() !== 'image') { showStatus('Choose Image to copy the card as PNG.'); return; }
            if (unavailableForType().length || !ready || copying) return;
            showStatus();
            if (!supportsCopy) {
                showStatus('This browser can’t copy PNG images to the clipboard. Use Download PNG to save the card.');
                return;
            }
            if (preparingPng) return;
            copying = true;
            syncPlayer();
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
                if (!disposed) syncPlayer();
            }
        },
        destroy() {
            cardTypes.destroy();
            layoutToggles.forEach(toggle => toggle.destroy());
            switches.forEach(control => control.destroy());
            outputLifetime.abort();
            stopVideoPreview();
            previewBusy.destroy();
            player.destroy();
            releaseClip();
            cancelAudioReorder();
            audioBuffers.clear();
            fonts.destroy();
            disposed = true;
            clearTimeout(encodeTimer);
            preview.destroy();
            accordion.destroy();
        },
    };
}

export async function openQuoteImageEditor(trigger, {
    card, onSaved, quoteId = card?.quoteId ?? trigger?.dataset.quoteImage, personalQuoteId, snapshotCardId,
} = {}) {
    if (!trigger || opening || trigger.hasAttribute('data-auth')) return;
    opening = true;
    trigger.setAttribute('aria-busy', 'true');
    const status = statusFor(trigger);
    status.textContent = '';
    let modal;
    let editor;
    let menu;
    let replacement;
    const originalId = card?.id;
    const background = [];
    const controller = new AbortController();
    function close() {
        controller.abort();
        menu?.destroy();
        editor?.destroy();
        modal?.destroy();
        background.forEach(element => { element.inert = false; });
        opening = false;
        if (trigger.isConnected) trigger.focus({ preventScroll: true });
        if (replacement) queueMicrotask(() => { void openQuoteImageEditor(trigger, replacement); });
    }
    try {
        const url = new URL('/', location.href);
        const cardId = snapshotCardId ?? (card?.quoteId === null ? card.id : undefined);
        const source = cardId ? { card_id: cardId } : personalQuoteId ? { personal_quote_id: personalQuoteId } : { quote_id: quoteId };
        url.search = new URLSearchParams({ action: 'quote-image-editor', ...source });
        const [loader, response] = await Promise.all([
            prepareHelpers('ui.action.modal'),
            fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: controller.signal }),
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
            const [categoryImage, appIcon, library, { createIcon }, alert, createToggleGroup, createMediaPlayer, createBusyOverlay, createAccordion, createSwitch, createNavbar] = await Promise.all([
                loadImage(quote.scene), loadImage(quotationIcon), openImageLibrary(controller.signal),
                loader.get('ui.icons'), loader.get('ui.dialog.alert'), loader.get('ui.toggle.group'), loader.get('ui.media.player'),
                loader.get('ui.busy.overlay'), loader.get('ui.accordion'), loader.get('ui.switch'), loader.get('ui.navbar'),
            ]);
            const restored = card
                ? await resolveCardImages(quote, card.design, card.unavailableAssets ?? [], { background: categoryImage, icon: appIcon })
                : null;
            if (card?.design.video?.audioTracks.length) {
                ({ tracks: restored.tracks } = await loadAccountMusic(controller.signal));
            }
            editor = createEditor(quote, categoryImage, appIcon, library, createIcon, alert, createModal, createToggleGroup,
                createMediaPlayer, createBusyOverlay, createAccordion, createSwitch, { card, restored,
                    onSaved: saved => { if (saved.id === originalId) onSaved?.(saved); } });
            modal = createModal({
                title: card ? 'Edit Quote Card' : 'Create Quote Card', content: editor.content, size: 'full', className: 'quote-image-editor-modal',
                draggable: false, workspaceBridge: false, autoBusy: false,
                closeWhileBusy: true, escapeCloseWhileBusy: true,
                initialFocus: '[data-change-quote]',
                onClose: close,
            });
            const titleBlock = modal.refs.headerActions.closest('.ui-modal-header').querySelector('.ui-modal-title-block');
            const host = document.createElement('div');
            titleBlock.append(host);
            menu = mountQuoteCardMenu(host, createNavbar, createModal, editor, nextCard => {
                replacement = { card: nextCard, ...(!nextCard ? editor.quoteSource() : {}),
                    onSaved: nextCard?.id === originalId ? onSaved : undefined };
                void modal.close();
            });
            editor.bindVideoBusy(message => modal.setBusy(Boolean(message), { message }));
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
