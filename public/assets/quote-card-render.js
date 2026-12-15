import { quoteImageRegions, renderQuoteImage } from './quote-image-canvas.js?v=helper-audiograph-styles';
import { drawAudiograph } from './quote-card-audiograph.js?v=helper-styles';

const quoteDefault = 'Georgia, serif';
const attributionDefault = '"Segoe UI", Arial, sans-serif';
const builtInFonts = {
    lora: { label: 'Lora', face: '"Quote Card Lora"', fallback: quoteDefault },
    inter: { label: 'Inter', face: '"Quote Card Inter"', fallback: attributionDefault },
};
export const cardFontOptions = Object.entries(builtInFonts)
    .map(([value, font]) => `<option value="${value}">${font.label}</option>`).join('');

export function quoteCardFonts(initial) {
    const fonts = new Map(Object.entries(builtInFonts));
    const faces = [];
    function add({ id, name, imported }) {
        const key = `custom-${id}`;
        const weight = Number(imported) ? 400 : undefined;
        if (fonts.has(key)) {
            if (weight) fonts.get(key).weight = weight;
            return false;
        }
        const family = `QuoteCardCustom${id}`;
        const url = '/?' + new URLSearchParams({ action: 'customer-font-file', id });
        const face = new FontFace(family, `url("${url}")`);
        document.fonts.add(face);
        faces.push(face);
        fonts.set(key, { label: name, face: `"${family}"`, weight });
        return true;
    }
    initial.forEach(add);
    return {
        add,
        has: key => key === 'default' || fonts.has(key),
        async textStyles(quoteKey, attributionKey) {
            const [quote, attribution] = await Promise.all([
                load(quoteKey, quoteDefault, 700, 'quote'),
                load(attributionKey, attributionDefault, 500, 'attribution'),
            ]);
            return { quoteFont: quote.family, quoteWeight: quote.weight, attributionFont: attribution.family, attributionWeight: attribution.weight };
        },
        destroy() { for (const face of faces) document.fonts.delete(face); },
    };
    async function load(key, defaultFamily, defaultWeight, purpose) {
        if (key === 'default') return { family: defaultFamily, weight: defaultWeight };
        const font = fonts.get(key);
        if (!font) throw new Error(`The saved ${purpose} font is unavailable. Choose another font to render the design.`);
        const weight = font.weight ?? defaultWeight;
        try {
            const loaded = await document.fonts.load(`${weight} 16px ${font.face}`);
            if (!loaded.length || loaded.some(face => face.status !== 'loaded')) throw new Error('Font face unavailable');
        } catch (cause) {
            throw new Error(`Could not load ${font.label}. Choose another font or reload the page to retry.`, { cause });
        }
        return { family: `${font.face}, ${font.fallback ?? defaultFamily}`, weight };
    }
}

export function drawQuoteCard(canvas, quote, design, background, icon, styles, video, layers, fade, incoming, mix, audiograph) {
    const { width, height, reserveSide, reservePercent, brand, brandPosition } = design;
    if (canvas.width !== width) canvas.width = width;
    if (canvas.height !== height) canvas.height = height;
    const regions = quoteImageRegions(width, height, reserveSide, reservePercent);
    const graphHeight = design.showAudiograph ? Math.round(Math.min(regions.content.width, regions.content.height) * 0.09) : 0;
    const graphLocation = design.audiographLocation ?? 'bottom';
    const graph = graphHeight ? {
        x: regions.content.x, width: regions.content.width, height: graphHeight,
        y: regions.content.y + ({ top: 0, middle: (regions.content.height - graphHeight) / 2,
            bottom: regions.content.height - graphHeight }[graphLocation] ?? 0),
    } : null;
    if (graph && graphLocation !== 'middle') {
        regions.content.height -= graphHeight;
        if (graphLocation === 'top') regions.content.y += graphHeight;
    }
    renderQuoteImage(canvas, quote, background, {
        ...design,
        ...styles,
        author: quote.authorRequired !== false || design.author,
        translator: quote.translatorRequired !== false || design.translator,
        branding: { icon, text: brand, position: brandPosition, logoScale: design.logoScale },
    }, regions, video, layers, fade, incoming, mix, graph && graphLocation === 'middle'
        ? context => drawAudiograph(context, graph, design.audiographStyle, design.audiographPosition, audiograph)
        : undefined);
    if (graph && graphLocation !== 'middle') {
        drawAudiograph(canvas.getContext('2d'), graph, design.audiographStyle, design.audiographPosition, audiograph);
    }
    return regions;
}

export async function quoteCardPng(canvas, quoteId) {
    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
    if (!blob) throw new Error('The PNG could not be created.');
    return new File([blob], `quote-${quoteId}-${canvas.width}x${canvas.height}.png`, { type: 'image/png' });
}

export function downloadQuoteCard(file, designName = '') {
    const name = designName.replace(/[\x00-\x1f\x7f<>:"/\\|?*]+/g, ' ').trim()
        .replace(/[. ]+$/, '');
    const extension = file.name.slice(file.name.lastIndexOf('.'));
    const stem = (name.toLowerCase().endsWith(extension) ? name.slice(0, -extension.length) : name)
        .replace(/^[. ]+|[. ]+$/g, '');
    const reservedName = /^(?:CON|PRN|AUX|NUL|COM[1-9¹²³]|LPT[1-9¹²³])(?:\.|$)/i.test(stem);
    const link = document.createElement('a');
    link.href = URL.createObjectURL(file);
    link.download = stem ? `${reservedName ? '_' : ''}${stem}${extension}` : file.name;
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 60_000);
}
