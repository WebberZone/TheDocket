/**
 * Asks the service worker to fetch an article when a pointer rests on its
 * link or a finger touches it. Only reader addresses qualify, so an action
 * such as log out or delete is never requested ahead of time.
 */
const HOVER_DELAY = 100;

export function articlePath(link, origin) {
    if (!link?.href || link.hasAttribute('download')) {
        return null;
    }

    const url = new URL(link.href);

    return url.origin === origin && url.search === '' && /^\/items\/\d+$/.test(url.pathname) ? url.pathname : null;
}

export default function prefetch(root, win) {
    let timer = null;
    let hovered = null;

    const send = (link) => {
        const path = articlePath(link, win.location.origin);
        const { onLine, connection, serviceWorker } = win.navigator;

        if (path && path !== win.location.pathname && onLine && !connection?.saveData) {
            serviceWorker?.controller?.postMessage({ type: 'prefetch', path });
        }
    };

    root.addEventListener('pointerover', (event) => {
        const link = event.target.closest?.('a[href]');

        if (event.pointerType !== 'mouse' || link === hovered) {
            return;
        }

        win.clearTimeout(timer);
        hovered = link;

        if (link) {
            timer = win.setTimeout(() => send(link), HOVER_DELAY);
        }
    });

    root.addEventListener('touchstart', (event) => send(event.target.closest?.('a[href]')), { passive: true });
}
