/**
 * Archive, favorite and delete in the lists without a page load. The row
 * changes at once and is put back if the server does not take the change.
 *
 *   <div data-list data-view-state="inbox">  the list, and what it shows
 *   <form data-shortcut="archive">           inside a [data-shortcut-row]
 *     data-other-label="Move to Inbox"       its label once it has been used
 *   <template data-notice="delete">          the message, with its Undo form
 *
 * Forms elsewhere (the reader) still post normally.
 */
import { CURSOR_KEY } from './shortcuts';

const ACTIONS = ['archive', 'favourite', 'delete'];

/** What takes a row out of a list showing that state. */
const LEAVES = { inbox: 'archive', archive: 'unarchive', favourites: 'unfavourite' };

export function actionName(action, undoing) {
    if (action === 'delete') {
        return 'delete';
    }

    return undoing ? `un${action}` : action;
}

export function leavesList(name, state) {
    return name === 'delete' || LEAVES[state] === name;
}

export default function listActions(root, win, { data = (element) => win.Alpine.$data(element), wait = 600 } = {}) {
    const busy = new Set();
    const gone = new Set();
    const changed = new Set();
    let timer = null;
    let changes = 0;

    const list = () => root.querySelector('[data-list]');
    const rowId = (row) => row.querySelector('[data-item]')?.dataset.item;
    const bulk = () => root.querySelector('[data-list] [x-data="bulkSelection"]');

    const syncIds = () => {
        const element = bulk();

        if (element) {
            const state = data(element);
            state.ids = [...element.querySelectorAll('[data-shortcut-row] [data-item]')].map((item) => item.dataset.item);
            state.selected = state.selected.filter((id) => state.ids.includes(id));
            // A row that has left the list must not come back through "select all".
            state.allIds = (state.allIds ?? []).filter((id) => !gone.has(id));
        }
    };

    const notice = (kind, id) => {
        const holder = root.querySelector('[data-notices]');
        const template = holder?.querySelector(`template[data-notice="${kind}"]`);

        if (!template) {
            return;
        }

        // The error has its own place, so it never takes an Undo away.
        const shown = holder.querySelector(kind === 'error' ? '[data-shown="error"]' : '[data-shown]:not([data-shown="error"])');
        const same = shown?.dataset.shown === kind ? shown : null;
        const element = same ?? template.content.firstElementChild.cloneNode(true);

        if (!same) {
            element.dataset.shown = kind;
            shown?.remove();
            holder.append(element);
        }

        const form = element.querySelector('form');

        if (form && id && !form.querySelector(`input[name="ids[]"][value="${id}"]`)) {
            const input = root.createElement('input');
            input.type = 'hidden';
            input.name = 'ids[]';
            input.value = id;
            form.append(input);

            const count = form.querySelectorAll('input[name="ids[]"]').length;

            if (count > 1) {
                element.querySelector('[data-notice-text]').textContent = template.dataset.many.replace(':count', String(count));
            }
        }
    };

    // The server says what is on this page now: links move up from the next
    // one, the count drops, and a changed row gets its badges and icons.
    const refresh = async () => {
        if (busy.size > 0) {
            return schedule();
        }

        const url = win.location.href;
        const asked = changes;
        let fresh;

        try {
            const response = await win.fetch(url, { headers: { Accept: 'text/html' }, credentials: 'same-origin' });

            if (!response.ok) {
                return undefined;
            }

            fresh = new win.DOMParser().parseFromString(await response.text(), 'text/html');

            if (response.redirected && fresh.querySelector('[data-list]')) {
                win.history.replaceState(null, '', response.url);
            }
        } catch {
            return undefined;
        }

        const current = list();
        const next = fresh.querySelector('[data-list]');

        if (busy.size > 0 || changes !== asked) {
            return schedule();
        }

        if (!current || !next) {
            return undefined;
        }

        // The menu counts what is left, too.
        root.querySelectorAll('[data-nav-count]').forEach((badge) => {
            const latest = fresh.querySelector(`[data-nav-count="${badge.dataset.navCount}"]`);

            if (latest) {
                badge.textContent = latest.textContent;
                badge.hidden = latest.hidden;
            }
        });

        const count = root.querySelector('[data-list-count]');

        if (count) {
            count.textContent = fresh.querySelector('[data-list-count]')?.textContent ?? count.textContent;
        }

        const rows = current.querySelector('[data-rows]');

        if (next.querySelector('[data-list-empty]') || !rows) {
            current.replaceChildren(...[...next.children].map((child) => root.adoptNode(child)));
            changed.clear();

            return undefined;
        }

        const freshRows = [...next.querySelectorAll('[data-shortcut-row]')];
        const find = (id) => rows.querySelector(`[data-item="${id}"]`);

        freshRows.forEach((row, index) => {
            const id = rowId(row);
            const here = find(id);

            if (here) {
                if (changed.has(id)) {
                    let focused = null;

                    if (here.contains(root.activeElement)) {
                        const action = root.activeElement.closest('form[data-shortcut]')?.dataset.shortcut;
                        focused = action ? `form[data-shortcut="${action}"] button` : '[data-shortcut-open]';
                    }

                    const body = root.adoptNode(row.querySelector('[data-item]'));
                    here.replaceWith(body);

                    if (focused) {
                        body.querySelector(focused)?.focus({ preventScroll: true });
                    }
                }
            } else if (!gone.has(id)) {
                const after = freshRows.slice(index + 1).map((later) => find(rowId(later))).find(Boolean);
                rows.insertBefore(root.adoptNode(row), after?.closest('[data-shortcut-row]') ?? null);
            }
        });

        changed.clear();
        root.dispatchEvent(new win.CustomEvent('docket:rows'));

        const pages = current.querySelector('[data-pages]');
        const freshPages = next.querySelector('[data-pages]');

        if (pages && freshPages) {
            pages.replaceWith(root.adoptNode(freshPages));
        }

        syncIds();

        return undefined;
    };

    const schedule = () => {
        win.clearTimeout(timer);
        timer = win.setTimeout(refresh, wait);
    };

    const removeRow = (row, id) => {
        const rows = [...row.parentElement.querySelectorAll('[data-shortcut-row]')];
        const index = rows.indexOf(row);
        const neighbour = rows[index + 1] ?? rows[index - 1];
        const cursor = row.hasAttribute('data-cursor');
        const keyboard = cursor || row.querySelector(':focus-visible') !== null;
        const element = bulk();
        const ticked = element ? data(element).selected.includes(id) : false;
        const marker = root.createComment('');

        row.replaceWith(marker);
        gone.add(id);
        syncIds();

        if (keyboard && neighbour) {
            neighbour.toggleAttribute('data-cursor', cursor);
            neighbour.querySelector('[data-shortcut-open]')?.focus({ preventScroll: true });
        }

        return () => {
            const moved = keyboard && neighbour?.contains(root.activeElement);
            neighbour?.removeAttribute('data-cursor');
            marker.replaceWith(row);

            if (moved) {
                row.toggleAttribute('data-cursor', cursor);
                row.querySelector('[data-shortcut-open]')?.focus({ preventScroll: true });
            }

            gone.delete(id);
            syncIds();

            if (ticked) {
                data(element).selected.push(id);
            }
        };
    };

    // Favorite and archive share one address for doing and undoing. Returns
    // a function that puts the button back.
    const flip = (form) => {
        const button = form.querySelector('button');
        const label = button.querySelector('span');
        const text = label.textContent;
        const before = { other: form.dataset.otherLabel, title: button.title, method: form.querySelector('input[name="_method"]') };

        const paint = (on) => {
            if (button.hasAttribute('aria-pressed')) {
                button.setAttribute('aria-pressed', on ? 'true' : 'false');
                button.classList.toggle('text-amber-600', on);
                button.classList.toggle('text-slate-600', !on);
                button.querySelector('svg')?.classList.toggle('fill-current', on);
            }
        };

        const added = before.method ? null : root.createElement('input');

        if (added) {
            added.type = 'hidden';
            added.name = '_method';
            added.value = 'delete';
            form.append(added);
        } else {
            before.method.remove();
        }

        label.textContent = before.other;
        form.dataset.otherLabel = text.trim();

        if (before.title && form.dataset.shortcut === 'archive') {
            button.title = before.other;
        }

        paint(added !== null);

        return () => {
            label.textContent = text;
            form.dataset.otherLabel = before.other;
            button.title = before.title;

            if (added) {
                added.remove();
            } else {
                form.append(before.method);
            }

            paint(added === null);
        };
    };

    const send = async (form, body) => {
        const response = await win.fetch(form.getAttribute('action'), {
            method: 'POST',
            body,
            credentials: 'same-origin',
            keepalive: true,
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (!response.ok || response.redirected) {
            throw new Error(String(response.status));
        }
    };

    root.addEventListener('submit', async (event) => {
        const form = event.target;
        const action = form.dataset?.shortcut;
        const row = form.closest?.('[data-shortcut-row]');

        if (event.defaultPrevented || !row || !row.closest('[data-list]') || !ACTIONS.includes(action)) {
            return;
        }

        event.preventDefault();

        const id = rowId(row);
        // Per action: archiving must not wait for a favorite still being saved.
        const key = `${id}:${action}`;

        if (busy.has(key)) {
            return;
        }

        try {
            win.sessionStorage.removeItem(CURSOR_KEY);
        } catch {
            // Storage unavailable: nothing was remembered.
        }

        const name = actionName(action, form.querySelector('input[name="_method"]') !== null);
        const body = new win.FormData(form);
        const leaves = leavesList(name, list().dataset.viewState);

        const undo = leaves ? removeRow(row, id) : flip(form);

        busy.add(key);
        changes++;

        try {
            await send(form, body);

            if (name === 'archive' || name === 'delete') {
                notice(name, id);
            }

            if (!leaves) {
                changed.add(id);
            }

            schedule();
        } catch {
            undo();
            notice('error');
        } finally {
            busy.delete(key);
        }
    });

    root.addEventListener('click', (event) => {
        event.target.closest?.('[data-notice-close]')?.closest('[data-shown]')?.remove();
    });
}
