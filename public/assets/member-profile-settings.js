import { prepareHelpers } from './helpers-ui.js?v=0.21.345-navbar';

const handlePattern = /^[a-z0-9][a-z0-9_-]{1,28}[a-z0-9]$/i;
let nextHandleFieldId = 0;

function element(tag, text = '') {
    const node = document.createElement(tag);
    node.textContent = text;
    return node;
}

export async function openMemberProfileSettings({ fromPublicPage = false } = {}) {
    const loader = await prepareHelpers('ui.action.modal');
    const [createModal, { createIcon }, createToggle] = await Promise.all([
        loader.get('ui.action.modal'), loader.get('ui.icons'), loader.get('ui.toggle.button'),
    ]);
    const fieldset = element('fieldset');
    fieldset.className = 'quotation-member-profile';
    const note = element('p', 'Set your profile page to Public to make it visible to everyone. Published collections remain visible in the Collections directory.');
    const status = element('p');
    status.setAttribute('role', 'status');
    const retry = element('button', 'Retry');
    retry.type = 'button';
    retry.className = 'ui-button';
    retry.hidden = true;
    const fields = element('div');
    fields.className = 'quotation-member-profile-fields';
    fields.hidden = true;

    const visibility = element('div');
    visibility.className = 'quotation-member-profile-visibility';
    const visibilityControl = element('span');
    visibility.append(element('span', 'Public Profile Page'), visibilityControl);
    const visibilityToggle = createToggle(visibilityControl, {
        label: 'Private', ariaLabel: 'Public Profile Page', size: 'sm', leadingDot: true,
        onChange({ pressed }) {
            renderVisibility(pressed);
        },
    });
    const visibilityLabel = visibilityControl.querySelector('.ui-toggle-button__label');
    const handle = element('input');
    handle.className = 'ui-input';
    handle.autocomplete = 'off';
    handle.spellcheck = false;
    const handleLabel = element('label');
    const handleTitle = element('span', 'Public handle');
    const handleField = element('span');
    handleField.className = 'quotation-member-handle-field';
    const indicator = element('span');
    indicator.className = 'quotation-member-handle-indicator';
    indicator.setAttribute('aria-hidden', 'true');
    indicator.hidden = true;
    const checkIcon = createIcon('actions.check', { size: 18, decorative: true });
    const warningIcon = createIcon('status.warning', { size: 18, decorative: true });
    const spinner = element('span');
    spinner.className = 'quotation-member-handle-spinner';
    const indicatorIcons = { available: checkIcon, checking: spinner, invalid: warningIcon, error: warningIcon };
    handleField.append(handle, indicator);
    handleLabel.append(handleTitle, handleField);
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
    fields.append(visibility, handleLabel, bioLabel, pinnedLabel, share);
    fieldset.append(note, status, retry, fields);
    fieldset.setAttribute('aria-label', 'Public profile settings');
    const lifetime = new AbortController();
    let modal;
    let save;
    let savedHandle = '';
    let checkTimer;
    let handleCheck;

    function renderVisibility(isPublic) {
        visibilityToggle.setPressed(isPublic);
        visibilityLabel.textContent = isPublic ? 'Public' : 'Private';
        updateHandle();
    }

    function setHandleStatus(state, message = '') {
        handleStatus.textContent = message;
        indicator.dataset.state = state;
        indicator.hidden = state === '';
        indicator.title = message;
        indicator.replaceChildren(indicatorIcons[state] ?? '');
        handle.setAttribute('aria-invalid', String(state === 'invalid'));
        save.disabled = state === 'invalid' || state === 'checking';
    }

    function cancelHandleCheck() {
        clearTimeout(checkTimer);
        handleCheck?.abort();
    }

    function updateHandle() {
        cancelHandleCheck();
        const isPublic = visibilityToggle.getPressed();
        const raw = handle.value.trim();
        const candidate = raw.replace(/^@/, '');
        const valid = handlePattern.test(candidate);
        const draft = candidate.toLowerCase();
        handlePreview.hidden = !valid;
        handlePreview.textContent = valid ? new URL(`/@${draft}`, location.origin).href : '';
        share.hidden = !isPublic || !link.value || draft !== savedHandle;

        if (!valid) {
            if (!raw && !isPublic) {
                setHandleStatus('');
            } else {
                setHandleStatus('invalid', raw ? 'Enter a handle that follows the format below.' : 'Enter a handle to make your profile public.');
            }
            return;
        }
        if (draft === savedHandle) {
            setHandleStatus('available', 'This is your current handle.');
            return;
        }

        const request = new AbortController();
        handleCheck = request;
        setHandleStatus('checking', 'Checking availability…');
        checkTimer = setTimeout(async () => {
            try {
                const response = await fetch(`/?action=account-public-handle-check&handle=${encodeURIComponent(draft)}`, {
                    headers: { Accept: 'application/json' }, cache: 'no-store', signal: request.signal,
                });
                if (!response.ok) throw new Error('Handle availability check failed.');
                const result = await response.json();
                if (request.signal.aborted) return;
                if (result.available === true) {
                    setHandleStatus('available', 'Handle is available.');
                } else if (result.available === false) {
                    setHandleStatus('invalid', 'That handle is already in use.');
                } else {
                    throw new Error('Handle availability check returned an invalid response.');
                }
            } catch {
                if (!request.signal.aborted) setHandleStatus('error', 'Could not check availability. Saving will check it again.');
            }
        }, 300);
    }

    handle.addEventListener('input', updateHandle);

    function show(profile) {
        savedHandle = profile.handle ?? '';
        handle.value = savedHandle;
        bio.value = profile.bio ?? '';
        pinned.replaceChildren(new Option('No pinned collection', ''));
        for (const collection of profile.published_collections) {
            pinned.add(new Option(collection.title, String(collection.id)));
        }
        pinned.value = String(profile.pinned_collection_id ?? '');
        link.value = profile.profile_url ? new URL(profile.profile_url, location.origin).href : '';
        renderVisibility(profile.profile_enabled);
    }
    async function saveProfile() {
        if (save.disabled) return;
        const token = document.querySelector('meta[name="csrf-token"]')?.content;
        if (!token) {
            status.textContent = 'Sign in again to update your public profile.';
            return;
        }
        const body = new URLSearchParams({
            profile_enabled: visibilityToggle.getPressed() ? '1' : '0',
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
                setHandleStatus('invalid', result.error || 'That handle is already in use.');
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
                visibilityToggle.destroy();
                modal.destroy();
                resolve();
            },
        });
        save = modal.refs.footer.querySelector('.quotation-member-profile-save');
        save.disabled = true;
        if (modal.open() === false) {
            visibilityToggle.destroy();
            modal.destroy();
            reject(new Error('The profile editor did not open.'));
            return;
        }
        void load();
    });
}
