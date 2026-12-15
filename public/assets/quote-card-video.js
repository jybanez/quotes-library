import { releaseVideo } from './customer-image-library.js?v=video-section';

export function clipTime(clip, position, duration = clip.duration) {
    return Number.isFinite(duration) && duration > 0 ? position % duration : 0;
}

export async function loadMediaDuration(url, signal, video) {
    const media = document.createElement(video ? 'video' : 'audio');
    media.preload = 'metadata';
    const done = new AbortController();
    const wait = AbortSignal.any([signal, done.signal, AbortSignal.timeout(20000)]);
    const valid = value => Number.isFinite(value) && value > 0;
    try {
        return await new Promise((resolve, reject) => {
            wait.throwIfAborted();
            const checkDuration = () => {
                if (valid(media.duration)) resolve(media.duration);
            };
            media.addEventListener('durationchange', checkDuration, { signal: wait });
            media.addEventListener('loadedmetadata', () => {
                if (valid(media.duration)) {
                    resolve(media.duration);
                    return;
                }
                // Some WebM files omit duration. Seeking past the last frame lets the browser find it.
                const endProbe = Number.MAX_SAFE_INTEGER;
                media.addEventListener('seeked', () => {
                    if (valid(media.duration)) resolve(media.duration);
                    else if (valid(media.currentTime) && media.currentTime < endProbe) resolve(media.currentTime);
                    else reject(new Error('The media duration is unavailable.'));
                }, { once: true, signal: wait });
                try {
                    media.currentTime = endProbe;
                } catch (error) {
                    reject(error);
                }
            }, { once: true, signal: wait });
            media.addEventListener('error', reject, { once: true, signal: wait });
            wait.addEventListener('abort', () => reject(wait.reason), { once: true });
            media.src = url;
        });
    } finally {
        done.abort();
        media.removeAttribute('src');
        media.load();
    }
}

export function decodeQuoteCardTracks(context, tracks, buffers, signal) {
    return Promise.all(tracks.map(async track => {
        let buffer = buffers.get(track.url);
        if (!buffer) {
            const response = await fetch(track.url, { signal });
            if (!response.ok) throw new Error('A selected audio track could not be loaded.');
            buffer = await context.decodeAudioData(await response.arrayBuffer());
            signal.throwIfAborted();
            buffers.set(track.url, buffer);
        }
        return { ...track, buffer };
    }));
}

export async function prepareQuoteCardPlayback({ clip, clipDuration, clipVolume, tracks, buffers, signal, exportAudio = false }) {
    const audible = tracks.filter(track => track.volume > 0);
    const clipAudio = Boolean(clip && clipVolume > 0);
    const context = clipAudio || audible.length ? new AudioContext() : null;
    const destination = context && exportAudio ? context.createMediaStreamDestination() : null;
    const output = destination ?? context?.destination;
    const video = clip?.cloneNode();
    const clipGain = clipAudio ? context.createGain() : null;
    let started = 0;
    let closed = false;

    function close() {
        if (closed) return;
        closed = true;
        signal.removeEventListener('abort', close);
        if (video) releaseVideo(video);
        destination?.stream.getTracks().forEach(track => track.stop());
        if (context && context.state !== 'closed') void context.close();
    }

    const now = () => context ? context.currentTime : performance.now() / 1000;
    try {
        signal.throwIfAborted();
        signal.addEventListener('abort', close, { once: true });
        await context?.resume();
        if (video) {
            video.loop = video.playsInline = true;
            video.volume = 1;
            video.muted = !clipAudio;
            if (clipGain) {
                clipGain.gain.value = 0;
                context.createMediaElementSource(video).connect(clipGain).connect(output);
            }
        }
        const decoded = await decodeQuoteCardTracks(context, audible, buffers, signal);
        signal.throwIfAborted();
        return {
            video, audioStream: destination?.stream, elapsed: () => Math.max(0, now() - started), close,
            async start(position, beforeStart) {
                signal.throwIfAborted();
                if (video) {
                    video.currentTime = clipTime(clip, position, clipDuration);
                    await video.play();
                }
                signal.throwIfAborted();
                beforeStart?.();
                started = now();
                if (destination) {
                    const silence = context.createConstantSource();
                    silence.offset.value = 0;
                    silence.connect(destination);
                    silence.start(started);
                }
                if (clipGain) clipGain.gain.setValueAtTime(clipVolume, started);
                for (const { volume, startAt, buffer } of decoded) {
                    const offset = Math.max(0, position - startAt);
                    if (offset >= buffer.duration) continue;
                    const source = context.createBufferSource();
                    source.buffer = buffer;
                    const gain = context.createGain();
                    gain.gain.value = volume;
                    source.connect(gain).connect(output);
                    source.start(started + Math.max(0, startAt - position), offset);
                }
            },
        };
    } catch (error) {
        close();
        throw error;
    }
}

async function validateQuoteCardVideo(file, canvas, signal, duration) {
    const url = URL.createObjectURL(file);
    try {
        const video = document.createElement('video');
        const validation = AbortSignal.any([signal, AbortSignal.timeout(8000)]);
        await new Promise((resolve, reject) => {
            validation.throwIfAborted();
            video.addEventListener('loadedmetadata', resolve, { once: true, signal: validation });
            video.addEventListener('error', reject, { once: true, signal: validation });
            validation.addEventListener('abort', reject, { once: true, signal: validation });
            video.src = url;
        });
        if (video.videoWidth !== canvas.width || video.videoHeight !== canvas.height) {
            throw new Error('The encoded video did not contain a full-size video track.');
        }
        if (duration !== undefined && (!Number.isFinite(video.duration) || Math.abs(video.duration - duration) > 0.1)) {
            throw new Error('The encoded video duration did not match the card duration.');
        }
        return file;
    } catch (error) {
        signal.throwIfAborted();
        throw new Error('The browser couldn’t create a playable video.', { cause: error });
    } finally {
        URL.revokeObjectURL(url);
    }
}

export async function exportQuoteCard(canvas, draw, options) {
    const { clip, clipVolume, tracks, signal, onProgress } = options;
    const canMixOffline = typeof OfflineAudioContext === 'function' && typeof AudioEncoder === 'function';
    const needsAudio = tracks.length > 0 || (clip && clipVolume > 0);
    if (typeof VideoEncoder === 'function' && (!clip || typeof VideoDecoder === 'function') && (!needsAudio || canMixOffline)) {
        try {
            draw(clip);
            const { renderOfflineQuoteCard } = await import('./quote-card-offline-video.js?v=6');
            const file = await renderOfflineQuoteCard(canvas, draw, options);
            if (file) return await validateQuoteCardVideo(file, canvas, signal, options.duration);
        } catch (error) {
            signal.throwIfAborted();
            console.warn('Offline Quote Card export could not finish. Falling back to recording.', error);
        }
    }
    signal.throwIfAborted();
    onProgress?.('Recording video… Keep this tab open.');
    return recordQuoteCard(canvas, draw, options);
}

export async function recordQuoteCard(canvas, draw, { duration, quoteId, signal, ...options }) {
    const playback = await prepareQuoteCardPlayback({ ...options, signal, exportAudio: true });
    let stream;
    let recorder;
    let frame;
    let cancel;
    try {
        const videoTypes = playback.audioStream
            ? ['video/mp4;codecs=avc1,mp4a.40.2', 'video/mp4']
            : ['video/mp4;codecs=avc1', 'video/mp4'];
        const mimeType = typeof MediaRecorder === 'function' && videoTypes.find(type => MediaRecorder.isTypeSupported(type));
        if (!mimeType || typeof canvas.captureStream !== 'function') {
            throw new Error('This browser can’t export MP4 video. Try a browser that supports MP4 recording.');
        }

        let recording;
        await playback.start(0, () => {
            draw(playback.video);
            stream = canvas.captureStream(30);
            for (const track of playback.audioStream?.getAudioTracks() ?? []) stream.addTrack(track);
            recorder = new MediaRecorder(stream, { mimeType, videoBitsPerSecond: 5_000_000 });
            const chunks = [];
            recording = new Promise((resolve, reject) => {
                recorder.ondataavailable = event => { if (event.data.size) chunks.push(event.data); };
                recorder.onerror = () => reject(new Error('The browser couldn’t encode the video.'));
                recorder.onstop = () => {
                    const type = chunks[0]?.type || recorder.mimeType || mimeType;
                    if (!chunks.length) reject(new Error('The browser returned an empty video.'));
                    else if (type.split(';', 1)[0] !== 'video/mp4') reject(new Error('The browser did not return an MP4 video.'));
                    else resolve(new File(chunks, 'quote-' + quoteId + '-' + canvas.width + 'x' + canvas.height + '.mp4', { type: 'video/mp4' }));
                };
                cancel = () => reject(signal.reason);
                signal.addEventListener('abort', cancel, { once: true });
                recorder.start();
                frame = setInterval(() => {
                    try {
                        if (playback.elapsed() >= duration) {
                            clearInterval(frame);
                            recorder.stop();
                            return;
                        }
                        draw(playback.video);
                        stream.getVideoTracks()[0].requestFrame?.();
                    } catch (error) {
                        reject(error);
                    }
                }, 1000 / 30);
            });
            void recording.catch(() => {});
        });
        const file = await recording;
        return await validateQuoteCardVideo(file, canvas, signal);
    } finally {
        clearInterval(frame);
        if (cancel) signal.removeEventListener('abort', cancel);
        if (recorder && recorder.state !== 'inactive') recorder.stop();
        stream?.getTracks().forEach(track => track.stop());
        playback.close();
    }
}
