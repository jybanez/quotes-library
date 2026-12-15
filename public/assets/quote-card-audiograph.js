export const audiographBarCount = 32;
export const audiographWindow = 1024;
export const emptyAudiograph = new Uint8Array(audiographBarCount);

export function readAudiograph(samples, levels) {
    const samplesPerBar = samples.length / levels.length;
    for (let bar = 0; bar < levels.length; bar++) {
        let peak = 0;
        for (let index = bar * samplesPerBar; index < (bar + 1) * samplesPerBar; index++) {
            peak = Math.max(peak, Math.abs(samples[index]));
        }
        levels[bar] = Math.round(255 * Math.min(1, Math.sqrt(peak)));
    }
    return levels;
}

export function drawAudiograph(context, area, levels = emptyAudiograph) {
    const width = area.width * 0.55;
    const height = area.height * 0.68;
    const left = area.x + (area.width - width) / 2;
    const top = area.y + (area.height - height) / 2;
    const step = width / levels.length;
    const maxHeight = height * 0.72;
    context.save();
    context.fillStyle = 'rgba(15, 12, 29, 0.72)';
    context.beginPath();
    context.roundRect(left - step, top, width + step * 2, height, height / 2);
    context.fill();
    context.fillStyle = '#f8f5ff';
    for (const [index, level] of levels.entries()) {
        const barHeight = Math.max(step * 0.22, level / 255 * maxHeight);
        context.fillRect(left + (index + 0.24) * step, top + (height - barHeight) / 2, step * 0.52, barHeight);
    }
    context.restore();
}
