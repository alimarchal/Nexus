/**
 * A short system-style tone when a flash message appears after an action:
 * a soft rising chime for success, a lower double tone for errors and warnings.
 * Synthesised with the Web Audio API, so no sound files are shipped.
 * Browsers may block audio on a page the user has not interacted with yet; then it stays silent.
 */
const TONES = {
    // [frequency Hz, start s, duration s]
    success: { type: 'sine', gain: 0.18, notes: [[880, 0, 0.16], [1318.5, 0.11, 0.32]] },
    info: { type: 'sine', gain: 0.14, notes: [[1046.5, 0, 0.28]] },
    warning: { type: 'triangle', gain: 0.16, notes: [[523.25, 0, 0.18], [523.25, 0.2, 0.22]] },
    error: { type: 'triangle', gain: 0.18, notes: [[392, 0, 0.2], [293.66, 0.18, 0.34]] },
};

function playTone(kind) {
    const tone = TONES[kind];
    const AudioContext = window.AudioContext || window.webkitAudioContext;
    if (!tone || !AudioContext) return;

    try {
        if (localStorage.getItem('nexus-sounds') === 'off') return;
    } catch (e) {
        // storage unavailable: play anyway
    }

    const context = new AudioContext();
    const start = () => {
        const now = context.currentTime + 0.02;
        tone.notes.forEach(([frequency, offset, duration]) => {
            const oscillator = context.createOscillator();
            const gain = context.createGain();
            oscillator.type = tone.type;
            oscillator.frequency.value = frequency;
            gain.gain.setValueAtTime(0.0001, now + offset);
            gain.gain.exponentialRampToValueAtTime(tone.gain, now + offset + 0.015);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + offset + duration);
            oscillator.connect(gain).connect(context.destination);
            oscillator.start(now + offset);
            oscillator.stop(now + offset + duration + 0.05);
        });
        setTimeout(() => context.close(), 1200);
    };

    if (context.state === 'running') {
        start();
    } else {
        context.resume().then(() => context.state === 'running' && start()).catch(() => context.close());
    }
}

document.addEventListener('DOMContentLoaded', () => {
    // Session flash messages, or a form's validation-error box.
    const flash = document.querySelector('[data-flash], .ak-alert-error');
    if (flash) playTone(flash.dataset.flash || 'error');
});

window.nexusPlayTone = playTone;
