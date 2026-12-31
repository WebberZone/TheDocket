/**
 * Waits for work the server is still doing, so nobody has to reload:
 *
 *   <div data-item="1" data-fetching>   replaced once that link has been fetched
 *   <p data-poll-reload>                reloads the page once this has gone
 */
export default function poll(root, { every = 5000, tries = 36 } = {}) {
    const waiting = () => root.querySelector('[data-fetching], [data-poll-reload]');
    let running = false;

    const check = async (left) => {
        if (left < 1 || !waiting()) {
            running = false;

            return;
        }

        try {
            const response = await fetch(window.location.href, { headers: { Accept: 'text/html' } });

            if (response.ok && !response.redirected) {
                const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');

                if (root.querySelector('[data-poll-reload]') && !fresh.querySelector('[data-poll-reload]')) {
                    window.location.reload();
                    return;
                }

                root.querySelectorAll('[data-fetching]').forEach((card) => {
                    const next = fresh.querySelector(`[data-item="${card.dataset.item}"]`);
                    if (next && !next.hasAttribute('data-fetching')) {
                        card.replaceWith(root.adoptNode(next));
                    }
                });
            }
        } catch {
            // Offline for a moment: try again next time.
        }

        window.setTimeout(() => check(left - 1), every);
    };

    const start = () => {
        if (!running && waiting()) {
            running = true;
            window.setTimeout(() => check(tries), every);
        }
    };

    // A link still being fetched can move up into the list from the next page.
    root.addEventListener('docket:rows', start);
    start();
}
