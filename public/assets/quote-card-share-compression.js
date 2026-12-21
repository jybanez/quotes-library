import {
    BlobSource, BufferTarget, Conversion, Input, MP4, Mp4OutputFormat, Output,
} from './vendor/mediabunny/mediabunny-1.66.7.min.js';

export const compressedShareByteLimit = 50_000_000;

export async function compressQuoteCardForShare(file, { signal, onProgress, maxBytes = compressedShareByteLimit }) {
    if (file.size < maxBytes) return file;
    signal.throwIfAborted();
    const input = new Input({ source: new BlobSource(file), formats: [MP4] });
    try {
        const [duration, sourceVideo, sourceAudio] = await Promise.all([
            input.computeDuration(), input.getPrimaryVideoTrack(), input.getPrimaryAudioTrack(),
        ]);
        const budget = Math.floor(maxBytes * 8 * 0.90 / duration);
        if (!sourceVideo || !Number.isFinite(budget) || budget < 80_000) {
            throw new Error('This video can’t be compressed to the share limit without shortening it.');
        }
        const [width, height] = await Promise.all([sourceVideo.getDisplayWidth(), sourceVideo.getDisplayHeight()]);
        const audioBitrate = sourceAudio ? Math.min(96_000, Math.floor(budget / 4)) : 0;
        let bitrate = budget - audioBitrate;
        for (let attempt = 0; attempt < 2; attempt++) {
            signal.throwIfAborted();
            const maxEdge = bitrate < 250_000 ? 640 : bitrate < 600_000 ? 960 : bitrate < 1_500_000 ? 1280 : Infinity;
            const resize = Math.max(width, height) > maxEdge
                ? { [width >= height ? 'width' : 'height']: maxEdge } : {};
            const target = new BufferTarget();
            const output = new Output({ format: new Mp4OutputFormat(), target });
            const conversion = await Conversion.init({
                input, output,
                video: { codec: 'avc', bitrate, ...resize },
                audio: sourceAudio ? { codec: 'aac', bitrate: audioBitrate } : undefined,
            });
            if (!conversion.isValid || conversion.discardedTracks.length) {
                throw new Error('This browser couldn’t compress the video with its audio and picture.');
            }
            conversion.onProgress = progress => onProgress?.(progress, attempt > 0);
            const cancel = () => { void conversion.cancel().catch(() => {}); };
            signal.addEventListener('abort', cancel, { once: true });
            try {
                signal.throwIfAborted();
                await conversion.execute();
                signal.throwIfAborted();
            } finally {
                signal.removeEventListener('abort', cancel);
            }
            const bytes = target.buffer?.byteLength ?? 0;
            if (!bytes) throw new Error('The browser returned an empty video.');
            if (bytes < maxBytes) {
                const filename = file.name.replace(/\.mp4$/i, '') + '-share.mp4';
                return new File([target.buffer], filename, { type: 'video/mp4' });
            }
            bitrate = Math.max(32_000, Math.floor(bitrate * maxBytes / bytes * 0.8));
        }
        throw new Error('The compressed video is still too large. Try a shorter video or download the original.');
    } finally {
        input.dispose();
    }
}
