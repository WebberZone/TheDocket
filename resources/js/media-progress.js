export default function mediaProgress(root) {
    const progress = root.querySelector('[data-media-progress]');
    if (!progress) return;

    async function update() {
        if (!document.hidden) {
            try {
                const response = await fetch(progress.dataset.mediaProgress, {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                });
                if (!response.ok) return;
                const batch = await response.json();
                if (!batch?.running) {
                    window.location.reload();
                    return;
                }
                progress.value = batch.converted + batch.skipped + batch.failed;
                root.querySelector('[data-media-count]').textContent = progress.value;
            } catch {
                // Resume polling when the connection returns.
            }
        }
        window.setTimeout(update, 4000);
    }

    window.setTimeout(update, 4000);
}
