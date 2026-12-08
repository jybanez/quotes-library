import { prepareHelpers } from './helpers-ui.js?v=0.21.342-navbar';
import { quotationNavbarBrand } from './quotation-brand.js?v=835.3';
import { accountMenu } from './account-menu.js?v=0.21.342-navbar';
import { lockedFeatureUpgrade, upgradePreview } from './locked-feature-upgrade.js?v=1';

function link(label, href) {
    if (typeof href !== 'string' || !href) throw new Error('Missing Navbar route for ' + label + '.');
    const control = document.createElement('a');
    control.textContent = label;
    control.href = href;
    return control;
}

function button(label) {
    const control = document.createElement('button');
    control.type = 'button';
    control.textContent = label;
    return control;
}

function researchExit(href) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!token) throw new Error('Missing Navbar CSRF token for research exit.');
    const form = document.createElement('form');
    form.method = 'post';
    form.action = href;
    const csrf = document.createElement('input');
    csrf.type = 'hidden';
    csrf.name = 'csrf';
    csrf.value = token;
    const exit = button('Exit research preview');
    exit.type = 'submit';
    exit.name = 'mode';
    exit.value = 'leave';
    exit.className = 'source-link';
    form.append(csrf, exit);
    return form;
}

function afterMenuCloses(toggle) {
    const menu = document.getElementById(toggle?.getAttribute('aria-controls'));
    if (!menu?.parentNode) return Promise.resolve();

    return new Promise(resolve => {
        const observer = new MutationObserver(() => {
            if (menu.isConnected) return;
            observer.disconnect();
            resolve();
        });
        observer.observe(menu.parentNode, { childList: true });
    });
}

function navbarBadge(value, description, icon) {
    const badge = document.createElement('span');
    badge.className = 'quotes-nav-badge';
    if (icon) badge.append(icon);
    const text = document.createElement('span');
    text.textContent = value;
    text.setAttribute('aria-hidden', 'true');
    const accessibleText = document.createElement('span');
    accessibleText.className = 'quotes-nav-sr';
    accessibleText.textContent = description;
    badge.append(text, accessibleText);
    return badge.outerHTML;
}

function upgradeAction(id, link, variant, className) {
    return {
        id, label: link.label, variant, className, closeOnClick: false,
        onClick() { location.assign(link.path); },
    };
}

function focusUpgradeTitle(dialog) {
    const title = dialog.querySelector('.ui-modal-title');
    if (title) title.tabIndex = -1;
    return title;
}

async function explainPlan(loader, { id, label, plan, notice, plan_path }, returnTo, icons) {
    const createModal = await loader.get('ui.action.modal');
    const upgrade = lockedFeatureUpgrade(id);
    const modal = createModal({
        title: label,
        content: upgrade ? upgradePreview(upgrade, icons.createIcon('actions.lock', { size: 14, decorative: true })) : notice,
        workspaceBridge: false,
        ...(upgrade ? { size: 'lg', className: 'feature-upgrade-dialog', initialFocus: focusUpgradeTitle } : {}),
        actions: [
            { id: 'close', label: 'Close', variant: upgrade ? 'secondary' : 'ghost' },
            ...(upgrade ? [
                upgradeAction('upgrade-secondary', upgrade.secondary, 'ghost', 'feature-upgrade-secondary'),
                upgradeAction('view-plan', upgrade.plan, 'primary', 'feature-upgrade-primary'),
            ] : plan_path ? [upgradeAction('view-plan', { label: `View ${plan}`, path: plan_path }, 'primary')] : []),
        ],
        onClose() {
            modal.destroy();
            if (returnTo?.isConnected) returnTo.focus({ preventScroll: true });
        },
    });
    if (modal.open() === false) {
        modal.destroy();
        throw new Error('The plan explanation could not open.');
    }
}

export async function mountLibraryNavbar(header, config, openAuth, reportError, { uiLoader, onLogout = () => location.reload() } = {}) {
    if (!['guest', 'signed-in', 'fixture'].includes(config.account)) {
        throw new Error('Invalid Navbar account configuration.');
    }
    const loader = uiLoader ?? await prepareHelpers('ui.navbar');
    const createNavbar = await loader.get('ui.navbar');
    const primary = document.createElement('div');
    primary.className = 'main-nav';
    const links = new Map([
        ['discover', link('Discover', config.home)],
        ['authors', link('Authors', config.authors)],
        ...(config.collections ? [['public-collections', link('Collections', config.collections)]] : []),
    ]);
    const authorSection = ['author', 'authors'].includes(config.section);
    const usesNavbarItems = Boolean(config.customerMenu || config.adminMenu);
    const current = ['public-collections', 'collection', 'collection-player'].includes(config.section) ? 'public-collections'
        : ['api-manual', 'dashboard', 'pricing', 'pricing-detail', 'member-profile'].includes(config.section) ? null
        : authorSection ? 'authors' : 'discover';
    const exactPage = ['home', 'authors', 'public-collections'].includes(config.section);
    links.get(current)?.setAttribute('aria-current', exactPage ? 'page' : 'location');
    primary.append(...links.values());

    const account = document.createElement('div');
    account.className = 'utility';
    const controls = new Map();
    if (config.researchExit) {
        const form = researchExit(config.researchExit);
        controls.set('research-exit', form.querySelector('button'));
        account.append(form);
    }
    if (config.teamExit) controls.set('team-exit', link('Leave team catalog', config.teamExit));
    const items = Array.from(links, ([id, item]) => ({
        id, label: !usesNavbarItems && id === current ? item.textContent + ' (current section)' : item.textContent,
    }));
    const groups = [
        { id: 'activity', label: 'Activity', menuItems: [] },
        { id: 'my-library', label: 'My Library', menuItems: [] },
        { id: 'developer', label: 'Developer', menuItems: [{ id: 'api-manual', label: 'API Manual', path: '/api-manual/' }] },
        { id: 'account', label: 'Account', menuItems: [] },
    ];
    const icons = config.account === 'signed-in' || config.search ? await loader.get('ui.icons') : null;
    const search = config.search ? {
        id: 'library-search', label: 'Search Quotes Library', iconOnly: true, mobileCollapse: false,
        className: 'quotes-navbar-search',
        icon: icons.createIcon('actions.search', { size: 20, decorative: true }).outerHTML,
    } : null;
    if (config.customerMenu) {
        const unread = new Intl.NumberFormat(document.documentElement.lang).format(config.unread);
        for (const [id, entry] of Object.entries(config.customerMenu)) {
            const item = { ...entry, id };
            if (entry.locked) {
                const upgrade = lockedFeatureUpgrade(id);
                item.icon = navbarBadge(upgrade?.badge ?? entry.plan, upgrade?.requirement ?? `Requires ${entry.plan}`,
                    icons.createIcon('actions.lock', { size: 14, decorative: true }));
            } else if (id === 'notifications' && config.unread > 0) {
                item.icon = navbarBadge(unread, `${unread} unread`);
            }
            groups.find(group => group.label === entry.group).menuItems.push(item);
        }
        for (const group of groups.slice(0, -1)) {
            group.className = 'quotes-nav-group';
            items.push(group);
        }
        if (config.unread > 0) {
            groups[0].icon = navbarBadge(unread, `${unread} unread notifications`);
            groups[0].iconPosition = 'end';
        }
    }
    if (config.adminMenu) {
        items.push({ id: 'admin', label: 'Admin', className: 'quotes-nav-group', menuItems: config.adminMenu });
    }
    const menu = config.account === 'signed-in' ? accountMenu(config.profile, {
        reportError, onLogout, createIcon: icons.createIcon,
        menuItems: config.customerMenu ? groups.at(-1).menuItems : undefined,
    }) : null;
    if (!menu) {
        const signIn = config.account === 'guest' ? button('Sign-in') : link('Sign-in', config.signIn);
        signIn.className = 'sign-in';
        if (config.account === 'guest') signIn.dataset.auth = 'sign-in';
        const register = button('Register');
        register.className = 'register';
        register.dataset.auth = 'register';
        controls.set('sign-in', signIn);
        controls.set('register', register);
    }
    account.append(...Array.from(controls.values()).filter(control => !control.form));

    const host = document.createElement('div');
    const navbar = createNavbar(host, {}, {
        className: 'quotes-navbar quotation-navbar wrap' + (usesNavbarItems ? ' quotes-navbar-customer' : '')
            + (search ? ' has-library-search' : ''),
        ariaLabel: 'Quotes Library',
        ...quotationNavbarBrand(header.classList.contains('quotes-office-header') || document.body.classList.contains('has-scene'), reportError),
        mobileLayout: 'collapse',
        mobileMenuTrigger: 'brand',
        mobileMenuWidth: 'navbar',
        activeId: current ?? (config.adminSection ? 'admin' : groups.find(group =>
            group.menuItems.some(item => item.id === (config.customerSection ?? config.section)))?.id),
        contentCenter: usesNavbarItems ? null : primary,
        contentCenterMobile: [],
        contentEnd: account,
        contentEndMobile: [],
        items,
        actions: [...Array.from(controls, ([id, control]) => ({ id, label: control.textContent })),
            ...(search ? [search] : []), ...(menu ? [menu.action] : [])],
        async onItemMenuSelect(parent, item, context) {
            if (!item.locked) {
                location.assign(item.path);
                return;
            }
            try {
                const mobile = context.source === 'mobile-menu';
                const trigger = mobile ? navbar.getMobileMenuTrigger()
                    : host.querySelector('.ui-navbar-item[aria-expanded="true"]');
                if (mobile) {
                    if (!await navbar.closeMobileMenu({ restoreFocus: false })) return;
                } else {
                    await afterMenuCloses(trigger);
                }
                if (host.isConnected) await explainPlan(loader, item, trigger, icons);
            } catch (error) {
                reportError(error.message);
            }
        },
        onActionMenuSelect(parent, item) {
            if (item.path) {
                location.assign(item.path);
                return;
            }
            if (item.id === 'manage-account') item = { ...item, id: 'account-update' };
            return menu?.onActionMenuSelect(parent, item);
        },
        onNavigate({ id }) {
            location.assign(id === 'brand' ? config.home : links.get(id).href);
        },
        async onAction({ id }) {
            if (id === 'library-search') {
                try {
                    const trigger = host.querySelector('.quotes-navbar-search');
                    if (!await navbar.closeMobileMenu({ restoreFocus: false })) return;
                    const { openLibrarySearch } = await import('./public-search.js?v=1');
                    if (host.isConnected && trigger?.isConnected) await openLibrarySearch(trigger, loader);
                } catch (error) {
                    reportError(error.message);
                }
                return;
            }
            const control = controls.get(id);
            if (control.dataset.auth) {
                const toggle = navbar.getMobileMenuTrigger();
                if (!await navbar.closeMobileMenu({ restoreFocus: false }) || !host.isConnected) return;
                try {
                    await openAuth(control.dataset.auth, toggle ?? control);
                } finally {
                    if (host.isConnected) {
                        const currentToggle = navbar.getMobileMenuTrigger();
                        (currentToggle ?? control).focus({ preventScroll: true });
                    }
                }
            } else if (control instanceof HTMLAnchorElement) {
                location.assign(control.href);
            } else {
                control.form.requestSubmit(control);
            }
        },
    });
    header.replaceChildren(host);
    return navbar;
}
