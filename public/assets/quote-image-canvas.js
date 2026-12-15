const graphemes = new Intl.Segmenter(undefined, { granularity: 'grapheme' });

function wrapText(context, text, width) {
    const lines = [];
    for (const paragraph of text.split(/\r\n?|\n/u)) {
        let line = '';
        for (const word of paragraph.trim().split(/\s+/u)) {
            const next = line ? line + ' ' + word : word;
            if (context.measureText(next).width <= width) {
                line = next;
                continue;
            }
            if (line) lines.push(line);
            line = '';
            for (const { segment } of graphemes.segment(word)) {
                if (line && context.measureText(line + segment).width > width) {
                    lines.push(line);
                    line = '';
                }
                line += segment;
            }
        }
        lines.push(line);
    }
    return lines;
}

function drawBranding(context, { icon, text, position, logoScale = 100 }, width, height, margin, edge, textColor) {
    if (!icon && !text) return 0;
    const iconSize = icon ? Math.round(edge * 0.045 * logoScale / 100) : 0;
    const fontSize = Math.max(11, Math.round(edge * 0.024));
    const gap = icon && text ? Math.round(edge * 0.012) : 0;
    const rowHeight = Math.max(iconSize, text ? fontSize * 1.3 : 0);
    const [vertical, horizontal] = position.split('-');
    const y = vertical === 'top' ? margin : height - margin - rowHeight;
    context.save();
    context.font = `650 ${fontSize}px "Segoe UI", Arial, sans-serif`;
    const textWidth = Math.min(context.measureText(text).width, width - 2 * margin - iconSize - gap);
    const rowWidth = iconSize + gap + textWidth;
    const x = { left: margin, center: (width - rowWidth) / 2, right: width - margin - rowWidth }[horizontal];
    if (icon) {
        const ratio = iconSize / Math.max(icon.naturalWidth, icon.naturalHeight);
        const iconWidth = icon.naturalWidth * ratio;
        const iconHeight = icon.naturalHeight * ratio;
        context.drawImage(icon, x + (iconSize - iconWidth) / 2, y + (rowHeight - iconHeight) / 2, iconWidth, iconHeight);
    }
    if (text) {
        context.textAlign = 'left';
        context.textBaseline = 'middle';
        context.fillStyle = textColor ?? '#fff';
        context.shadowColor = '#10152a';
        context.shadowBlur = 4;
        context.fillText(text, x + iconSize + gap, y + rowHeight / 2, textWidth);
    }
    context.restore();
    return rowHeight + edge * 0.025;
}

export function quoteImageRegions(width, height, side, percent) {
    const content = { x: 0, y: 0, width, height };
    if (side === 'none') return { content, reserved: null };

    const reserved = { ...content };
    if (side === 'left' || side === 'right') {
        reserved.width = Math.round(width * percent / 100);
        content.width -= reserved.width;
        if (side === 'left') content.x = reserved.width;
        else reserved.x = content.width;
    } else {
        reserved.height = Math.round(height * percent / 100);
        content.height -= reserved.height;
        if (side === 'top') content.y = reserved.height;
        else reserved.y = content.height;
    }
    return { content, reserved };
}

function drawQuoteContent(context, quote, settings, width, height, imageEdge) {
    const edge = Math.min(width, height);
    const margin = Math.round(edge * 0.09);
    const textWidth = width - 2 * margin;
    const brandSpace = drawBranding(context, settings.branding, width, height, margin, edge, settings.textColor);
    const textTop = margin + (settings.branding.position.startsWith('top-') ? brandSpace : 0);
    const textBottom = height - margin - (settings.branding.position.startsWith('bottom-') ? brandSpace : 0);
    const textHeight = textBottom - textTop;

    const showAuthor = quote.authorRequired !== false || settings.author;
    const attribution = showAuthor ? ['— ' + quote.author] : [];
    for (const credit of quote.credits ?? []) {
        if (!showAuthor || !quote.author.toLowerCase().includes(credit.toLowerCase())) {
            attribution.push(credit);
        }
    }
    if (quote.translator && (quote.translatorRequired !== false || settings.translator)) {
        const translation = 'Translated by ' + quote.translator;
        if (!attribution.some(credit => credit.toLowerCase().includes(translation.toLowerCase()))) {
            attribution.push(translation);
        }
    }
    if (settings.source && quote.source) attribution.push(quote.source);
    if (settings.details && quote.details) attribution.push(quote.details);
    const gap = attribution.length ? edge * 0.022 : 0;
    let words;
    let credits;
    let wordsFont;
    let creditsFont;
    let wordsStep;
    let wordsSize;
    let creditSize;
    let creditsStep;
    let blockHeight;
    for (let size = Math.floor(imageEdge * 0.073); size >= 10; size -= 2) {
        wordsSize = size;
        wordsFont = `${settings.quoteWeight ?? 700} ${size}px ${settings.quoteFont}`;
        creditSize = Math.max(12, Math.round(size * 0.40));
        creditsFont = `${settings.attributionWeight ?? 500} ${creditSize}px ${settings.attributionFont}`;
        wordsStep = size * 1.23;
        creditsStep = creditSize * 1.42;
        context.font = wordsFont;
        words = wrapText(context, quote.text, textWidth);
        context.font = creditsFont;
        credits = attribution.flatMap(part => wrapText(context, part, textWidth));
        blockHeight = words.length * wordsStep + gap + credits.length * creditsStep;
        if (blockHeight <= textHeight) break;
    }
    if (blockHeight > textHeight) {
        throw new Error(settings.reserveSide === 'none'
            ? 'The quote and credits do not fit. Choose a taller size or hide optional details.'
            : 'The quote and credits do not fit. Reserve less space, choose a larger size, or hide optional details.');
    }

    const textX = { left: margin, center: width / 2, right: width - margin }[settings.align];
    const y = { top: textTop, center: textTop + (textHeight - blockHeight) / 2, bottom: textBottom - blockHeight }[settings.position];
    context.textAlign = settings.align;
    context.textBaseline = 'top';
    context.font = wordsFont;
    context.fillStyle = settings.textColor ?? '#fff';
    const creditY = drawTextLines(context, words, textX, y, wordsStep, wordsSize, settings.effect);

    context.font = creditsFont;
    context.fillStyle = settings.textColor ?? '#f1eaff';
    drawTextLines(context, credits, textX, creditY + gap, creditsStep, creditSize, settings.effect);
}

function drawTextLines(context, lines, x, y, step, size, effect) {
    context.save();
    if (effect === 'shadow') {
        context.shadowColor = 'rgba(16, 21, 42, 0.9)';
        context.shadowBlur = Math.max(2, size * 0.16);
        context.shadowOffsetY = Math.max(1, size * 0.04);
    } else if (effect === 'outline') {
        context.strokeStyle = '#10152a';
        context.lineWidth = Math.max(1.5, size * 0.08);
        context.lineJoin = 'round';
    }
    for (const line of lines) {
        if (effect === 'outline') context.strokeText(line, x, y);
        context.fillText(line, x, y);
        y += step;
    }
    context.restore();
    return y;
}

export function renderQuoteImage(canvas, quote, background, settings, regions, video, layers, fade = 0, incoming, mix = 0,
    drawBehindText) {
    const { width, height } = canvas;
    const context = canvas.getContext('2d');
    context.fillStyle = '#161a34';
    context.fillRect(0, 0, width, height);
    function drawMedia(media, scaleTo, x, y) {
        const sourceWidth = media.videoWidth ?? media.naturalWidth ?? media.displayWidth;
        const sourceHeight = media.videoHeight ?? media.naturalHeight ?? media.displayHeight;
        if (!sourceWidth || !sourceHeight) return;
        const scale = scaleTo(width / sourceWidth, height / sourceHeight);
        const mediaWidth = sourceWidth * scale;
        const mediaHeight = sourceHeight * scale;
        const left = (width - mediaWidth) * x / 100;
        const top = (height - mediaHeight) * y / 100;
        if (media.draw) media.draw(context, left, top, mediaWidth, mediaHeight);
        else context.drawImage(media, left, top, mediaWidth, mediaHeight);
    }
    drawMedia(background, Math.max, settings.cropX, settings.cropY);
    const fitVideo = settings.videoFit === 'fit' ? Math.min : Math.max;
    function drawVideo(media, opacity) {
        if (!media || (media.readyState !== undefined && media.readyState < HTMLMediaElement.HAVE_CURRENT_DATA)) return;
        context.globalAlpha = opacity;
        drawMedia(media, fitVideo, settings.videoX, settings.videoY);
        context.globalAlpha = 1;
    }
    drawVideo(video, settings.loopTransition === 'background' ? 1 - fade : 1);
    if (mix) drawVideo(incoming, mix);
    if (video && fade && settings.loopTransition === 'black') {
        context.fillStyle = `rgba(0, 0, 0, ${fade})`;
        context.fillRect(0, 0, width, height);
    }
    drawBehindText?.(context);
    if (!layers) {
        drawOverlay(context, quote, settings, regions, width, height);
        return;
    }
    if (!layers.overlay) {
        const overlay = document.createElement('canvas');
        overlay.width = width;
        overlay.height = height;
        drawOverlay(overlay.getContext('2d'), quote, settings, regions, width, height);
        layers.overlay = overlay;
    }
    context.drawImage(layers.overlay, 0, 0);
}

function drawOverlay(context, quote, settings, regions, width, height) {
    context.fillStyle = `rgba(13, 17, 36, ${settings.shade / 100})`;
    context.fillRect(0, 0, width, height);

    const area = regions.content;
    context.save();
    try {
        if (regions.reserved || area.x || area.y) {
            context.translate(area.x, area.y);
            context.beginPath();
            context.rect(0, 0, area.width, area.height);
            context.clip();
        }
        drawQuoteContent(context, quote, settings, area.width, area.height, Math.min(width, height));
    } finally {
        context.restore();
    }
}
