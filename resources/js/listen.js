/**
 * Read the article aloud with the browser's own speech voices. Only voices
 * installed on the device are offered: remote ones would send the article
 * to the browser maker's servers.
 *
 * The text is spoken a sentence or two at a time, which keeps the place
 * and avoids Chrome cutting long utterances short. Pausing cancels and
 * resuming starts that piece again, since speechSynthesis.pause() is not
 * reliable everywhere.
 */
export const STORAGE_KEY = 'docket.listen';
export const RATES = [0.75, 1, 1.25, 1.5, 1.75, 2];

const BLOCKS = 'p, h1, h2, h3, h4, h5, h6, li, blockquote, pre, figcaption, td, th, dt, dd, div';
const MAX_CHUNK = 200;
const MAX_PLACES = 50;

// Stands for a line break, which plain whitespace in the HTML must not.
export const BREAK = '\u2028';

/**
 * Split text into pieces of at most `max` characters, at sentence ends
 * where possible and otherwise between words. A BREAK always ends a piece.
 */
export function chunk(text, max = MAX_CHUNK) {
    if (text.includes(BREAK)) {
        return text.split(BREAK).flatMap((line) => chunk(line, max));
    }

    const clean = text.replace(/\s+/g, ' ').trim();
    const sentences = clean.match(/.+?(?:[.!?…]+["'”’)\]]*(?= |$)|$)/g) ?? [];
    const chunks = [];
    let current = '';

    const flush = () => {
        if (current !== '') {
            chunks.push(current);
            current = '';
        }
    };

    for (const sentence of sentences.map((part) => part.trim()).filter(Boolean)) {
        if (current !== '' && current.length + sentence.length + 1 > max) {
            flush();
        }

        for (const word of sentence.split(' ')) {
            if (current !== '' && current.length + word.length + 1 > max) {
                flush();
            }
            current = current === '' ? word : `${current} ${word}`;
        }
    }

    flush();

    return chunks;
}

/**
 * On-device voices, those matching the article's language first.
 */
export function localVoices(voices, language) {
    const prefix = (language || '').toLowerCase().split(/[-_]/)[0];
    const matches = (voice) => voice.lang.toLowerCase().split(/[-_]/)[0] === prefix;
    const local = voices.filter((voice) => voice.localService);

    return [...local.filter(matches), ...local.filter((voice) => !matches(voice))];
}

/**
 * The saved voice when it speaks the article's language, else the default
 * or first voice that does, else whatever there is.
 */
export function pickVoice(voices, language, saved) {
    const prefix = (language || '').toLowerCase().split(/[-_]/)[0];
    const matching = voices.filter((voice) => voice.lang.toLowerCase().split(/[-_]/)[0] === prefix);
    const pool = matching.length > 0 ? matching : voices;

    return pool.find((voice) => voice.voiceURI === saved) ?? pool.find((voice) => voice.default) ?? pool[0] ?? null;
}

/**
 * Speaks a list of pieces in order. `place` is the piece to speak next.
 */
export class Speaker {
    constructor(synth, Utterance, { onPlace = () => {}, onStop = () => {} } = {}) {
        this.synth = synth;
        this.Utterance = Utterance;
        this.onPlace = onPlace;
        this.onStop = onStop;
        this.pieces = [];
        this.place = 0;
        this.rate = 1;
        this.voice = null;
        this.playing = false;
        // Cancelled utterances still report in; only the latest counts.
        this.run = 0;
        this.utterance = null;
    }

    play() {
        if (this.pieces.length === 0) {
            return;
        }

        this.playing = true;
        this.speak();
    }

    pause() {
        this.playing = false;
        this.run += 1;
        this.synth.cancel();
    }

    stop() {
        this.pause();
        this.moveTo(0);
    }

    /** Speak the current piece again after a change of speed or voice. */
    restart() {
        if (this.playing) {
            this.run += 1;
            this.speak();
        }
    }

    moveTo(place) {
        this.place = Math.max(0, Math.min(place, this.pieces.length - 1));
        this.onPlace(this.place);
    }

    speak() {
        const run = ++this.run;
        this.synth.cancel();
        this.onPlace(this.place);

        const utterance = new this.Utterance(this.pieces[this.place]);
        utterance.rate = this.rate;
        if (this.voice) {
            utterance.voice = this.voice;
            utterance.lang = this.voice.lang;
        }
        utterance.onend = () => {
            if (run !== this.run) {
                return;
            }
            if (this.place + 1 < this.pieces.length) {
                this.place += 1;
                this.speak();
            } else {
                this.playing = false;
                this.moveTo(0);
                this.onStop();
            }
        };
        utterance.onerror = () => {
            if (run === this.run) {
                this.playing = false;
                this.onStop(true);
            }
        };
        // Held so it cannot be collected before it reports the end.
        this.utterance = utterance;
        this.synth.speak(utterance);
    }
}

function load() {
    try {
        const saved = JSON.parse(window.localStorage.getItem(STORAGE_KEY) || '{}');

        return { rate: 1, voice: '', places: {}, ...saved };
    } catch {
        return { rate: 1, voice: '', places: {} };
    }
}

function save(data) {
    try {
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
    } catch {
        // Private browsing or storage full: the place lasts until reload.
    }
}

/**
 * The text to speak, grouped by the block it sits in so it can be marked.
 */
export function readPieces(containers) {
    const pieces = [];

    for (const container of containers) {
        const walker = document.createTreeWalker(container, 0x1 | 0x4) /* elements and text */;
        let block = null;
        let text = '';
        const flush = () => {
            for (const part of chunk(text)) {
                pieces.push({ text: part, block });
            }
            text = '';
        };

        while (walker.nextNode()) {
            const node = walker.currentNode;
            if (node.nodeType !== 3) {
                if (node.nodeName === 'BR') {
                    text += BREAK;
                }
                continue;
            }
            const nearest = node.parentElement.closest(BLOCKS);
            const owner = nearest && container.contains(nearest) ? nearest : container;
            if (owner !== block) {
                flush();
                block = owner;
            }
            text += node.textContent;
        }

        flush();
    }

    return pieces;
}

/**
 * Registered as Alpine.data('listen'). The place is remembered per item:
 *
 *   <div x-data="listen" data-key="/items/1" data-language="en">
 */
export default () => ({
    supported: 'speechSynthesis' in window,
    open: false,
    playing: false,
    failed: false,
    voices: [],
    voice: '',
    rate: 1,
    rates: RATES,
    key: '',
    language: '',
    speaker: null,
    blocks: [],
    labels: {},

    init() {
        if (!this.supported) {
            return;
        }

        const saved = load();
        // In a getter $el is the button, so the root's labels are read here.
        this.labels = { play: this.$el.dataset.playLabel, pause: this.$el.dataset.pauseLabel };
        this.key = this.$el.dataset.key || window.location.pathname;
        this.language = this.$el.dataset.language || document.documentElement.lang;
        this.rate = RATES.includes(Number(saved.rate)) ? Number(saved.rate) : 1;

        const refresh = () => {
            this.voices = localVoices(window.speechSynthesis.getVoices(), this.language)
                .map((voice) => ({ id: voice.voiceURI, label: `${voice.name} (${voice.lang})` }));
            this.voice = this.pick(load().voice)?.voiceURI ?? '';
        };
        refresh();
        window.speechSynthesis.addEventListener('voiceschanged', refresh);
        // Speech would otherwise carry on over the next page.
        window.addEventListener('pagehide', () => this.pause());
    },

    pick(id) {
        return pickVoice(localVoices(window.speechSynthesis.getVoices(), this.language), this.language, id);
    },

    get ready() {
        return this.voices.length > 0;
    },

    get playLabel() {
        return this.playing ? this.labels.pause : this.labels.play;
    },

    toggle() {
        if (this.playing) {
            this.pause();

            return;
        }

        const speaker = this.prepare();
        speaker.rate = Number(this.rate);
        speaker.voice = this.pick(this.voice);

        if (!speaker.voice) {
            return;
        }

        this.open = true;
        this.failed = false;
        this.playing = true;
        speaker.play();
    },

    prepare() {
        if (this.speaker) {
            return this.speaker;
        }

        const pieces = readPieces(document.querySelectorAll('[data-listen-text]'));
        this.blocks = pieces.map((piece) => piece.block);
        this.speaker = new Speaker(window.speechSynthesis, window.SpeechSynthesisUtterance, {
            onPlace: (place) => this.remember(place),
            onStop: (failed) => {
                this.playing = false;
                this.failed = Boolean(failed);
                this.mark(null);
            },
        });
        this.speaker.pieces = pieces.map((piece) => piece.text);
        this.speaker.place = Math.max(0, Math.min(Number(load().places[this.key]) || 0, pieces.length - 1));

        return this.speaker;
    },

    pause() {
        this.speaker?.pause();
        this.playing = false;
    },

    stop() {
        this.pause();
        this.speaker?.moveTo(0);
        this.mark(null);
    },

    changed() {
        const data = load();
        save({ ...data, rate: Number(this.rate), voice: this.voice });

        if (this.speaker) {
            this.speaker.rate = Number(this.rate);
            this.speaker.voice = this.pick(this.voice);
            this.speaker.restart();
        }
    },

    remember(place) {
        const data = load();
        delete data.places[this.key];
        if (place > 0) {
            data.places[this.key] = place;
        }
        data.places = Object.fromEntries(Object.entries(data.places).slice(-MAX_PLACES));
        save(data);
        this.mark(this.playing ? this.blocks[place] : null);
    },

    mark(block) {
        document.querySelectorAll('[data-speaking]').forEach((element) => element.removeAttribute('data-speaking'));
        block?.setAttribute('data-speaking', '');
        block?.scrollIntoView({ block: 'nearest' });
    },
});
