/**
 * The reader page: appearance preferences (kept in localStorage, so they
 * are per browser) and reading progress (sent to the server, so it
 * follows you between devices).
 */
import { forgetProgress, pendingProgress, postProgress, queueProgress } from './offline';

export const STORAGE_KEY = 'docket.reader';
export const DEFAULTS = { family: 'serif', size: 20, width: 'normal', spacing: 'normal' };
export const SIZES = { min: 14, max: 32, step: 2 };

export function loadPreferences() {
    try {
        const saved = JSON.parse(window.localStorage.getItem(STORAGE_KEY) || '{}');

        return { ...DEFAULTS, ...saved };
    } catch {
        return { ...DEFAULTS };
    }
}

/**
 * Apply preferences to <html>. Also called from an inline script in the
 * page head so the right theme is there before first paint.
 */
export function applyPreferences(prefs, root = document.documentElement) {
    root.classList.remove('font-family-serif', 'font-family-sans');
    root.classList.add(`font-family-${prefs.family}`);
    root.style.setProperty('--reader-size', `${prefs.size}px`);
    root.classList.remove('reader-width-narrow', 'reader-width-normal', 'reader-width-wide', 'reader-spacing-tight', 'reader-spacing-normal', 'reader-spacing-relaxed');
    root.classList.add(`reader-width-${prefs.width}`, `reader-spacing-${prefs.spacing}`);
}

/**
 * Registered as Alpine.data('reader'). The progress endpoint and the saved
 * position come in as data attributes on the root element (the CSP build
 * can't take a config object built in the markup):
 *
 *   <body x-data="reader" data-progress-url="…" data-progress="0.42">
 */
export default () => ({
    prefs: loadPreferences(),
    panel: false,
    offline: !navigator.onLine,
    progressUrl: '',
    savedProgress: 0,
    lastSent: null,
    timer: null,

    init() {
        this.progressUrl = this.$el.dataset.progressUrl || '';
        // Progress made offline beats the position baked into the page,
        // which may be an older offline copy.
        this.savedProgress = pendingProgress(this.progressUrl) ?? (Number(this.$el.dataset.progress) || 0);

        applyPreferences(this.prefs);

        // The server did not count a page fetched ahead of the click as read.
        if (this.$el.dataset.prefetched !== undefined && this.progressUrl) {
            const body = new FormData();
            body.append('_token', document.querySelector('meta[name="csrf-token"]')?.content ?? '');
            fetch(this.progressUrl, { method: 'POST', body, keepalive: true }).catch(() => {});
        }

        this.$watch('prefs', (prefs) => {
            applyPreferences(prefs);

            try {
                window.localStorage.setItem(STORAGE_KEY, JSON.stringify(prefs));
            } catch {
                // Private browsing or storage full: the choice lasts until reload.
            }
        });

        // Restore the reading position once images are laid out, unless barely
        // started, finished, or the address names a place such as #note.
        if (!window.location.hash && this.savedProgress > 0.01 && this.savedProgress < 0.99) {
            const restore = () => window.scrollTo({ top: this.savedProgress * this.scrollable(), behavior: 'instant' });
            if (document.readyState === 'complete') {
                restore();
            } else {
                window.addEventListener('load', restore, { once: true });
            }
        }

        this.lastSent = this.savedProgress;

        window.addEventListener('online', () => { this.offline = false; });
        window.addEventListener('offline', () => { this.offline = true; });
        window.addEventListener('scroll', () => this.schedule(), { passive: true });
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden') {
                this.send(true);
            }
        });
        window.addEventListener('pagehide', () => this.send(true));
    },

    setSize(delta) {
        const size = this.prefs.size + delta * SIZES.step;
        this.prefs.size = Math.min(SIZES.max, Math.max(SIZES.min, size));
    },

    closePanel() {
        if (!this.panel) {
            return;
        }

        this.panel = false;
        this.$nextTick(() => document.querySelector('[aria-controls="reader-appearance-panel"]')?.focus());
    },

    scrollable() {
        return Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
    },

    progress() {
        return Math.min(1, Math.max(0, window.scrollY / this.scrollable()));
    },

    schedule() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.send(false), 1500);
    },

    send(leaving) {
        if (!this.progressUrl) {
            return;
        }

        const progress = Math.round(this.progress() * 10000) / 10000;

        if (this.lastSent !== null && Math.abs(progress - this.lastSent) < 0.005) {
            return;
        }

        this.lastSent = progress;

        // Offline, keep it for offline.js to send when the connection is
        // back (sendBeacon would accept it and then lose it).
        if (!navigator.onLine) {
            queueProgress(this.progressUrl, progress);

            return;
        }

        // sendBeacon survives the page being closed; fetch is used
        // otherwise so a failure can be queued for later.
        if (leaving && navigator.sendBeacon) {
            const body = new FormData();
            body.append('_token', document.querySelector('meta[name="csrf-token"]')?.content ?? '');
            body.append('progress', String(progress));

            if (navigator.sendBeacon(this.progressUrl, body)) {
                forgetProgress(this.progressUrl);

                return;
            }
        }

        postProgress(this.progressUrl, progress)
            .then(() => forgetProgress(this.progressUrl))
            .catch(() => queueProgress(this.progressUrl, progress));
    },
});
