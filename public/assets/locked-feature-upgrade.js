const upgrades = {
    collections: {
        badge: 'Plus / Pro',
        requirement: 'Included in Plus and Pro',
        heading: 'Gather quotes for a friend',
        description: 'Save a few lines for the hard days. Play them as a slideshow or publish the collection and send its link with a note.',
        plan: { label: 'View Plus', path: '/pricing/plus/' },
        secondary: { label: 'Compare plans', path: '/pricing/' },
        preview: {
            label: 'Example collection',
            title: 'For the hard days',
            details: '3 quotes · Public link shared',
            quote: '“One step is enough for today.”',
            credit: 'Sample quote',
        },
    },
    'quote-cards': {
        badge: 'Pro',
        requirement: 'Pro only',
        heading: 'Make a quote card worth sharing',
        description: 'Choose a background, style the quote and attribution, and add your branding. Download the finished card as a PNG, copy it, or share it.',
        plan: { label: 'View Pro', path: '/pricing/pro/' },
        secondary: { label: 'Compare plans', path: '/pricing/' },
        preview: {
            label: 'Example quote card',
            brand: 'Studio North',
            quote: '“For there is nothing which men love but the good.”',
            credit: 'Diotima · Plato’s Symposium',
        },
    },
    'api-keys': {
        badge: 'Pro',
        requirement: 'Pro only',
        heading: 'Bring quotes into your app',
        description: 'Use the Quotes API to bring published quotes and attribution into your own product.',
        plan: { label: 'View Pro', path: '/pricing/pro/' },
        secondary: { label: 'API Manual', path: '/api-manual/' },
        preview: {
            label: 'Example output · Journal app',
            prompt: 'Today’s writing prompt',
            quote: '“For there is nothing which men love but the good.”',
            credit: 'Diotima · Plato’s Symposium',
        },
    },
};

export function lockedFeatureUpgrade(id) {
    return Object.hasOwn(upgrades, id) ? upgrades[id] : null;
}

function element(tag, className, text) {
    const node = document.createElement(tag);
    node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

function upgradePreview(upgrade, lockIcon) {
    const content = element('div', 'feature-upgrade-layout');
    const intro = element('div', 'feature-upgrade-intro');
    const requirement = element('p', 'quotes-nav-badge feature-upgrade-requirement');
    requirement.append(lockIcon, upgrade.requirement);
    intro.append(
        requirement,
        element('h3', 'feature-upgrade-heading', upgrade.heading),
        element('p', 'feature-upgrade-description', upgrade.description),
    );

    const { preview } = upgrade;
    const example = element('div', 'feature-upgrade-example' + (preview.prompt ? ' feature-upgrade-journal' : preview.brand ? ' feature-upgrade-card' : ''));
    example.append(element('p', 'feature-upgrade-example-label', preview.label));
    if (preview.title) {
        example.append(
            element('h4', 'feature-upgrade-example-title', preview.title),
            element('p', 'feature-upgrade-details', preview.details),
        );
    }
    const quote = element('figure', 'feature-upgrade-quote');
    if (preview.brand) quote.append(element('p', 'feature-upgrade-prompt', preview.brand));
    if (preview.prompt) quote.append(element('p', 'feature-upgrade-prompt', preview.prompt));
    quote.append(
        element('blockquote', 'feature-upgrade-quote-text', preview.quote),
        element('figcaption', 'feature-upgrade-credit', preview.credit),
    );
    example.append(quote);
    content.append(intro, example);
    return content;
}

function upgradeAction(id, link, variant, className) {
    return {
        id, label: link.label, variant, className, closeOnClick: false,
        onClick() { location.assign(link.path); },
    };
}

export function upgradeModalOptions(upgrade, icons) {
    return {
        content: upgradePreview(upgrade, icons.createIcon('actions.lock', { size: 14, decorative: true })),
        workspaceBridge: false,
        size: 'lg',
        className: 'feature-upgrade-dialog',
        initialFocus(dialog) {
            const title = dialog.querySelector('.ui-modal-title');
            if (title) title.tabIndex = -1;
            return title;
        },
        actions: [
            { id: 'close', label: 'Close', variant: 'secondary' },
            upgradeAction('upgrade-secondary', upgrade.secondary, 'ghost', 'feature-upgrade-secondary'),
            upgradeAction('view-plan', upgrade.plan, 'primary', 'feature-upgrade-primary'),
        ],
    };
}
