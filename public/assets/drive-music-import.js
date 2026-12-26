const page = document.querySelector('#drive-music-import');
const pick = document.querySelector('#pick');
const status = document.querySelector('#import-status');
const driveScope = 'https://www.googleapis.com/auth/drive.file';
const channelId = location.hash.slice(1);
const config = JSON.parse(page.dataset.config);
const { kind } = config;
const music = kind === 'music';
const video = kind === 'video';
const background = kind === 'background';
const fileType = background ? 'image or video' : video ? 'video' : music ? 'MP3' : 'image';
const imageTypes = ['image/jpeg', 'image/png', 'image/webp'];
const videoTypes = ['video/mp4', 'video/webm', 'video/quicktime'];
const mimeTypes = background ? [...imageTypes, ...videoTypes] : video ? videoTypes : music ? ['audio/mpeg'] : imageTypes;

function loadScript(src) {
    return new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = src;
        script.onload = resolve;
        script.onerror = () => reject(new Error('Google’s libraries could not load. Try reopening Drive import.'));
        document.head.append(script);
    });
}

async function downloadFile(id, token, maxBytes) {
    const endpoint = new URL('https://www.googleapis.com/drive/v3/files/' + encodeURIComponent(id));
    const options = { headers: { Authorization: 'Bearer ' + token }, cache: 'no-store' };
    endpoint.searchParams.set('fields', 'name,size,mimeType,capabilities(canDownload)');
    const details = await fetch(endpoint, options);
    if (!details.ok) throw new Error(`Drive did not provide details for this file. Try again or choose another ${fileType}.`);
    const metadata = await details.json();
    const size = Number(metadata.size);
    const extension = background ? /\.(?:jpe?g|png|webp|mp4|webm|mov)$/i : video ? /\.(?:mp4|webm|mov)$/i : music ? /\.mp3$/i : /\.(?:jpe?g|png|webp)$/i;
    if (!metadata.capabilities?.canDownload || !mimeTypes.includes(metadata.mimeType)
        || typeof metadata.name !== 'string' || !extension.test(metadata.name)) {
        throw new Error(`Choose a downloadable ${fileType} in a supported format.`);
    }
    const limit = background && metadata.mimeType.startsWith('image/') ? config.imageMaxBytes : maxBytes;
    if (!Number.isSafeInteger(size) || size <= 0 || size > limit) {
        throw new Error(`Choose a non-empty ${fileType} file up to ${limit / 1_000_000} MB.`);
    }
    endpoint.search = '?alt=media';
    const media = await fetch(endpoint, options);
    if (!media.ok || !media.body) throw new Error(`The selected file could not be downloaded from Drive. Try again or choose another ${fileType}.`);

    const reader = media.body.getReader();
    const parts = [];
    let length = 0;
    try {
        for (;;) {
            const { done, value } = await reader.read();
            if (done) break;
            length += value.byteLength;
            if (length > size) throw new Error(`The download did not match the file size reported by Drive. Try again or choose another ${fileType}.`);
            parts.push(value);
        }
    } finally {
        await reader.cancel().catch(() => {});
        reader.releaseLock();
    }
    if (length !== size) throw new Error(`The download did not match the file size reported by Drive. Try again or choose another ${fileType}.`);
    return new File(parts, metadata.name, { type: metadata.mimeType });
}

async function setup() {
    if (window.top === window || !/^[a-f0-9-]{36}$/.test(channelId) || typeof BroadcastChannel !== 'function') {
        throw new Error(music ? 'Open Drive import from your Background music playlist.' : 'Open Drive import from a media editor.');
    }
    const channel = new BroadcastChannel((music ? 'quotes-drive-music-' : 'quotes-drive-image-') + channelId);
    const { clientId, browserKey, projectNumber, maxBytes, loginHint } = config;
    let finished = false;
    function finish(result) {
        if (finished) return;
        finished = true;
        pick.disabled = true;
        channel.postMessage(result);
        channel.close();
    }
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !pick.disabled && !event.defaultPrevented) {
            event.preventDefault();
            finish({ type: 'cancel' });
        }
    });
    window.addEventListener('pagehide', () => finish({ type: 'cancel' }), { once: true });
    try {
        await bindPicker({ channel, clientId, browserKey, projectNumber, maxBytes, loginHint, finish });
    } catch (error) {
        finish({ type: 'cancel', error: error.message || 'Drive import is temporarily unavailable.' });
    }
}

async function bindPicker({ channel, clientId, browserKey, projectNumber, maxBytes, loginHint, finish }) {
    await Promise.all([
        loadScript('https://apis.google.com/js/api.js'),
        loadScript('https://accounts.google.com/gsi/client'),
    ]);
    await new Promise((resolve, reject) => {
        const failed = () => reject(new Error('Google Picker could not initialize. Try reopening Drive import.'));
        window.gapi.load('picker', { callback: resolve, onerror: failed, timeout: 10_000, ontimeout: failed });
    });
    const api = window.google.picker;
    const oauth = window.google.accounts.oauth2;
    const fail = error => finish({ type: 'cancel', error });
    const client = oauth.initTokenClient({
        client_id: clientId,
        scope: driveScope,
        prompt: '',
        ...(loginHint ? { login_hint: loginHint } : {}),
        include_granted_scopes: false,
        error_callback: ({ type } = {}) => {
            const messages = {
                popup_closed: 'The Google authorization window closed before returning a response. Try importing again. (popup_closed)',
                popup_failed_to_open: 'The Google authorization window could not open. Allow pop-ups for this site and try again. (popup_failed_to_open)',
            };
            fail(messages[type] ?? 'Google authorization did not complete. Try importing again.');
        },
        callback: result => {
            if (result.error || !result.access_token || !oauth.hasGrantedAllScopes(result, driveScope)) {
                fail('Drive access was not granted. No file was added.');
                return;
            }
            let token = result.access_token;
            try {
                const accepted = mimeTypes.join(',');
                const view = new api.DocsView(api.ViewId.DOCS).setMimeTypes(accepted).setMode(api.DocsViewMode.LIST);
                const builder = new api.PickerBuilder().addView(view).setSelectableMimeTypes(accepted).setMaxItems(1)
                    .hideTitleBar().enableFeature(api.Feature.NAV_HIDDEN)
                    .setAppId(projectNumber).setDeveloperKey(browserKey).setOAuthToken(token).setOrigin(window.top.location.origin)
                    .setCallback(async response => {
                        const action = response[api.Response.ACTION];
                        if (!token || (api.Action.LOADED && action === api.Action.LOADED)) return;
                        const selectedToken = token;
                        token = '';
                        try {
                            if (action === api.Action.CANCEL) {
                                finish({ type: 'cancel' });
                                return;
                            }
                            const selected = response[api.Response.DOCUMENTS]?.[0];
                            const id = selected?.[api.Document.ID];
                            if (action !== api.Action.PICKED || !id) throw new Error('Google Picker did not return a file. Try choosing a file again.');
                            channel.postMessage({ type: 'selected', name: selected[api.Document.NAME] });
                            const file = await downloadFile(id, selectedToken, maxBytes);
                            finish({ type: music ? 'save-mp3' : 'save-image', file });
                        } catch (error) {
                            fail(error instanceof TypeError
                                ? 'Could not connect to Google Drive. Check your connection and try again.'
                                : error.message || `The ${fileType} file could not be imported. Try again.`);
                        } finally {
                            picker.dispose();
                        }
                    });
                const { clientWidth, clientHeight } = document.documentElement;
                if (clientWidth >= 566 && clientHeight >= 350) {
                    builder.setSize(Math.min(clientWidth, 1051), Math.min(clientHeight, 650));
                }
                const picker = builder.build();
                page.hidden = true;
                picker.setVisible(true);
            } catch {
                token = '';
                fail('Google Picker could not open. Try importing again.');
            }
        },
    });
    pick.addEventListener('click', () => {
        status.textContent = 'Waiting for Google authorization…';
        pick.disabled = true;
        try {
            client.requestAccessToken();
        } catch {
            fail('Google authorization could not open. Try importing again.');
        }
    });
    status.textContent = '';
    pick.disabled = false;
    channel.postMessage({ type: 'ready' });
}

setup().catch(error => { status.textContent = error.message || 'Drive import is temporarily unavailable.'; });
