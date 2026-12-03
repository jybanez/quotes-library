export const quotationIcon = '/assets/quotation/quotation-icon.svg?v=835.1';

export function updateQuotationLockup(lockup, dark) {
    const url = '/assets/quotation/quotation-lockup-' + (dark ? 'dark' : 'light') + '.svg?v=835.1';
    if (lockup.getAttribute('src') !== url) {
        lockup.src = url;
    }
}

export function quotationNavbarBrand(dark, reportError) {
    const lockup = document.createElement('img');
    lockup.className = 'quotation-lockup';
    lockup.alt = '';
    lockup.width = 154;
    lockup.height = 28;
    lockup.addEventListener('error', () => {
        reportError('The Quotes Library logo could not load.');
    });
    updateQuotationLockup(lockup, dark);
    return { brandText: 'Quotes Library', brandMedia: lockup };
}
