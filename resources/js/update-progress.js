const POLL_MS = 1500;
const WAIT_NOTE_AFTER_MS = 15000;

export default function updateProgress(root) {
    const panel = root.querySelector('[data-update-progress]');
    if (!panel) return;

    const note = panel.querySelector('[data-update-wait]');
    const done = panel.querySelector('[data-update-done]');
    const failed = panel.querySelector('[data-update-failed]');
    let lastAnswer = Date.now();
    const sent = new Set();

    // Each half of the update is its own request; Docket answers the polls meanwhile.
    function send(phase, url) {
        if (sent.has(phase)) return;
        sent.add(phase);
        fetch(url, { method: 'POST', headers: { Accept: 'application/json' }, cache: 'no-store' }).catch(() => {});
    }

    // A reload from here should open the screen again, not repeat the POST.
    window.history.replaceState(null, '', panel.dataset.updatePage);

    function show(step) {
        const status = step.status;
        const item = panel.querySelector(`[data-update-step="${step.key}"]`);
        if (!item) return;

        item.dataset.status = status;
        item.querySelectorAll('[data-icon]').forEach((icon) => {
            icon.classList.toggle('hidden', icon.dataset.icon !== status);
        });
        item.querySelector('[data-status-text]').textContent = status;
    }

    function finish(run) {
        if (run.state === 'succeeded') {
            done.classList.remove('hidden');
            window.setTimeout(() => window.location.assign(panel.dataset.updateFinished), 1200);
            return;
        }

        failed.querySelector('[data-update-error]').textContent = run.error || '';
        const outcome = run.rollback === 'restored' ? 'restored' : run.rollback === null ? 'none' : null;
        failed.querySelectorAll('[data-update-rollback]').forEach((line) => {
            line.classList.toggle('hidden', line.dataset.updateRollback !== outcome);
        });
        failed.classList.remove('hidden');
    }

    async function poll() {
        try {
            const response = await fetch(panel.dataset.updateProgress, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });

            if (response.ok) {
                const run = await response.json();
                lastAnswer = Date.now();
                note.classList.add('hidden');
                run.steps.forEach(show);

                if (run.state === 'queued') send('start', panel.dataset.updateStart);
                if (run.state === 'prepared') send('finish', panel.dataset.updateFinish);

                if (run.state === 'succeeded' || run.state === 'failed') {
                    finish(run);
                    return;
                }
            }
        } catch {
            // Docket is restarting; ask again.
        }

        if (Date.now() - lastAnswer > WAIT_NOTE_AFTER_MS) {
            note.classList.remove('hidden');
        }

        window.setTimeout(poll, POLL_MS);
    }

    poll();
}
