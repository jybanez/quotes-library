const page = document.querySelector('#drive-music-import');
const pick = document.querySelector('#pick');
const status = document.querySelector('#import-status');
const driveScope = 'https://www.googleapis.com/auth/drive.file';
const channelId = location.hash.slice(1);

function loadScript(src) {
    return new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = src;
        script.onload = resolve;
        script.onerror = () => reject(new Error('Google’s libraries could not load. Try reopening Drive import.'));
        document.head.append(script);
    });
}

async function downloadMp3(id, token, maxBytes) {
    const endpoint = new URL('https://www.googleapis.com/drive/v3/files/' + encodeURIComponent(id));
    const options = { headers: { Authorization: 'Bearer ' + token }, cache: 'no-store' };
    endpoint.searchParams.set('fields', 'name,size,mimeType,capabilities(canDownload)');
    const details = await fetch(endpoint, options);
    if (!details.ok) throw new Error('Drive did not provide details for this file.');
    const metadata = await details.json();
    const size = Number(metadata.size);
    if (!metadata.capabilities?.canDownload || metadata.mimeType !== 'audio/mpeg'
        || typeof metadata.name !== 'string' || !/\.mp3$/i.test(metadata.name)) {
        throw new Error('Choose a downloadable MP3 file.');
    }
    if (!Number.isSafeInteger(size) || size <= 0 || size > maxBytes) {
        throw new Error(`Choose a non-empty MP3 file up to ${maxBytes / 1_000_000} MB.`);
    }
    endpoint.search = '?alt=media';
    const media = await fetch(endpoint, options);
    if (!media.ok || !media.body) throw new Error('The selected file could not be downloaded from Drive.');

    const reader = media.body.getReader();
    const parts = [];
    let length = 0;
    try {
        for (;;) {
            const { done, value } = await reader.read();
            if (done) break;
            length += value.byteLength;
            if (length > size) throw new Error('The download did not match the file size reported by Drive.');
            parts.push(value);
        }
    } finally {
        await reader.cancel().catch(() => {});
        reader.releaseLock();
    }
    if (length !== size) throw new Error('The download did not match the file size reported by Drive.');
    return new File(parts, metadata.name, { type: 'audio/mpeg' });
}

function sendToPlaylist(channel, file) {
    return new Promise((resolve, reject) => {
        const request = crypto.randomUUID();
        const onResult = ({ data }) => {
            if (data?.type !== 'result' || data.request !== request) return;
            clearTimeout(timeout);
            channel.removeEventListener('message', onResult);
            if (data.saved) resolve();
            else reject(new Error(data.error || 'The MP3 could not be saved.'));
        };
        const timeout = setTimeout(() => {
            channel.removeEventListener('message', onResult);
            reject(new Error('Check your Background music playlist to see whether the MP3 was saved.'));
        }, 120_000);
        channel.addEventListener('message', onResult);
        channel.postMessage({ type: 'save-mp3', request, file });
    });
}

async function setup() {
    const close = document.querySelector('#close-import');
    close.addEventListener('click', () => window.close());
    if (!/^[a-f0-9-]{36}$/.test(channelId) || typeof BroadcastChannel !== 'function') {
        throw new Error('Open Drive import from your Background music playlist.');
    }
    const channel = new BroadcastChannel('quotes-drive-music-' + channelId);
    const { clientId, browserKey, projectNumber, maxBytes } = JSON.parse(page.dataset.config);
    let finished = false;
    function finish(text, cancel = true) {
        if (finished) return;
        finished = true;
        pick.disabled = true;
        if (cancel) channel.postMessage({ type: 'cancel' });
        channel.close();
        status.textContent = text;
    }
    window.addEventListener('pagehide', () => finish(''), { once: true });
    try {
        await bindPicker({ channel, clientId, browserKey, projectNumber, maxBytes, finish });
    } catch (error) {
        finish(error.message || 'Drive import is temporarily unavailable.');
    }
}

async function bindPicker({ channel, clientId, browserKey, projectNumber, maxBytes, finish }) {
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
    const client = oauth.initTokenClient({
        client_id: clientId,
        scope: driveScope,
        include_granted_scopes: false,
        error_callback: () => finish('Google authorization was closed or could not open. To try again, reopen Drive import from Background music.'),
        callback: result => {
            if (result.error || !result.access_token || !oauth.hasGrantedAllScopes(result, driveScope)) {
                finish('Drive access was not granted. No track was added.');
                return;
            }
            let token = result.access_token;
            try {
                const view = new api.DocsView(api.ViewId.DOCS).setMimeTypes('audio/mpeg').setMode(api.DocsViewMode.LIST);
                const picker = new api.PickerBuilder().addView(view).setSelectableMimeTypes('audio/mpeg').setMaxItems(1)
                    .setAppId(projectNumber).setDeveloperKey(browserKey).setOAuthToken(token).setOrigin(location.origin)
                    .setCallback(async response => {
                        const action = response[api.Response.ACTION];
                        if (!token || (api.Action.LOADED && action === api.Action.LOADED)) return;
                        const selectedToken = token;
                        token = '';
                        try {
                            if (action === api.Action.CANCEL) {
                                finish('No file selected.');
                                return;
                            }
                            const id = response[api.Response.DOCUMENTS]?.[0]?.[api.Document.ID];
                            if (action !== api.Action.PICKED || !id) throw new Error('Google Picker did not return an MP3.');
                            status.textContent = 'Downloading the MP3 from Drive…';
                            const file = await downloadMp3(id, selectedToken, maxBytes);
                            status.textContent = 'Saving the MP3 to your playlist…';
                            await sendToPlaylist(channel, file);
                            finish('MP3 saved to Background music. You can close this window.', false);
                        } catch (error) {
                            finish(error.message || 'The MP3 could not be imported.');
                        } finally {
                            picker.dispose();
                        }
                    }).build();
                picker.setVisible(true);
            } catch {
                token = '';
                finish('Google Picker could not open. Reopen Drive import to try again.');
            }
        },
    });
    pick.addEventListener('click', () => {
        status.textContent = 'Waiting for Google authorization…';
        pick.disabled = true;
        try {
            client.requestAccessToken();
        } catch {
            finish('Google authorization could not open. Reopen Drive import to try again.');
        }
    });
    status.textContent = '';
    pick.disabled = false;
}

setup().catch(error => { status.textContent = error.message || 'Drive import is temporarily unavailable.'; });
