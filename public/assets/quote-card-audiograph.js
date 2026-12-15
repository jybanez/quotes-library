import { createAudioGraph } from './helpers/helper-audiograph-frames.js?v=0.21.345';

export const audiographRate = 15;
export const audiographWindow = 256;
export const audiographStyles = [
    ['tsunami', 'Tsunami'], ['spectrum', 'Spectrum'], ['classic-waveform', 'Classic waveform'],
    ['mirrored', 'Mirrored'], ['vu', 'VU meter'], ['dots', 'Dots'], ['neon', 'Neon'],
    ['particle', 'Particle'], ['shockwave', 'Shockwave'], ['plasma', 'Plasma'],
    ['burst', 'Burst'], ['heartbeat', 'Heartbeat'],
];

const spectrumSize = audiographWindow / 2;
const silence = { currentMs: 0, frequency: new Uint8Array(spectrumSize), timeDomain: new Uint8Array(audiographWindow).fill(128) };
const renderers = new WeakMap();

export function createAudiographAnalyzer() {
    const real = new Float32Array(audiographWindow);
    const imaginary = new Float32Array(audiographWindow);
    const frequency = new Uint8Array(spectrumSize);
    const timeDomain = new Uint8Array(audiographWindow);
    const window = Float32Array.from({ length: audiographWindow }, (_, index) =>
        0.42 - 0.5 * Math.cos(2 * Math.PI * index / audiographWindow) + 0.08 * Math.cos(4 * Math.PI * index / audiographWindow));
    const frame = { frequency, timeDomain, currentMs: 0 };
    return (samples, time) => {
        // Radix-2 FFT for the same 256-sample spectrum used by the live Helper graph.
        for (let index = 0, bitReversed = 0; index < audiographWindow; index++) {
            const sample = samples[index];
            timeDomain[index] = Math.max(0, Math.min(255, Math.round(128 + sample * 128)));
            real[bitReversed] = sample * window[index];
            imaginary[bitReversed] = 0;
            let bit = audiographWindow / 2;
            while (bit && (bitReversed & bit)) {
                bitReversed ^= bit;
                bit >>= 1;
            }
            bitReversed ^= bit;
        }
        for (let span = 2; span <= audiographWindow; span *= 2) {
            const half = span / 2;
            for (let offset = 0; offset < half; offset++) {
                const realWeight = Math.cos(-2 * Math.PI * offset / span);
                const imaginaryWeight = Math.sin(-2 * Math.PI * offset / span);
                for (let index = offset; index < audiographWindow; index += span) {
                    const pair = index + half;
                    const re = realWeight * real[pair] - imaginaryWeight * imaginary[pair];
                    const im = realWeight * imaginary[pair] + imaginaryWeight * real[pair];
                    real[pair] = real[index] - re;
                    imaginary[pair] = imaginary[index] - im;
                    real[index] += re;
                    imaginary[index] += im;
                }
            }
        }
        for (let index = 0; index < frequency.length; index++) {
            const amplitude = Math.hypot(real[index], imaginary[index]) / audiographWindow;
            const decibels = 20 * Math.log10(amplitude);
            frequency[index] = Math.round(255 * Math.max(0, Math.min(1, (decibels + 100) / 70)));
        }
        frame.currentMs = time * 1000;
        return frame;
    };
}

export function drawAudiograph(context, area, style, position, frame = silence) {
    const width = area.width * 0.55;
    const height = area.height * 0.88;
    const margin = area.width * 0.05;
    const offsets = { left: margin, center: (area.width - width) / 2, right: area.width - width - margin };
    const left = area.x + (offsets[position] ?? offsets.center);
    const top = area.y + (area.height - height) / 2;
    let renderer = renderers.get(context.canvas);
    if (!renderer || renderer.style !== style) {
        const canvas = document.createElement('canvas');
        canvas.width = 360;
        canvas.height = 108;
        renderer = {
            canvas, style, index: -1,
            graph: createAudioGraph(null, {}, {
                frameCanvas: canvas, style, transparentBackground: true, overlayHeader: false,
                attackMs: 85, releaseMs: 350,
            }),
        };
        renderers.set(context.canvas, renderer);
    }
    const index = Math.floor(frame.currentMs * audiographRate / 1000 + 0.000001);
    if (renderer.index !== index || renderer.silent !== (frame === silence)) {
        renderer.graph.renderFrame(frame);
        renderer.index = index;
        renderer.silent = frame === silence;
    }
    context.drawImage(renderer.canvas, left, top, width, height);
}
