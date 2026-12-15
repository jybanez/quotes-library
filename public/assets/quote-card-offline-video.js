import {
    AudioBufferSource, BufferTarget, EncodedPacket, EncodedVideoPacketSource, Mp4OutputFormat, Output, canEncodeAudio,
} from './vendor/mediabunny/mediabunny-1.66.7.min.js';
import { decodeQuoteCardTracks } from './quote-card-video.js?v=custom-video-duration';

const sampleRate = 48000;
const channels = 2;
const blockFrames = 15 * sampleRate;
const audioBitrate = 128000;
const frameRate = 15;
const loopFrames = 4 * frameRate;

async function encodeStillLoop(canvas, config, signal) {
    const packets = [];
    let metadata;
    let failure;
    const encoder = new VideoEncoder({
        output(chunk, info) {
            packets.push(EncodedPacket.fromEncodedChunk(chunk));
            metadata ??= info;
        },
        error(error) { failure = error; },
    });
    const close = () => { if (encoder.state !== 'closed') encoder.close(); };
    signal.addEventListener('abort', close, { once: true });
    try {
        signal.throwIfAborted();
        encoder.configure(config);
        const { width, height } = canvas;
        const { data } = canvas.getContext('2d').getImageData(0, 0, width, height);
        const image = new VideoFrame(data, { format: 'RGBA', codedWidth: width, codedHeight: height, timestamp: 0 });
        try {
            for (let index = 0; index < loopFrames; index++) {
                while (encoder.encodeQueueSize >= 8) {
                    signal.throwIfAborted();
                    if (failure) throw failure;
                    await new Promise(resolve => setTimeout(resolve, 0));
                }
                signal.throwIfAborted();
                if (failure) throw failure;
                const timestamp = Math.round(index * 1e6 / frameRate);
                const duration = Math.round((index + 1) * 1e6 / frameRate) - timestamp;
                const frame = new VideoFrame(image, { timestamp, duration });
                try {
                    encoder.encode(frame, { keyFrame: index === 0 });
                } finally {
                    frame.close();
                }
            }
        } finally {
            image.close();
        }
        await encoder.flush();
        if (failure) throw failure;
        if (packets.length !== loopFrames || packets[0].type !== 'key'
            || packets.some((packet, index) => Math.abs(packet.timestamp - index / frameRate) > 0.000001)) {
            throw new Error('The browser did not encode a reusable still-image frame sequence.');
        }
        return { packets, metadata };
    } finally {
        signal.removeEventListener('abort', close);
        close();
    }
}

async function addStillFrames(source, loop, duration, signal) {
    // Reuse the short keyframe-led sequence without re-encoding the image.
    const count = Math.ceil(duration * frameRate);
    for (let index = 0; index < count; index++) {
        signal.throwIfAborted();
        const timestamp = index / frameRate;
        const end = Math.min((index + 1) / frameRate, duration);
        const packet = loop.packets[index % loopFrames].clone({ timestamp, duration: end - timestamp });
        await source.add(packet, index === 0 ? loop.metadata : undefined);
    }
    source.close();
}

async function addMixedAudio(source, decoded, duration, signal) {
    const totalFrames = Math.ceil(duration * sampleRate);
    for (let frame = 0; frame < totalFrames; frame += blockFrames) {
        signal.throwIfAborted();
        const length = Math.min(blockFrames, totalFrames - frame);
        const context = new OfflineAudioContext(channels, length, sampleRate);
        const blockStart = frame / sampleRate;
        const blockEnd = (frame + length) / sampleRate;
        for (const { volume, startAt, buffer } of decoded) {
            if (startAt >= blockEnd || startAt + buffer.duration <= blockStart) continue;
            const node = context.createBufferSource();
            node.buffer = buffer;
            const gain = context.createGain();
            gain.gain.value = volume;
            node.connect(gain).connect(context.destination);
            node.start(Math.max(0, startAt - blockStart), Math.max(0, blockStart - startAt));
        }
        const buffer = await context.startRendering();
        signal.throwIfAborted();
        await source.add(buffer);
    }
    source.close();
}

export async function renderStillQuoteCard(canvas, { duration, quoteId, tracks, buffers, signal, onProgress }) {
    const hasAudio = tracks.length > 0;
    const config = {
        codec: 'avc1.640028', width: canvas.width, height: canvas.height,
        bitrate: 8000000, framerate: frameRate, latencyMode: 'realtime', hardwareAcceleration: 'no-preference',
    };
    signal.throwIfAborted();
    const [videoSupport, audioSupport] = await Promise.all([
        VideoEncoder.isConfigSupported(config),
        !hasAudio || canEncodeAudio('aac', { numberOfChannels: channels, sampleRate, bitrate: audioBitrate }),
    ]);
    signal.throwIfAborted();
    if (!videoSupport.supported || !audioSupport) return null;

    const target = new BufferTarget();
    const output = new Output({ format: new Mp4OutputFormat(), target });
    const video = new EncodedVideoPacketSource('avc');
    const audio = hasAudio ? new AudioBufferSource({ codec: 'aac', bitrate: audioBitrate }) : null;
    output.addVideoTrack(video);
    if (audio) output.addAudioTrack(audio);
    const abort = () => { void output.cancel().catch(() => {}); };
    signal.addEventListener('abort', abort, { once: true });
    let complete = false;
    try {
        onProgress?.(audio ? 'Mixing audio and encoding video…' : 'Encoding video…');
        const audible = tracks.filter(track => track.volume > 0 && track.startAt < duration);
        const [decoded, loop] = await Promise.all([
            audio ? decodeQuoteCardTracks(new OfflineAudioContext(channels, 1, sampleRate), audible, buffers, signal) : [],
            encodeStillLoop(canvas, config, signal),
        ]);
        signal.throwIfAborted();
        await output.start();
        await Promise.all([
            addStillFrames(video, loop, duration, signal),
            audio && addMixedAudio(audio, decoded, duration, signal),
        ]);
        signal.throwIfAborted();
        await output.finalize();
        signal.throwIfAborted();
        if (!target.buffer?.byteLength) throw new Error('The browser returned an empty video.');
        complete = true;
        const filename = 'quote-' + quoteId + '-' + canvas.width + 'x' + canvas.height + '.mp4';
        return new File([target.buffer], filename, { type: 'video/mp4' });
    } finally {
        signal.removeEventListener('abort', abort);
        if (!complete) await output.cancel().catch(() => {});
    }
}
