import { prepareHelpers } from './helpers-ui.js?v=0.21.344-navbar';
import { openSavedImages } from './customer-image-library.js?v=saved-cards-helper344';
import { startGoogleSignIn } from './google-auth.js?v=1';
import { openMemberProfileSettings } from './member-profile-settings.js?v=0.21.344-navbar';

function initials({ name, email }) {
    const words = (name.trim() || email.split('@')[0]).split(/\s+/u);
    return words.slice(0, 2).map(word => Array.from(word)[0] || '').join('').toUpperCase();
}

function avatarUrl(version) {
    if (!version) return '';
    const url = new URL('/', location.origin);
    url.searchParams.set('action', 'account-avatar');
    url.searchParams.set('v', version);
    return url.href;
}

async function validateAvatar(file) {
    if (file.size > 2 * 1024 * 1024) {
        return 'The photo you selected exceeds the 2 MB file size limit. Please choose a photo that is 2 MB or smaller.';
    }

    const formatError = 'Choose a JPEG, PNG, or WebP photo under 16 megapixels.';
    try {
        const header = String.fromCharCode(...new Uint8Array(await file.slice(0, 12).arrayBuffer()));
        const jpeg = header.startsWith('\xff\xd8\xff');
        const png = header.startsWith('\x89PNG\r\n\x1a\n');
        const webp = header.startsWith('RIFF') && header.slice(8) === 'WEBP';
        if (!jpeg && !png && !webp) return formatError;

        const image = await createImageBitmap(file);
        const pixels = image.width * image.height;
        image.close();
        return pixels > 16_000_000 ? formatError : '';
    } catch {
        return 'The photo could not be opened.';
    }
}

async function requestAccount(action, values = {}) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!token) throw new Error('The account request is missing its session token.');
    const body = new FormData();
    for (const [name, value] of Object.entries(values)) body.set(name, value);
    const response = await fetch('/?action=' + action, {
        method: 'POST', headers: { 'X-CSRF-Token': token }, body,
    });
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.error || 'Request returned HTTP ' + response.status + '.');
    return result;
}

const accountMenuIcons = {
    dashboard: 'navigation.dashboard',
    'manage-account': 'people.profile',
    'account-update': 'people.profile',
    'password-change': 'actions.lock',
    'my-page': 'navigation.home',
    'media-storage': 'media.image',
    'saved-images': 'media.image',
    billing: 'navigation.voucher',
    logout: 'navigation.arrow-right',
};

export function accountMenu(account, { reportError, onLogout, menuItems, createIcon }) {
    const icon = document.createElement('span');
    icon.className = 'quotes-account-initials';
    icon.setAttribute('aria-hidden', 'true');
    function renderAvatar(target) {
        if (!account.avatarVersion) {
            target.textContent = initials(account);
            return;
        }
        const photo = document.createElement('img');
        photo.src = avatarUrl(account.avatarVersion);
        photo.alt = '';
        target.replaceChildren(photo);
    }
    renderAvatar(icon);
    const changePassword = { id: 'password-change', label: 'Change Password' };
    const logout = { id: 'logout', label: 'Logout', danger: true };
    const mediaStorage = menuItems?.find(item => item.id === 'media-storage');
    const billing = menuItems?.find(item => item.id === 'billing');
    const canUpgrade = Boolean(menuItems) && account.canUpgrade;
    const canManageSubscription = Boolean(billing?.path) && account.canManageSubscription;
    const action = {
        id: 'account', label: 'Account menu', icon: icon.outerHTML, iconOnly: true,
        mobileCollapse: false, className: 'quotes-account-avatar',
        menuItems: (menuItems ? [
            ...menuItems.filter(item => item.id === 'manage-account'),
            changePassword,
            { id: 'my-page', label: 'My Page', path: account.memberProfilePath, className: 'quotes-account-menu-section' },
            ...(mediaStorage ? [mediaStorage] : []),
            ...menuItems.filter(item => !['manage-account', 'media-storage'].includes(item.id)),
            { ...logout, className: 'quotes-account-menu-section' },
        ] : [
            { id: 'dashboard', label: 'Dashboard' },
            { id: 'account-update', label: 'Manage Account' },
            ...(Number.isSafeInteger(account.mediaQuotaBytes) ? [{ id: 'saved-images', label: 'Saved images' }] : []),
            changePassword,
            logout,
        ]).map(item => ({
            ...item,
            icon: createIcon(accountMenuIcons[item.id], { size: 16, decorative: true }).outerHTML,
        })),
    };
    let busy = false;

    async function onActionMenuSelect(parent, item) {
        if (parent.id !== action.id || busy) return;
        if (item.id === 'dashboard') {
            location.assign(account.dashboard);
            return;
        }
        busy = true;
        reportError('');
        try {
            if (item.id === 'my-page') {
                await openMemberProfileSettings();
                return;
            }
            if (item.id === 'saved-images') {
                await openSavedImages();
                return;
            }
            if (item.id === 'logout') {
                await requestAccount('logout');
                onLogout();
                return;
            }
            const editName = item.id === 'account-update';
            const component = editName ? 'ui.form.modal' : 'ui.form.modal.change.password';
            const loader = await prepareHelpers(component);
            const createModal = await loader.get(component);
            await new Promise(resolve => {
                let avatarCheck;
                const modal = createModal({
                    title: item.label,
                    size: 'sm',
                    workspaceBridge: false,
                    ...(editName ? {
                        submitLabel: 'Save',
                        extraActions: ['linked', 'unlinked'].includes(account.googleConnection) ? [{
                            id: 'google-connection',
                            label: account.googleConnection === 'linked' ? 'Disconnect Google' : 'Link Google account',
                            variant: 'secondary',
                            className: 'quotation-google-connection is-footer-split-start',
                            icon: '<img src="/assets/google-sign-in.svg" alt="" width="14" height="14">',
                            async onClick() {
                                try {
                                    await startGoogleSignIn(account.googleConnection === 'linked' ? 'unlink' : 'link');
                                } catch (error) {
                                    googleFeedback.textContent = error.message;
                                }
                                return false;
                            },
                        }] : [],
                        async onChange({ avatar }, context) {
                            if (context.changedFieldName !== 'avatar') return;
                            const check = avatar instanceof File ? validateAvatar(avatar) : undefined;
                            avatarCheck = check;
                            const error = await check;
                            if (error && avatarCheck === check && modal.getState().open) {
                                modal.setValues({ avatar: null });
                                try {
                                    const alerts = await prepareHelpers('ui.dialog.alert');
                                    const alert = await alerts.get('ui.dialog.alert');
                                    if (avatarCheck === check && modal.getState().open) {
                                        await alert(error, { title: 'Invalid profile photo', variant: 'danger', workspaceBridge: false });
                                    }
                                } catch (error) {
                                    reportError(error.message);
                                    console.error('Quotes avatar alert:', error);
                                }
                            }
                        },
                        rows: [
                            [{ type: 'avatar', name: 'avatar', span: 2, accept: 'image/jpeg,image/png,image/webp',
                                previewUrl: avatarUrl(account.avatarVersion), previewAlt: 'Profile photo',
                                placeholderText: initials(account), emptyText: 'JPEG, PNG or WebP, up to 2 MB.' }],
                            [{ type: 'input', input: 'text', name: 'full_name', label: 'Display Name',
                                value: account.name, autocomplete: 'nickname', required: true, maxLength: 150 }],
                            [{ type: 'input', input: 'email', name: 'email', label: 'Sign-in email',
                                value: account.email, readonly: true }],
                            ...(account.googleConnection === 'linked' ? [[{
                                type: 'input', input: 'text', name: 'google_connection', label: 'Google sign-in',
                                value: 'Connected', readonly: true,
                            }]] : []),
                            [{ type: 'input', input: 'text', name: 'current_plan', label: 'Current plan',
                                value: account.plan || 'Free', readonly: true }],
                            ...(Number.isSafeInteger(account.mediaQuotaBytes) ? [[{
                                type: 'input', input: 'text', name: 'media_storage_allowance', label: 'Media storage allowance',
                                value: account.mediaQuotaBytes / 1_000_000_000 + ' GB', readonly: true,
                            }]] : []),
                        ],
                    } : { message: 'Use at least 12 characters for your new password.' }),
                    async onSubmit(values, context) {
                        try {
                            const profile = { full_name: values.full_name };
                            if (values.avatar instanceof File) {
                                if (await avatarCheck) return false;
                                profile.avatar = values.avatar;
                            }
                            const result = await requestAccount(item.id, editName ? profile : values);
                            if (editName) {
                                account.name = result.full_name;
                                account.avatarVersion = result.avatar_version;
                                renderAvatar(icon);
                                action.icon = icon.outerHTML;
                                document.querySelectorAll('.quotes-account-initials').forEach(renderAvatar);
                            }
                            return true;
                        } catch (error) {
                            context.setFormError(error.message);
                            return false;
                        }
                    },
                    onClose() {
                        resolve();
                    },
                });
                const googleFeedback = document.createElement('p');
                googleFeedback.setAttribute('role', 'alert');
                if (editName && account.googleConnection) modal.refs.form.append(googleFeedback);
                if (editName && (canUpgrade || canManageSubscription)) {
                    const planField = modal.refs.form.elements.namedItem('current_plan');
                    const planRow = document.createElement('div');
                    planRow.className = 'quotation-account-plan-row';
                    planField.before(planRow);
                    planRow.append(planField);
                    if (canManageSubscription) {
                        const manage = document.createElement('a');
                        manage.className = 'ui-button';
                        manage.href = billing.path;
                        manage.textContent = 'Manage';
                        manage.setAttribute('aria-label', 'Manage subscription');
                        planRow.append(manage);
                    }
                    if (canUpgrade) {
                        const upgrade = document.createElement('a');
                        upgrade.className = 'ui-button ui-button-primary';
                        upgrade.href = '/pricing/?upgrade=1';
                        upgrade.textContent = 'Upgrade';
                        planRow.append(upgrade);
                    }
                }
                if (!modal.open()) {
                    throw new Error('The Helper account modal did not open.');
                }
            });
        } catch (error) {
            reportError(error.message);
            console.error('Quotes account menu:', error);
        } finally {
            busy = false;
        }
    }
    return { action, onActionMenuSelect };
}
