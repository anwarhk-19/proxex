import { ref, watch } from 'vue';

const KEY = 'proxex.sound';

function read() {
    try {
        return localStorage.getItem(KEY) !== 'off';
    } catch {
        return true;
    }
}

/** Remembered on this computer only. */
export const soundIsOn = ref(read());

watch(soundIsOn, (isOn) => {
    try {
        localStorage.setItem(KEY, isOn ? 'on' : 'off');
    } catch {
        // Storage can be switched off. The choice then lasts until the page closes.
    }
});

/** Two short notes. Browsers stay silent until someone has clicked on the page. */
export function chime() {
    if (!soundIsOn.value) return;
    const audio = new AudioContext();
    [660, 880].forEach((pitch, index) => {
        const start = audio.currentTime + index * 0.16;
        const tone = audio.createOscillator();
        const volume = audio.createGain();
        tone.frequency.value = pitch;
        volume.gain.setValueAtTime(0.15, start);
        volume.gain.exponentialRampToValueAtTime(0.001, start + 0.3);
        tone.connect(volume).connect(audio.destination);
        tone.start(start);
        tone.stop(start + 0.3);
    });
    setTimeout(() => void audio.close(), 1000);
}
