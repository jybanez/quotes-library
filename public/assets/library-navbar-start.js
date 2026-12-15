import { bindAuthModals, showAuthFeedback } from './auth-modals.js?v=password-reset-helper346';
import { mountQuoteEngagement } from './quote-engagement.js?v=0.21.346-navbar';
import { updateQuotationLockup } from './quotation-brand.js?v=835.3';
import { openQuoteCollectionPicker } from './quote-collections.js?v=saved-cards-helper346';
import { mountQuoteImageIcon, openQuoteImageEditor } from './quote-image-editor.js?v=helper-media-player';

const navbar = document.querySelector('[data-library-navbar]');
const feedback = document.querySelector('#auth-feedback');
const main = document.querySelector('#main');
mountQuoteImageIcon(main);
main.addEventListener('click', event => {
    const bookmark = event.target.closest('[data-quote-save]:not([data-auth])');
    if (bookmark) void openQuoteCollectionPicker(bookmark);
    const download = event.target.closest('[data-quote-image]:not([data-auth])');
    if (download) void openQuoteImageEditor(download);
});

const reportError = (message, retry) => showAuthFeedback(feedback, message, retry);

main.addEventListener('click', async event => {
    const edit = event.target.closest('[data-edit-member-profile]');
    if (!edit || edit.disabled) return;
    edit.disabled = true;
    reportError('');
    try {
        const { openMemberProfileSettings } = await import('./member-profile-settings.js?v=0.21.346-navbar');
        await openMemberProfileSettings({ fromPublicPage: true });
    } catch (error) {
        reportError(error.message);
    } finally {
        edit.disabled = false;
        edit.focus();
    }
});

try {
    const config = JSON.parse(navbar.dataset.libraryNavbar);
    const { mountLibraryNavbar } = await import('./library-navbar.js?v=source-results-helper346');
    let openAuth;
    let navbarInstance = await mountLibraryNavbar(navbar, config, (...args) => openAuth?.(...args), reportError);
    new ResizeObserver(() => {
        document.documentElement.style.setProperty('--nav-height', navbar.offsetHeight + 'px');
    }).observe(navbar);
    new MutationObserver(() => {
        const lockup = navbar.querySelector('.quotation-lockup');
        if (lockup) updateQuotationLockup(lockup, document.body.classList.contains('has-scene'));
    }).observe(document.body, { attributes: true, attributeFilter: ['class'] });
    openAuth = bindAuthModals({
        async onSignedIn(page, csrf, trigger) {
            const config = JSON.parse(page.querySelector('[data-library-navbar]')?.dataset.libraryNavbar ?? 'null');
            const footer = page.querySelector('.site-footer .footer-links');
            const currentQuote = main.querySelector('[data-quote-engagement]');
            const currentControls = main.querySelector('.quote-controls');
            const currentPricing = main.querySelector('[data-pricing-page]');
            const currentComments = main.querySelector('[data-collection-comments]');
            const comments = page.querySelector('[data-collection-comments]');
            const quote = page.querySelector('[data-quote-engagement]');
            const controls = page.querySelector('.quote-controls');
            const pricing = page.querySelector('[data-pricing-page]');
            const currentApiKeyLink = main.querySelector('[data-api-key-link]');
            const apiKeyLink = page.querySelector('[data-api-key-link]');
            if (config?.account !== 'signed-in' || !footer || (currentQuote && !quote)
                || (currentControls && !controls) || (currentComments && !comments) || (currentPricing && !pricing) || (currentApiKeyLink && !apiKeyLink)) {
                throw new Error('The signed-in library view is incomplete.');
            }
            if (config.section === 'member-profile') return () => location.reload();
            if (apiKeyLink && trigger === currentApiKeyLink) {
                return () => { location.assign(apiKeyLink.getAttribute('href')); };
            }
            const nextNavbar = await mountLibraryNavbar(navbar, config, openAuth, reportError);
            navbarInstance.destroy();
            navbarInstance = nextNavbar;
            document.querySelector('meta[name="csrf-token"]').content = csrf;
            document.querySelector('.site-footer .footer-links').replaceWith(footer);
            if (currentApiKeyLink) currentApiKeyLink.replaceWith(apiKeyLink);
            if (currentControls) {
                currentControls.replaceWith(controls);
                mountQuoteImageIcon(main);
            }
            if (currentQuote) {
                currentQuote.replaceWith(quote);
                mountQuoteEngagement(main);
            }
            const refreshedLikes = new Map([...page.querySelectorAll('[data-collection-like]')]
                .map(control => [control.dataset.collectionLike, control]));
            for (const control of main.querySelectorAll('[data-collection-like]')) {
                const refreshed = refreshedLikes.get(control.dataset.collectionLike);
                if (refreshed) control.replaceWith(refreshed.cloneNode(true));
            }
            if (currentComments) {
                currentComments.replaceWith(comments);
                const { mountCollectionCommentMenus } = await import('./public-collection-comments.js?v=2-helper346');
                await mountCollectionCommentMenus(comments);
            }
            if (trigger?.matches('[data-collection-comment-sign-in]')) {
                return () => comments.querySelector('#collection-comment-body')?.focus();
            }
            if (currentPricing) {
                const comparison = pricing.querySelector('.pricing-comparison');
                const previousComparison = currentPricing.querySelector('.pricing-comparison');
                if (comparison && previousComparison) comparison.open = previousComparison.open;
                if (trigger?.dataset.pricingBilling) {
                    return () => { location.assign(trigger.dataset.pricingBilling); };
                }
                if (pricing.matches('[data-live-checkout], [data-sandbox-checkout]')) {
                    // The signed-in document supplies the checkout script and Paddle content policy.
                    return () => location.reload();
                }
                currentPricing.replaceWith(pricing);
            }
            if (trigger?.matches('[data-quote-save]')) {
                return () => { void openQuoteCollectionPicker(main.querySelector('[data-quote-save]')); };
            }
            if (trigger?.matches('[data-quote-image]')) {
                return () => { void openQuoteImageEditor(main.querySelector('[data-quote-image]')); };
            }
            if (trigger?.matches('[data-bookmark-sign-in]')) {
                return () => main.querySelector('[data-collection-bookmark]')?.focus();
            }
        },
        focusTarget(control) {
            return control?.getClientRects().length ? control
                : navbarInstance.getMobileMenuTrigger()
                    ?? Array.from(navbar.querySelectorAll('.quotes-account-avatar, .utility a'))
                        .find(element => element.getClientRects().length);
        },
        reportError,
    });
} catch (error) {
    navbar?.replaceChildren();
    reportError('Navigation could not load. ' + error.message);
    console.error('Quotes navigation:', error);
}
