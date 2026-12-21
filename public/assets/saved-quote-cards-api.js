import { customerImageUrl, loadImage } from './customer-image-library.js?v=saved-cards-helper347';
import { quotationIcon } from './quotation-brand.js?v=835.3';

export const cardNameLimit = 100;

async function request(action, params, { body, signal } = {}) {
    const headers = { Accept: 'application/json' };
    if (body) {
        headers['Content-Type'] = 'application/json';
        headers['X-CSRF-Token'] = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    }
    const response = await fetch('/?' + new URLSearchParams({ action, ...params }), {
        headers, cache: 'no-store', signal,
        ...(body ? { method: 'POST', body: JSON.stringify(body) } : {}),
    });
    const payload = await response.json().catch(() => null);
    if (!response.ok || !payload) {
        throw Object.assign(new Error(payload?.error || 'The quote card request failed.'), { status: response.status });
    }
    return payload;
}

export const savedQuoteCards = {
    list: (after, signal) => request('customer-quote-cards', after ? { after } : {}, { signal }),
    get: (id, signal) => request('customer-quote-cards', { id }, { signal }).then(({ card }) => card),
    write: (body, signal) => request('customer-quote-cards', {}, { body, signal }),
    quote: (quoteId, signal) => request('quote-image-editor', { quote_id: quoteId }, { signal }),
    personalQuote: (id, signal) => request('quote-image-editor', { personal_quote_id: id }, { signal }),
    cardQuote: (id, signal) => request('quote-image-editor', { card_id: id }, { signal }),
};

const labels = {
    backgroundId: 'background image', iconId: 'branding icon', quoteFontId: 'quote font', attributionFontId: 'attribution font',
    videoId: 'background video',
};

export function missingAssetsText(fields) {
    const names = new Set(fields.map(field => field.startsWith('audioTrack:') ? 'saved audio' : labels[field] ?? field));
    return names.size ? 'Missing from this design: ' + [...names].join(', ') + '.' : '';
}

export function cardFontKey(design, prefix) {
    const id = design[prefix + 'Id'];
    return id ? `custom-${id}` : design[prefix + 'Preset'] ?? 'default';
}

export function cardFontFields(key, prefix, preset) {
    const custom = key.startsWith('custom-');
    return { [prefix + 'Id']: custom ? key.slice(7) : null, [prefix + 'Preset']: custom ? preset : key };
}

export async function resolveCardImages(quote, design, unavailable, defaults = {}) {
    const missing = new Set();
    async function media(field, fallback) {
        const id = design[field];
        if (!id) return fallback();
        if (!unavailable.includes(field)) {
            try {
                return await loadImage(customerImageUrl(id));
            } catch (cause) {
                throw new Error(`Could not load the saved ${labels[field]}. Try again.`, { cause });
            }
        }
        missing.add(field);
        return fallback();
    }
    const [background, icon] = await Promise.all([
        media('backgroundId', () => defaults.background ?? loadImage(quote.scene)),
        design.iconMode === 'app' ? defaults.icon ?? loadImage(quotationIcon)
            : design.iconMode === 'custom' ? media('iconId', () => null) : null,
    ]);
    return { background, icon, missing };
}

export function renderFontKey(fonts, design, prefix, missing) {
    const key = cardFontKey(design, prefix);
    if (fonts.has(key) && !missing.has(prefix + 'Id')) return key;
    missing.add(prefix + 'Id');
    return design[prefix + 'Preset'] ?? 'default';
}
