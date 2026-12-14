export async function recordQuoteCard(canvas, draw, { clip, clipVolume = 0, music, duration, signal, quoteId }) {
    const includeClipAudio = Boolean(clip && clipVolume > 0);
    const videoTypes = music || includeClipAudio
        ? ['video/webm;codecs=vp8,opus', 'video/mp4;codecs=avc1,mp4a.40.2', 'video/webm']
        : ['video/webm;codecs=vp8', 'video/mp4', 'video/webm'];
    const mimeType = typeof MediaRecorder === 'function'
        && videoTypes.find(type => MediaRecorder.isTypeSupported(type));
    if (!mimeType || typeof canvas.captureStream !== 'function') {
        throw new Error('This browser can’t export short videos.');
    }

    let stream;
    let audioContext;
    let audioStream;
    let recordingClip = clip;
    let musicSource;
    let recorder;
    let frame;
    let timer;
    let cancel;
    try {
        if (music || includeClipAudio) {
            audioContext = new AudioContext();
            await audioContext.resume();
            const destination = audioContext.createMediaStreamDestination();
            audioStream = destination.stream;
            if (includeClipAudio) {
                // A new element lets each export own its audio graph and leaves preview volume intact.
                recordingClip = clip.cloneNode();
                recordingClip.loop = recordingClip.playsInline = true;
                recordingClip.muted = false;
                recordingClip.volume = 1;
                const source = audioContext.createMediaElementSource(recordingClip);
                const gain = audioContext.createGain();
                gain.gain.value = clipVolume;
                source.connect(gain).connect(destination);
            }
            if (music) {
                const response = await fetch(music, { signal });
                if (!response.ok) throw new Error('The selected music could not be loaded.');
                const buffer = await audioContext.decodeAudioData(await response.arrayBuffer());
                musicSource = audioContext.createBufferSource();
                musicSource.buffer = buffer;
                musicSource.loop = true;
                musicSource.connect(destination);
            }
        }
        signal.throwIfAborted();
        if (recordingClip) {
            recordingClip.currentTime = 0;
            await recordingClip.play();
        }
        signal.throwIfAborted();
        draw(recordingClip);
        stream = canvas.captureStream(30);
        for (const track of audioStream?.getAudioTracks() ?? []) stream.addTrack(track);
        recorder = new MediaRecorder(stream, { mimeType, videoBitsPerSecond: 5_000_000 });
        const chunks = [];
        const recording = new Promise((resolve, reject) => {
            recorder.ondataavailable = event => { if (event.data.size) chunks.push(event.data); };
            recorder.onerror = () => reject(new Error('The browser couldn’t encode the video.'));
            recorder.onstop = () => {
                const type = recorder.mimeType || mimeType;
                const extension = type.startsWith('video/mp4') ? 'mp4' : 'webm';
                if (chunks.length) resolve(new File(chunks, `quote-${quoteId}-${canvas.width}x${canvas.height}.${extension}`, { type }));
                else reject(new Error('The browser returned an empty video.'));
            };
            cancel = () => reject(signal.reason);
            signal.addEventListener('abort', cancel, { once: true });
            recorder.start();
            musicSource?.start();
            function paint() {
                try {
                    draw(recordingClip);
                    stream.getVideoTracks()[0].requestFrame?.();
                } catch (error) {
                    reject(error);
                }
            }
            paint();
            frame = setInterval(paint, 1000 / 30);
            timer = setTimeout(() => { if (recorder.state !== 'inactive') recorder.stop(); }, duration * 1000);
        });
        const file = await recording;
        const url = URL.createObjectURL(file);
        try {
            const video = document.createElement('video');
            const validation = AbortSignal.any([signal, AbortSignal.timeout(8000)]);
            await new Promise((resolve, reject) => {
                video.addEventListener('loadedmetadata', resolve, { once: true, signal: validation });
                video.addEventListener('error', reject, { once: true, signal: validation });
                validation.addEventListener('abort', reject, { once: true });
                video.src = url;
            });
            if (video.videoWidth !== canvas.width || video.videoHeight !== canvas.height) {
                throw new Error('The encoded video did not contain a full-size video track.');
            }
            return file;
        } catch (error) {
            signal.throwIfAborted();
            throw new Error('The browser couldn’t create a playable video.', { cause: error });
        } finally {
            URL.revokeObjectURL(url);
        }
    } finally {
        clearTimeout(timer);
        clearInterval(frame);
        if (cancel) signal.removeEventListener('abort', cancel);
        if (recorder && recorder.state !== 'inactive') recorder.stop();
        stream?.getTracks().forEach(track => track.stop());
        audioStream?.getTracks().forEach(track => track.stop());
        recordingClip?.pause();
        if (recordingClip !== clip) {
            recordingClip.removeAttribute('src');
            recordingClip.load();
        }
        if (audioContext) await audioContext.close();
    }
}
