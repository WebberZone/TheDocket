/**
 * Waits for work the server is still doing, so nobody has to reload:
 *
 *   <div data-item="1" data-fetching>   replaced once that link has been fetched
 *   <p data-poll-reload>                reloads the page once this has gone
 *
 * After `quick` checks it slows down: a fetch behind a long queue can take a while.
 */
export default function poll(root, { every = 5000, quick = 36, slow = 30000, tries = 96 } = {}) {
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
                        // A list row's picture sits outside the card.
                        const picture = card.closest('[data-shortcut-row]')?.querySelector('img');
                        const latest = next.closest('[data-shortcut-row]')?.querySelector('img');

                        if (picture && latest) {
                            picture.src = latest.getAttribute('src');
                        }

                        card.replaceWith(root.adoptNode(next));
                    }
                });
            }
        } catch {
            // Offline for a moment: try again next time.
        }

        window.setTimeout(() => check(left - 1), left - 1 > tries - quick ? every : slow);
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
