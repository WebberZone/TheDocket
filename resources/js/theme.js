/**
 * The app's theme: system, light, sepia or dark. The server reads the same
 * cookie (App\Support\Theme), so pages arrive themed; this changes it and
 * brings an older offline or back-button copy up to date.
 */
const COOKIE = 'docket_theme';
const CHOICES = ['system', 'light', 'sepia', 'dark'];

function saved(document) {
    const match = document.cookie.match(new RegExp(`(?:^|; )${COOKIE}=([^;]*)`));

    return CHOICES.includes(match?.[1]) ? match[1] : null;
}

/** The reader used to keep its own theme; "light" was also its untouched default. */
function legacy(window) {
    try {
        const theme = JSON.parse(window.localStorage.getItem('docket.reader') || '{}').theme;

        return theme === 'sepia' || theme === 'dark' ? theme : null;
    } catch {
        return null;
    }
}

export default function theme(document, window) {
    const root = document.documentElement;

    const apply = (choice) => {
        root.classList.remove(...CHOICES.map((name) => `theme-${name}`));
        root.classList.add(`theme-${choice}`);
        document.querySelectorAll('[data-theme-choice]').forEach((button) => {
            button.setAttribute('aria-pressed', String(button.dataset.themeChoice === choice));
        });
    };

    const store = (choice) => {
        const secure = window.location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = `${COOKIE}=${choice}; Path=/; Max-Age=31536000; SameSite=Lax${secure}`;
    };

    if (!saved(document) && legacy(window)) {
        store(legacy(window));
    }

    const sync = () => apply(saved(document) ?? 'system');
    sync();
    window.addEventListener('pageshow', sync);
    document.addEventListener('visibilitychange', sync);

    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-theme-choice]');

        if (button) {
            store(button.dataset.themeChoice);
            apply(button.dataset.themeChoice);
        }
    });
}
