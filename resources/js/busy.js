/**
 * Shows that a tap was taken. A submitted form's button is marked busy and
 * cannot be sent twice, and a slim bar appears if the next page is slow. The
 * installed app has no browser toolbar to show that for it.
 *
 *   <a data-no-progress>   a download, which leaves the page where it is
 */
export default function busy(root, win, { limit = 30000 } = {}) {
    const forms = new Set();
    let bar = null;
    let timer = null;

    const reset = () => {
        win.clearTimeout(timer);
        forms.clear();
        root.querySelectorAll('[data-busy]').forEach((button) => {
            button.removeAttribute('data-busy');
            button.removeAttribute('aria-disabled');
        });
        bar?.remove();
        bar = null;
    };

    const loading = () => {
        if (!bar) {
            bar = root.createElement('div');
            bar.className = 'docket-progress';
            bar.setAttribute('aria-hidden', 'true');
            root.body.append(bar);
        }

        win.clearTimeout(timer);
        timer = win.setTimeout(reset, limit);
    };

    // On window, so every handler that might cancel the event has run.
    win.addEventListener('submit', (event) => {
        const form = event.target;

        if (event.defaultPrevented || form.method === 'dialog' || form.target === '_blank') {
            return;
        }

        if (forms.has(form)) {
            event.preventDefault();

            return;
        }

        forms.add(form);

        // Not disabled: that would drop the button's name and value from the form.
        const button = event.submitter ?? form.querySelector('[type="submit"]');
        button?.setAttribute('data-busy', '');
        button?.setAttribute('aria-disabled', 'true');
        loading();
    });

    win.addEventListener('click', (event) => {
        const link = event.target.closest?.('a[href]');

        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        if (link.target === '_blank' || link.hasAttribute('download') || link.hasAttribute('data-no-progress')) {
            return;
        }

        const url = new URL(link.href, win.location.href);
        const samePage = url.pathname === win.location.pathname && url.search === win.location.search;

        if (url.origin === win.location.origin && !(samePage && link.getAttribute('href').includes('#'))) {
            loading();
        }
    });

    // Back and forward can restore the page as it was left, busy and all.
    win.addEventListener('pageshow', reset);
    win.addEventListener('offline', reset);

    // iOS only applies :active once something listens for touches.
    root.addEventListener('touchstart', () => {}, { passive: true });
}
