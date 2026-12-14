import {
    AudioBufferSource, BufferTarget, EncodedPacket, EncodedVideoPacketSource, Output, WebMOutputFormat, canEncodeAudio,
} from './vendor/mediabunny/mediabunny-1.66.7.min.js';
import { decodeQuoteCardTracks } from './quote-card-video.js?v=offline-still-export';

const sampleRate = 48000;
const channels = 2;
const blockFrames = 15 * sampleRate;
const audioConfig = { codec: 'opus', bitrate: 128000 };
const keyFrameSpacing = 5;

async function encodeStillFrame(canvas, config, signal) {
    let packet;
    let metadata;
    let failure;
    const encoder = new VideoEncoder({
        output(chunk, info) {
            packet = EncodedPacket.fromEncodedChunk(chunk);
            metadata = info;
        },
        error(error) { failure = error; },
    });
    const close = () => { if (encoder.state !== 'closed') encoder.close(); };
    signal.addEventListener('abort', close, { once: true });
    try {
        signal.throwIfAborted();
        encoder.configure(config);
        const { width, height } = canvas;
        // Use CPU pixels so the encoder never depends on reading a live GPU texture.
        const { data } = canvas.getContext('2d').getImageData(0, 0, width, height);
        const frame = new VideoFrame(data, { format: 'RGBA', codedWidth: width, codedHeight: height, timestamp: 0 });
        try {
            encoder.encode(frame, { keyFrame: true });
        } finally {
            frame.close();
        }
        await encoder.flush();
        if (failure) throw failure;
        if (!packet) throw new Error('The browser did not encode the quote image.');
        return { packet, metadata };
    } finally {
        signal.removeEventListener('abort', close);
        close();
    }
}

async function addStillFrames(source, frame, duration, signal) {
    // Every packet is an independent copy of the same image, so the file stays seekable.
    for (let time = 0; time < duration; time += keyFrameSpacing) {
        signal.throwIfAborted();
        const packet = frame.packet.clone({ timestamp: time, duration: Math.min(keyFrameSpacing, duration - time) });
        await source.add(packet, time === 0 ? frame.metadata : undefined);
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
    const config = {
        codec: 'vp8', width: canvas.width, height: canvas.height, bitrate: 2000000,
        hardwareAcceleration: 'prefer-software',
    };
    const [videoSupport, audioSupport] = await Promise.all([
        VideoEncoder.isConfigSupported(config),
        canEncodeAudio(audioConfig.codec, { numberOfChannels: channels, sampleRate, bitrate: audioConfig.bitrate }),
    ]);
    signal.throwIfAborted();
    if (!videoSupport.supported || !audioSupport) return null;

    const target = new BufferTarget();
    const output = new Output({ format: new WebMOutputFormat(), target });
    const video = new EncodedVideoPacketSource('vp8');
    const audio = new AudioBufferSource(audioConfig);
    output.addVideoTrack(video);
    output.addAudioTrack(audio);
    const abort = () => { void output.cancel().catch(() => {}); };
    signal.addEventListener('abort', abort, { once: true });
    let complete = false;
    try {
        onProgress?.('Mixing audio and encoding video…');
        const decoder = new OfflineAudioContext(channels, 1, sampleRate);
        const audible = tracks.filter(track => track.volume > 0 && track.startAt < duration);
        const [decoded, frame] = await Promise.all([
            decodeQuoteCardTracks(decoder, audible, buffers, signal),
            encodeStillFrame(canvas, config, signal),
        ]);
        signal.throwIfAborted();
        await output.start();
        await Promise.all([
            addStillFrames(video, frame, duration, signal),
            addMixedAudio(audio, decoded, duration, signal),
        ]);
        signal.throwIfAborted();
        await output.finalize();
        signal.throwIfAborted();
        if (!target.buffer?.byteLength) throw new Error('The browser returned an empty video.');
        complete = true;
        return new File([target.buffer], 'quote-' + quoteId + '-' + canvas.width + 'x' + canvas.height + '.webm', { type: 'video/webm' });
    } finally {
        signal.removeEventListener('abort', abort);
        if (!complete) await output.cancel().catch(() => {});
    }
}

