import { esc, fmtDuration } from './util.js';

/**
 * Records a voice message with the MediaRecorder API.
 *
 * Why we measure the duration ourselves: browsers write WebM recordings
 * without a duration in the file header, so <audio> reports 0:00 / Infinity.
 * We time the recording and send the length to the server with the file.
 */
export class VoiceRecorder {
    static supported() {
        return !!(navigator.mediaDevices?.getUserMedia && window.MediaRecorder);
    }

    static pickMimeType() {
        const types = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'];
        return types.find((t) => MediaRecorder.isTypeSupported?.(t)) || '';
    }

    async start(onTick) {
        this.stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } });
        const mimeType = VoiceRecorder.pickMimeType();
        this.recorder = new MediaRecorder(this.stream, mimeType ? { mimeType } : undefined);
        this.chunks = [];
        this.recorder.ondataavailable = (e) => e.data.size && this.chunks.push(e.data);
        this.startedAt = Date.now();
        this.recorder.start(250); // gather data every 250 ms so nothing is lost
        this.timer = setInterval(() => onTick?.(this.elapsed()), 200);
    }

    elapsed() {
        return (Date.now() - this.startedAt) / 1000;
    }

    /** Stops recording and resolves with { blob, duration, extension }. */
    stop() {
        return new Promise((resolve) => {
            if (!this.recorder || this.recorder.state === 'inactive') return resolve(null);
            const duration = this.elapsed();
            this.recorder.onstop = () => {
                const type = this.recorder.mimeType || 'audio/webm';
                const blob = new Blob(this.chunks, { type });
                const extension = type.includes('mp4') ? 'm4a' : type.includes('ogg') ? 'ogg' : 'webm';
                this.release();
                resolve({ blob, duration: Math.max(1, Math.round(duration)), extension });
            };
            this.recorder.stop();
        });
    }

    cancel() {
        if (this.recorder && this.recorder.state !== 'inactive') {
            this.recorder.onstop = null;
            this.recorder.stop();
        }
        this.release();
    }

    release() {
        clearInterval(this.timer);
        this.stream?.getTracks().forEach((t) => t.stop());
        this.stream = null;
    }
}

let current = null; // only one voice message plays at a time

/**
 * A voice-message player that uses the duration stored on the server,
 * so it always shows the right length and progress.
 */
export function voicePlayer(src, knownDuration, seed = 1) {
    const el = document.createElement('div');
    el.className = 'voice';
    const bars = Array.from({ length: 28 }, (_, i) => 5 + ((seed * 31 + i * 17) % 19));
    el.innerHTML = `
        <button type="button" class="play" aria-label="Play voice message"><i class="bi bi-play-fill"></i></button>
        <span class="track" role="slider" aria-label="Seek" tabindex="0">${bars.map((h) => `<span style="height:${h}px"></span>`).join('')}</span>
        <span class="vtime">${fmtDuration(knownDuration)}</span>
        <audio preload="metadata" src="${esc(src)}"></audio>`;

    const audio = el.querySelector('audio');
    const btn = el.querySelector('.play');
    const time = el.querySelector('.vtime');
    const barEls = [...el.querySelectorAll('.track span')];
    const total = () => (Number.isFinite(audio.duration) && audio.duration > 0 ? audio.duration : knownDuration || 0);

    const paint = () => {
        const t = total();
        const progress = t ? Math.min(1, audio.currentTime / t) : 0;
        const lit = Math.round(progress * barEls.length);
        barEls.forEach((b, i) => b.classList.toggle('on', i < lit));
        time.textContent = audio.paused && audio.currentTime === 0 ? fmtDuration(t) : fmtDuration(audio.currentTime);
    };

    btn.addEventListener('click', async () => {
        if (audio.paused) {
            if (current && current !== audio) current.pause();
            current = audio;
            try {
                await audio.play();
            } catch {
                time.textContent = 'Can’t play';
            }
        } else {
            audio.pause();
        }
    });
    audio.addEventListener('play', () => (btn.innerHTML = '<i class="bi bi-pause-fill"></i>'));
    audio.addEventListener('pause', () => (btn.innerHTML = '<i class="bi bi-play-fill"></i>'));
    audio.addEventListener('timeupdate', paint);
    audio.addEventListener('ended', () => {
        audio.currentTime = 0;
        paint();
    });
    audio.addEventListener('error', () => (time.textContent = 'Unavailable'));

    el.querySelector('.track').addEventListener('click', (e) => {
        const rect = e.currentTarget.getBoundingClientRect();
        const t = total();
        if (!t) return;
        try {
            audio.currentTime = ((e.clientX - rect.left) / rect.width) * t;
        } catch { /* not seekable */ }
        paint();
    });

    return el;
}
