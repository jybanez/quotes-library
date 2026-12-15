import {
    ALL_FORMATS, AudioBufferSource, BlobSource, BufferTarget, EncodedPacket,
    EncodedVideoPacketSource, Input, Mp4OutputFormat, Output, VideoSampleSink, canEncodeAudio,
} from './vendor/mediabunny/mediabunny-1.66.7.min.js';
import { decodeQuoteCardTracks } from './quote-card-video.js?v=video-loop-progress';

const sampleRate = 48000;
const channels = 2;
const blockFrames = 15 * sampleRate;
const audioBitrate = 128000;
const frameRate = 15;
const loopFrames = 4 * frameRate;
const maxMotionFrameRate = 30;

async function encodeLoop(config, signal, writeFrames) {
    const packets = [];
    let frameCount = 0;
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
        await writeFrames(async (image, timestamp, duration) => {
            const frame = new VideoFrame(image, { timestamp, duration });
            try {
                while (encoder.encodeQueueSize >= 8) {
                    signal.throwIfAborted();
                    if (failure) throw failure;
                    await new Promise(resolve => setTimeout(resolve, 0));
                }
                signal.throwIfAborted();
                if (failure) throw failure;
                encoder.encode(frame, { keyFrame: timestamp === 0 });
                frameCount++;
            } finally {
                frame.close();
            }
        });
        await encoder.flush();
        if (failure) throw failure;
        if (packets.length !== frameCount || packets[0]?.type !== 'key' || packets[0].timestamp !== 0 || packets.some((packet, index) =>
            packet.timestamp <= (packets[index - 1]?.timestamp ?? -1))) {
            throw new Error('The browser did not encode a reusable video sequence.');
        }
        return { packets, metadata };
    } finally {
        signal.removeEventListener('abort', close);
        close();
    }
}

function encodeStillLoop(canvas, config, signal) {
    return encodeLoop(config, signal, async enqueue => {
        const { width, height } = canvas;
        const { data } = canvas.getContext('2d').getImageData(0, 0, width, height);
        const image = new VideoFrame(data, { format: 'RGBA', codedWidth: width, codedHeight: height, timestamp: 0 });
        try {
            for (let index = 0; index < loopFrames; index++) {
                const timestamp = Math.round(index * 1e6 / frameRate);
                const duration = Math.round((index + 1) * 1e6 / frameRate) - timestamp;
                await enqueue(image, timestamp, duration);
            }
        } finally {
            image.close();
        }
    });
}

async function addVideoLoops(source, { packets, metadata }, loopDuration, duration, signal) {
    for (let index = 0; index * loopDuration < duration; index++) {
        const start = index * loopDuration;
        for (const [frame, packet] of packets.entries()) {
            signal.throwIfAborted();
            const timestamp = start + packet.timestamp;
            if (timestamp >= duration) break;
            const next = packets[frame + 1]?.timestamp ?? loopDuration;
            const end = Math.min(duration, start + next);
            if (end <= timestamp) continue;
            await source.add(packet.clone({ timestamp, duration: end - timestamp }), index === 0 && frame === 0 ? metadata : undefined);
        }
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
        function schedule({ volume, buffer }, startAt, stopAt = startAt + buffer.duration) {
            if (startAt >= blockEnd || stopAt <= blockStart) return;
            const node = context.createBufferSource();
            node.buffer = buffer;
            const gain = context.createGain();
            gain.gain.value = volume;
            node.connect(gain).connect(context.destination);
            const start = Math.max(startAt, blockStart);
            node.start(start - blockStart, start - startAt, stopAt - start);
        }
        for (const track of decoded) {
            if (!track.loopDuration) {
                schedule(track, track.startAt);
                continue;
            }
            const firstLoop = Math.floor(blockStart / track.loopDuration);
            for (let base = firstLoop * track.loopDuration; base < blockEnd; base += track.loopDuration) {
                const startAt = base + track.startAt;
                schedule(track, startAt, Math.min(base + track.loopDuration, startAt + track.buffer.duration));
            }
        }
        const buffer = await context.startRendering();
        signal.throwIfAborted();
        await source.add(buffer);
    }
    source.close();
}

async function encodeMovingLoop(canvas, config, inputTrack, draw, duration, signal, onProgress) {
    const sink = new VideoSampleSink(inputTrack);
    const firstTimestamp = await inputTrack.getFirstTimestamp();
    const fps = config.framerate;
    const frameCount = Math.ceil(duration * fps);
    function* times() {
        // Some clips have no frame at zero. Hold their first video frame through the lead-in.
        for (let frame = 0; frame < frameCount; frame++) yield Math.max(firstTimestamp, frame / fps);
    }
    return encodeLoop(config, signal, async enqueue => {
        let index = 0;
        for await (const frame of sink.samplesAtTimestamps(times())) {
            try {
                signal.throwIfAborted();
                if (!frame) throw new Error('The video background is missing a frame.');
                draw(frame);
            } finally {
                frame?.close();
            }
            const timestamp = Math.round(index * 1e6 / fps);
            const end = Math.round(Math.min((index + 1) / fps, duration) * 1e6);
            if (end > timestamp) await enqueue(canvas, timestamp, end - timestamp);
            index++;
            if (index % fps === 0) onProgress?.(`Encoding video… ${Math.floor(index / frameCount * 100)}%`);
        }
    });
}

export async function renderOfflineQuoteCard(canvas, draw, options) {
    const { clip, clipDuration, clipVolume, signal } = options;
    if (!clip) return renderQuoteCard(canvas, draw, options);
    if (!Number.isFinite(clipDuration) || clipDuration <= 0) return null;
    options.onProgress?.('Loading background video…');
    const response = await fetch(clip.currentSrc || clip.src, { signal });
    if (!response.ok) throw new Error('The video background could not be loaded.');
    const blob = await response.blob();
    const input = new Input({ source: new BlobSource(blob), formats: ALL_FORMATS });
    const dispose = () => input.dispose();
    signal.addEventListener('abort', dispose, { once: true });
    try {
        signal.throwIfAborted();
        const videoTrack = await input.getPrimaryVideoTrack();
        if (!videoTrack || !await videoTrack.canDecode()) return null;
        const audioTrack = clipVolume > 0 ? await input.getPrimaryAudioTrack() : null;
        const clipAudio = audioTrack && {
            blob, startAt: Math.max(0, await audioTrack.getFirstTimestamp()), volume: clipVolume, loopDuration: clipDuration,
        };
        return await renderQuoteCard(canvas, draw, options, videoTrack, clipAudio);
    } finally {
        signal.removeEventListener('abort', dispose);
        dispose();
    }
}

async function renderQuoteCard(canvas, draw, { duration, quoteId, tracks, buffers, signal, onProgress, clipDuration },
    videoTrack, clipAudio) {
    const hasAudio = tracks.length > 0 || Boolean(clipAudio);
    const packetRate = videoTrack && (await videoTrack.computePacketStats(60)).averagePacketRate;
    const fps = videoTrack
        ? Math.max(15, Math.min(maxMotionFrameRate, Math.round(packetRate) || maxMotionFrameRate))
        : frameRate;
    const config = {
        codec: 'avc1.640028', width: canvas.width, height: canvas.height,
        bitrate: videoTrack ? 5000000 : 8000000, framerate: fps,
        latencyMode: 'realtime', hardwareAcceleration: 'no-preference',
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
        const decodeAudio = async () => {
            const context = new OfflineAudioContext(channels, 1, sampleRate);
            const decoded = await decodeQuoteCardTracks(context, audible, buffers, signal);
            if (clipAudio) decoded.push({ ...clipAudio, buffer: await context.decodeAudioData(await clipAudio.blob.arrayBuffer()) });
            return decoded;
        };
        const addAudio = async () => {
            if (audio) await addMixedAudio(audio, await decodeAudio(), duration, signal);
        };
        const addVideo = async () => {
            const loopDuration = videoTrack ? Math.min(duration, clipDuration) : loopFrames / frameRate;
            const loop = videoTrack
                ? await encodeMovingLoop(canvas, config, videoTrack, draw, loopDuration, signal, onProgress)
                : await encodeStillLoop(canvas, config, signal);
            if (videoTrack) onProgress?.('Assembling MP4…');
            await addVideoLoops(video, loop, loopDuration, duration, signal);
        };
        signal.throwIfAborted();
        await output.start();
        await Promise.all([addVideo(), addAudio()]);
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
