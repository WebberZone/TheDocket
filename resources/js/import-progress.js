/**
 * Refreshes the progress shown on Import & export without reloading the page,
 * so a chosen file or a form being sent is not lost. Each fetch also carries
 * the work on where there is no queue worker.
 */
export default function importProgress(root, win = globalThis.window, parse = (html) => new win.DOMParser().parseFromString(html, 'text/html')) {
    if (!root.querySelector('[data-progress-poll]')) return;

    async function update() {
        try {
            const response = await win.fetch(win.location.href, { headers: { Accept: 'text/html' }, cache: 'no-store' });

            if (response.ok) {
                const fresh = parse(await response.text());
                const regions = [...root.querySelectorAll('[data-progress]')];
                const pairs = regions.map((region) => [region, fresh.querySelector(`[data-progress="${region.dataset.progress}"]`)]);

                // A page without them is not this one any more: signed out, say.
                if (pairs.some(([, next]) => !next)) return;

                // Swapping a box that holds the keyboard focus would lose it.
                const held = pairs.filter(([region]) => region.contains(root.activeElement));

                pairs.filter((pair) => !held.includes(pair)).forEach(([region, next]) => {
                    region.className = next.className;
                    region.replaceChildren(...next.childNodes);
                });

                if (!held.length && !fresh.querySelector('[data-progress-poll]')) return;
            }
        } catch {
            // Offline or a hiccup: try again.
        }

        win.setTimeout(update, 15000);
    }

    win.setTimeout(update, 15000);
}
