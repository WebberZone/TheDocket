const OPEN_BY_DEFAULT = 3;

let installing = false;
let historyRequest = null;
let returnFocus = null;

function focusableIn(dialog) {
    return [...dialog.querySelectorAll('a[href], button:not(:disabled), summary, input:not([type="hidden"]), [tabindex]:not([tabindex="-1"])')]
        .filter((element) => element instanceof HTMLElement && !element.closest('template') && element.getClientRects().length > 0);
}

function lockScroll(locked) {
    document.documentElement.classList.toggle('docket-scroll-lock', locked);
}

function historyUrl(dialog) {
    const url = dialog.dataset.releaseHistoryUrl;
    return typeof url === 'string' && url.startsWith('/') ? url : '';
}

function setStatus(dialog, message) {
    const status = dialog.querySelector('[data-release-details-status]');
    if (status instanceof HTMLElement) status.textContent = message;
}

function showLoading(dialog, results) {
    results.replaceChildren();
    const status = document.createElement('p');
    status.className = 'text-sm text-slate-600';
    status.textContent = 'Loading release notes…';
    results.append(status);
    setStatus(dialog, 'Loading release notes…');
}

function showMessage(results, message, role) {
    const alert = document.createElement('p');
    alert.setAttribute('role', role);
    alert.className = 'rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950';
    alert.textContent = message;
    results.append(alert);
}

function showFallback(dialog, message) {
    const results = dialog.querySelector('[data-release-details-results]');
    const controls = dialog.querySelector('[data-release-details-controls]');
    const incomplete = dialog.querySelector('[data-release-details-incomplete]');
    if (!(results instanceof HTMLElement)) return;

    results.replaceChildren();
    showMessage(results, message, 'alert');
    setStatus(dialog, '');
    const template = document.getElementById('release-details-fallback');
    if (template instanceof HTMLTemplateElement) {
        results.append(template.content.cloneNode(true));
    }
    if (controls instanceof HTMLElement) controls.hidden = true;
    if (incomplete instanceof HTMLElement) incomplete.hidden = true;
}

function renderReleases(dialog, releases) {
    const results = dialog.querySelector('[data-release-details-results]');
    const controls = dialog.querySelector('[data-release-details-controls]');
    if (!(results instanceof HTMLElement)) return;

    results.replaceChildren();
    releases.forEach((release, index) => {
        if (!release || typeof release.version !== 'string' || typeof release.html !== 'string') return;

        const details = document.createElement('details');
        details.className = 'border-b border-slate-200 py-3';
        details.open = index < OPEN_BY_DEFAULT;

        const summary = document.createElement('summary');
        summary.className = 'flex flex-wrap items-baseline gap-x-3 gap-y-1 text-sm font-semibold text-slate-900';

        const version = document.createElement('span');
        version.textContent = release.version;
        summary.append(version);

        if (typeof release.published_label === 'string' && release.published_label !== '') {
            const time = document.createElement('time');
            time.className = 'text-sm font-normal text-slate-600';
            time.textContent = release.published_label;
            if (typeof release.published_at === 'string' && release.published_at !== '') {
                time.dateTime = release.published_at;
            }
            summary.append(time);
        }

        if (release.latest === true) {
            const badge = document.createElement('span');
            badge.className = 'rounded bg-teal-100 px-2 py-0.5 text-xs font-semibold uppercase tracking-wide text-teal-800';
            badge.textContent = 'Latest';
            summary.append(badge);
        }

        const notes = document.createElement('div');
        notes.className = 'release-notes mt-3 text-sm font-normal text-slate-600';
        notes.innerHTML = release.html;

        details.append(summary, notes);
        results.append(details);
    });

    const count = results.querySelectorAll('details').length;
    if (controls instanceof HTMLElement) {
        controls.hidden = count < 2;
    }
    setStatus(dialog, count === 1 ? 'Loaded 1 release.' : `Loaded ${count} releases.`);
}

async function loadHistory(dialog) {
    const url = historyUrl(dialog);
    const results = dialog.querySelector('[data-release-details-results]');
    if (!(results instanceof HTMLElement)) return;
    if (url === '') {
        showFallback(dialog, 'Release history could not be loaded. Showing the latest release notes instead.');
        return;
    }

    historyRequest?.abort();
    const controller = new AbortController();
    historyRequest = controller;
    dialog.setAttribute('aria-busy', 'true');
    showLoading(dialog, results);
    const controls = dialog.querySelector('[data-release-details-controls]');
    const incomplete = dialog.querySelector('[data-release-details-incomplete]');
    if (controls instanceof HTMLElement) controls.hidden = true;
    if (incomplete instanceof HTMLElement) incomplete.hidden = true;

    try {
        const response = await fetch(url, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            cache: 'no-store',
            signal: controller.signal,
        });
        const contentType = response.headers.get('content-type') || '';
        if (!contentType.includes('application/json')) {
            showFallback(dialog, 'Release history could not be loaded. Showing the latest release notes instead.');
            return;
        }

        const payload = await response.json();
        if (!response.ok || !payload || payload.ok !== true) {
            const message = payload && typeof payload.message === 'string' && payload.message !== ''
                ? payload.message
                : 'Release history could not be loaded. Showing the latest release notes instead.';
            showFallback(dialog, message);
            return;
        }

        if (!Array.isArray(payload.releases) || payload.releases.length === 0) {
            showFallback(dialog, 'No release notes were found for this update. Showing the latest release notes instead.');
            return;
        }

        renderReleases(dialog, payload.releases);
        if (incomplete instanceof HTMLElement) incomplete.hidden = payload.incomplete !== true;
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') return;
        showFallback(dialog, 'Release history could not be loaded. Showing the latest release notes instead.');
    } finally {
        if (historyRequest === controller) {
            dialog.removeAttribute('aria-busy');
        }
    }
}

function backdropClick(event) {
    const dialog = event.currentTarget;
    if (!(dialog instanceof HTMLDialogElement) || event.target !== dialog) return;

    const rect = dialog.getBoundingClientRect();
    const inside = event.clientX >= rect.left && event.clientX <= rect.right
        && event.clientY >= rect.top && event.clientY <= rect.bottom;
    if (!inside) dialog.close();
}

export default function releaseDetails(root) {
    root.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const trigger = target?.closest('[data-release-details-open]');
        if (!(trigger instanceof HTMLElement)) return;

        const dialog = document.getElementById(trigger.getAttribute('aria-controls') || '');
        if (!(dialog instanceof HTMLDialogElement)) return;

        returnFocus = trigger;
        if (!dialog.open) dialog.showModal();
        lockScroll(true);
        loadHistory(dialog);
    });

    root.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!(target?.closest('[data-release-expand-all], [data-release-collapse-all]') instanceof HTMLElement)) return;

        const dialog = target.closest('dialog');
        if (!(dialog instanceof HTMLDialogElement)) return;
        const open = target.closest('[data-release-expand-all]') instanceof HTMLElement;
        dialog.querySelectorAll('[data-release-details-results] details').forEach((details) => {
            details.open = open;
        });
    });

    root.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-release-install')) return;
        event.preventDefault();
        if (installing) return;

        installing = true;
        root.querySelectorAll('[data-release-install] button[type="submit"]').forEach((button) => {
            button.disabled = true;
        });
        form.submit();
    }, true);

    root.querySelectorAll('.docket-release-dialog').forEach((dialog) => {
        if (!(dialog instanceof HTMLDialogElement)) return;
        const unlock = () => {
            historyRequest?.abort();
            lockScroll(false);
            dialog.removeAttribute('aria-busy');
        };
        // Escape fires cancel. When focus is on a link, Chromium can close
        // the dialog without a subsequent close event, which would leave
        // the page scroll-locked. Focus is restored on close, after the
        // dialog is no longer modal, so it is not pulled back inside.
        dialog.addEventListener('cancel', unlock);
        dialog.addEventListener('close', () => {
            unlock();
            if (returnFocus instanceof HTMLElement && returnFocus.isConnected) {
                returnFocus.focus();
            }
        });
        dialog.addEventListener('keydown', (event) => {
            if (event.key !== 'Tab' || !dialog.open) return;
            const focusable = focusableIn(dialog);
            if (focusable.length === 0) return;
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && (document.activeElement === last || !focusable.includes(document.activeElement))) {
                event.preventDefault();
                first.focus();
            }
        });
        dialog.addEventListener('click', backdropClick);
    });
}
