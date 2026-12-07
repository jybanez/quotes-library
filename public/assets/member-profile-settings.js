import { prepareHelpers } from './helpers-ui.js?v=535.2';

const handlePattern = /^[a-z0-9][a-z0-9_-]{1,28}[a-z0-9]$/i;
let nextHandleFieldId = 0;

function element(tag, text = '') {
    const node = document.createElement(tag);
    node.textContent = text;
    return node;
}

export async function openMemberProfileSettings({ fromPublicPage = false } = {}) {
    const loader = await prepareHelpers('ui.action.modal');
    const createModal = await loader.get('ui.action.modal');
    const fieldset = element('fieldset');
    fieldset.className = 'quotation-member-profile';
    const note = element('p', 'Your profile is private until you enable it. Published collections remain visible in the Collections directory.');
    const status = element('p');
    status.setAttribute('role', 'status');
    const retry = element('button', 'Retry');
    retry.type = 'button';
    retry.className = 'ui-button';
    retry.hidden = true;
    const fields = element('div');
    fields.className = 'quotation-member-profile-fields';
    fields.hidden = true;

    const enabled = element('input');
    enabled.type = 'checkbox';
    const enabledLabel = element('label');
    enabledLabel.className = 'quotation-member-profile-checkbox';
    enabledLabel.append(enabled, element('span', 'Show my public profile'));
    const handle = element('input');
    handle.className = 'ui-input';
    handle.autocomplete = 'off';
    handle.spellcheck = false;
    const handleLabel = element('label');
    const handleTitle = element('span', 'Public handle');
    handleLabel.append(handleTitle, handle);
    const hint = element('small', 'Use 3–30 letters, digits, hyphens or underscores. Begin and end with a letter or digit.');
    const fieldId = `member-handle-${++nextHandleFieldId}`;
    handleTitle.id = `${fieldId}-title`;
    hint.id = `${fieldId}-hint`;
    const handleStatus = element('small');
    handleStatus.id = `${fieldId}-status`;
    handleStatus.className = 'quotation-member-handle-status';
    handleStatus.setAttribute('role', 'status');
    const handlePreview = element('small');
    handlePreview.id = `${fieldId}-preview`;
    handlePreview.hidden = true;
    handlePreview.className = 'quotation-member-handle-preview';
    handle.setAttribute('aria-labelledby', handleTitle.id);
    handle.setAttribute('aria-describedby', `${hint.id} ${handlePreview.id} ${handleStatus.id}`);
    handleLabel.append(handlePreview, hint, handleStatus);
    const bio = element('textarea');
    bio.className = 'ui-input';
    bio.rows = 3;
    bio.maxLength = 280;
    const bioLabel = element('label', 'Bio (optional)');
    bioLabel.append(bio);
    const pinned = element('select');
    pinned.className = 'ui-input';
    const pinnedLabel = element('label', 'Pinned collection (optional)');
    pinnedLabel.append(pinned);
    const link = element('input');
    link.className = 'ui-input';
    link.readOnly = true;
    link.addEventListener('focus', () => link.select());
    const linkLabel = element('label', 'Public profile URL');
    linkLabel.append(link);
    const copy = element('button', 'Copy link');
    copy.className = 'ui-button';
    copy.type = 'button';
    const share = element('div');
    share.className = 'quotation-member-profile-share';
    share.append(linkLabel, copy);
    share.hidden = true;
    fields.append(enabledLabel, handleLabel, bioLabel, pinnedLabel, share);
    fieldset.append(note, status, retry, fields);
    fieldset.setAttribute('aria-label', 'Public profile settings');
    const lifetime = new AbortController();
    let modal;
    let save;
    let savedHandle = '';
    let checkTimer;
    let handleCheck;

    function setHandleStatus(message, { invalid = false, pending = false } = {}) {
        handleStatus.textContent = message;
        handle.setAttribute('aria-invalid', String(invalid));
        save.disabled = invalid || pending;
    }

    function cancelHandleCheck() {
        clearTimeout(checkTimer);
        handleCheck?.abort();
    }

    function updateHandle() {
        cancelHandleCheck();
        const raw = handle.value.trim();
        const candidate = raw.replace(/^@/, '');
        const valid = handlePattern.test(candidate);
        const draft = candidate.toLowerCase();
        handlePreview.hidden = !valid;
        handlePreview.textContent = valid ? new URL(`/@${draft}`, location.origin).href : '';
        share.hidden = !enabled.checked || !link.value || draft !== savedHandle;

        if (!valid) {
            if (!raw && !enabled.checked) {
                setHandleStatus('');
            } else {
                setHandleStatus(raw ? 'Enter a handle that follows the format above.' : 'Enter a handle to enable your profile.',
                    { invalid: true });
            }
            return;
        }
        if (draft === savedHandle) {
            setHandleStatus('This is your current handle.');
            return;
        }

        const request = new AbortController();
        handleCheck = request;
        setHandleStatus('Checking availability…', { pending: true });
        checkTimer = setTimeout(async () => {
            try {
                const response = await fetch(`/?action=account-public-handle-check&handle=${encodeURIComponent(draft)}`, {
                    headers: { Accept: 'application/json' }, cache: 'no-store', signal: request.signal,
                });
                if (!response.ok) throw new Error('Handle availability check failed.');
                const result = await response.json();
                if (request.signal.aborted) return;
                if (result.available === true) {
                    setHandleStatus('Handle is available.');
                } else if (result.available === false) {
                    setHandleStatus('That handle is already in use.', { invalid: true });
                } else {
                    throw new Error('Handle availability check returned an invalid response.');
                }
            } catch {
                if (!request.signal.aborted) setHandleStatus('Could not check availability. Saving will check it again.');
            }
        }, 300);
    }

    handle.addEventListener('input', updateHandle);
    enabled.addEventListener('change', updateHandle);

    function show(profile) {
        enabled.checked = profile.profile_enabled;
        savedHandle = profile.handle ?? '';
        handle.value = savedHandle;
        bio.value = profile.bio ?? '';
        pinned.replaceChildren(new Option('No pinned collection', ''));
        for (const collection of profile.published_collections) {
            pinned.add(new Option(collection.title, String(collection.id)));
        }
        pinned.value = String(profile.pinned_collection_id ?? '');
        link.value = profile.profile_url ? new URL(profile.profile_url, location.origin).href : '';
        updateHandle();
    }
    async function saveProfile() {
        if (save.disabled) return;
        const token = document.querySelector('meta[name="csrf-token"]')?.content;
        if (!token) {
            status.textContent = 'Sign in again to update your public profile.';
            return;
        }
        const body = new URLSearchParams({
            profile_enabled: enabled.checked ? '1' : '0',
            handle: handle.value.trim(),
            bio: bio.value.trim(),
            pinned_collection_id: pinned.value,
        });
        fieldset.disabled = true;
        status.textContent = '';
        modal.setBusy(true, { message: 'Saving public profile…' });
        try {
            const response = await fetch('/?action=account-public-profile', {
                method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-Token': token },
                body, signal: lifetime.signal,
            });
            const result = await response.json();
            if (response.status === 409 && !lifetime.signal.aborted) {
                setHandleStatus(result.error || 'That handle is already in use.', { invalid: true });
                return;
            }
            if (!response.ok) throw Error(result.error || 'Public profile settings could not be saved.');
            if (lifetime.signal.aborted) return;
            if (result.profile_enabled) {
                location.assign('/@' + encodeURIComponent(result.handle));
                return;
            }
            if (fromPublicPage) {
                location.assign('/');
                return;
            }
            show(result);
            status.textContent = 'Public profile saved.';
        } catch (error) {
            if (!lifetime.signal.aborted) status.textContent = error.message || 'Public profile settings could not be saved.';
        } finally {
            fieldset.disabled = false;
            if (!lifetime.signal.aborted) {
                modal.setBusy(false);
                (save.disabled ? handle : save).focus({ preventScroll: true });
            }
        }
    }
    copy.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(link.value);
            status.textContent = 'Profile link copied.';
        } catch {
            link.focus();
            status.textContent = 'Could not copy automatically. Copy the selected link.';
        }
    });

    async function load() {
        retry.hidden = true;
        status.textContent = 'Loading profile settings…';
        try {
            const response = await fetch('/?action=account-public-profile', {
                headers: { Accept: 'application/json' }, cache: 'no-store', signal: lifetime.signal,
            });
            const result = await response.json();
            if (!response.ok) throw Error(result.error || 'Public profile settings could not load.');
            if (lifetime.signal.aborted) return;
            show(result);
            fields.hidden = false;
            status.textContent = '';
        } catch (error) {
            if (lifetime.signal.aborted) return;
            status.textContent = error.message || 'Public profile settings could not load.';
            retry.hidden = false;
        }
    }
    retry.addEventListener('click', () => { void load(); });
    return new Promise((resolve, reject) => {
        modal = createModal({
            title: 'Edit profile',
            content: fieldset,
            size: 'sm',
            workspaceBridge: false,
            autoBusy: false,
            actions: [
                { id: 'close', label: 'Close' },
                { id: 'save', label: 'Save', variant: 'primary', className: 'quotation-member-profile-save',
                    closeOnClick: false, onClick: saveProfile },
            ],
            onClose() {
                lifetime.abort();
                cancelHandleCheck();
                modal.destroy();
                resolve();
            },
        });
        save = modal.refs.footer.querySelector('.quotation-member-profile-save');
        save.disabled = true;
        if (modal.open() === false) {
            modal.destroy();
            reject(new Error('The profile editor did not open.'));
            return;
        }
        void load();
    });
}
