import {
    ALL_FORMATS, AudioBufferSource, BlobSource, BufferTarget, EncodedPacket,
    EncodedVideoPacketSource, Input, Mp4OutputFormat, Output, VideoSampleSink, canEncodeAudio,
} from './vendor/mediabunny/mediabunny-1.66.7.min.js';
import { decodeQuoteCardTracks, loopFade, loopOverlap } from './quote-card-video.js?v=video-loop-transitions';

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
        await writeFrames(async (image, timestamp, duration, keyFrame = timestamp === 0) => {
            const frame = new VideoFrame(image, { timestamp, duration });
            try {
                while (encoder.encodeQueueSize >= 8) {
                    signal.throwIfAborted();
                    if (failure) throw failure;
                    await new Promise(resolve => setTimeout(resolve, 0));
                }
                signal.throwIfAborted();
                if (failure) throw failure;
                encoder.encode(frame, { keyFrame });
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

async function addVideoLoops(source, { packets, metadata }, loopDuration, duration, signal, overlap = 0) {
    const period = loopDuration - overlap;
    const repeatFrom = overlap ? packets.findIndex(packet => packet.timestamp === overlap) : 0;
    if (repeatFrom < 0 || packets[repeatFrom].type !== 'key') throw new Error('The video loop is missing a keyframe.');
    for (let index = 0; index * period + (index ? overlap : 0) < duration; index++) {
        const start = index * period;
        for (let frame = index ? repeatFrom : 0; frame < packets.length; frame++) {
            const packet = packets[frame];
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
        function schedule({ volume, buffer, overlap = 0, clipDuration }, startAt,
            stopAt = startAt + buffer.duration, loopStart = startAt) {
            if (startAt >= blockEnd || stopAt <= blockStart) return;
            const node = context.createBufferSource();
            node.buffer = buffer;
            const gain = context.createGain();
            node.connect(gain).connect(context.destination);
            const start = Math.max(startAt, blockStart);
            gain.gain.value = volume;
            if (overlap) {
                const end = Math.min(stopAt, blockEnd);
                const fadeInEnd = loopStart + (loopStart > 0 ? overlap : 0);
                const fadeOutStart = loopStart + clipDuration - overlap;
                const fadeOutEnd = loopStart + clipDuration;
                const value = at => volume * Math.max(0, Math.min(1,
                    loopStart > 0 ? (at - loopStart) / overlap : 1, (fadeOutEnd - at) / overlap));
                gain.gain.setValueAtTime(value(start), start - blockStart);
                for (const boundary of [fadeInEnd, fadeOutStart, fadeOutEnd]) {
                    if (boundary > start && boundary < end) {
                        gain.gain.linearRampToValueAtTime(value(boundary), boundary - blockStart);
                    }
                }
                gain.gain.linearRampToValueAtTime(value(end), end - blockStart);
            }
            node.start(start - blockStart, start - startAt, stopAt - start);
        }
        for (const track of decoded) {
            if (!track.loopDuration) {
                schedule(track, track.startAt);
                continue;
            }
            const firstLoop = Math.max(0, Math.floor((blockStart - (track.overlap ?? 0)) / track.loopDuration));
            for (let base = firstLoop * track.loopDuration; base < blockEnd; base += track.loopDuration) {
                const startAt = base + track.startAt;
                schedule(track, startAt, Math.min(base + (track.clipDuration ?? track.loopDuration), startAt + track.buffer.duration), base);
            }
        }
        const buffer = await context.startRendering();
        signal.throwIfAborted();
        await source.add(buffer);
    }
    source.close();
}

async function encodeMovingLoop(canvas, config, inputTrack, draw, duration, fadeAt, signal, onProgress, overlap) {
    const sink = new VideoSampleSink(inputTrack);
    const incomingSink = overlap ? new VideoSampleSink(inputTrack) : null;
    const firstTimestamp = await inputTrack.getFirstTimestamp();
    const fps = config.framerate;
    const frames = [];
    const period = duration - overlap;
    for (let index = 0; index / fps < overlap; index++) frames.push(index / fps);
    for (let index = 0; overlap + index / fps < duration; index++) frames.push(overlap + index / fps);
    const incomingFrames = incomingSink?.samplesAtTimestamps(
        frames.filter(time => time >= period).map(time => Math.max(firstTimestamp, time - period)),
    );
    return encodeLoop(config, signal, async enqueue => {
        let index = 0;
        try {
            // Hold the first frame through any lead-in before its timestamp.
            for await (const frame of sink.samplesAtTimestamps(frames.map(time => Math.max(firstTimestamp, time)))) {
                const time = frames[index];
                let incoming;
                try {
                    signal.throwIfAborted();
                    if (!frame) throw new Error('The video background is missing a frame.');
                    if (incomingFrames && time >= period) incoming = (await incomingFrames.next()).value;
                    if (incomingFrames && time >= period && !incoming) throw new Error('The video crossfade is missing a frame.');
                    draw(frame, fadeAt(time), incoming, incoming ? (time - period) / overlap : 0);
                } finally {
                    frame?.close();
                    incoming?.close();
                }
                const timestamp = Math.round(time * 1e6);
                const end = Math.round((frames[index + 1] ?? duration) * 1e6);
                if (end > timestamp) await enqueue(canvas, timestamp, end - timestamp, time === 0 || time === overlap);
                index++;
                if (index % fps === 0) onProgress?.(`Encoding video… ${Math.floor(index / frames.length * 100)}%`);
            }
        } finally {
            await incomingFrames?.return();
        }
    });
}

export async function renderOfflineQuoteCard(canvas, draw, options) {
    const { clip, clipDuration, clipVolume, duration, loopTransition, signal } = options;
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
        const overlap = loopOverlap(clipDuration, duration, loopTransition);
        const clipAudio = audioTrack && {
            blob, startAt: Math.max(0, await audioTrack.getFirstTimestamp()), volume: clipVolume,
            clipDuration, loopDuration: clipDuration - overlap, overlap,
        };
        return await renderQuoteCard(canvas, draw, options, videoTrack, clipAudio, overlap);
    } finally {
        signal.removeEventListener('abort', dispose);
        dispose();
    }
}

async function renderQuoteCard(canvas, draw, { duration, quoteId, tracks, buffers, signal, onProgress, clipDuration, loopTransition },
    videoTrack, clipAudio, overlap = 0) {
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
            const fadeAt = time => loopFade(time, clipDuration, duration, loopTransition);
            const loop = videoTrack
                ? await encodeMovingLoop(canvas, config, videoTrack, draw, loopDuration, fadeAt, signal, onProgress, overlap)
                : await encodeStillLoop(canvas, config, signal);
            if (videoTrack) onProgress?.('Assembling MP4…');
            await addVideoLoops(video, loop, loopDuration, duration, signal, overlap);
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
