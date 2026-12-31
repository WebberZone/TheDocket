/**
 * Keyboard shortcuts for the lists and the reader. Elements opt in with
 * data attributes:
 *
 *   <li data-shortcut-row>                a row j and k move between
 *   <a data-shortcut-open>                what o (and Enter) open
 *   <form data-shortcut="archive">        submitted by its key
 *   <details> <input data-shortcut-tags>  the reader's tag field
 *
 * The help dialog (#shortcuts-dialog) can turn them off for this browser.
 */
export const STORAGE_KEY = 'docket.shortcuts';
export const CURSOR_KEY = 'docket.shortcuts.cursor';

const KEYS = {
    j: 'next',
    k: 'previous',
    o: 'open',
    e: 'archive',
    f: 'favourite',
    t: 'tag',
    h: 'highlight',
    u: 'undo',
    '#': 'delete',
    Delete: 'delete',
    '/': 'search',
    '?': 'help',
};

const TEXTLESS_INPUTS = ['checkbox', 'radio', 'button', 'submit', 'reset'];

/**
 * The action a key press asks for, or null when it should be left alone:
 * with a modifier held, while typing, or while a dialog is open.
 */
export function actionFor(event, { dialogOpen = false, enabled = true } = {}) {
    // Some layouts type # with Option, or with AltGr, which Windows reports as Ctrl+Alt.
    const typedHash = event.key === '#' && (event.getModifierState?.('AltGraph') === true || (event.altKey && !event.ctrlKey));
    const modified = (event.ctrlKey || event.altKey) && !typedHash;

    if (event.defaultPrevented || event.isComposing || event.metaKey || modified || dialogOpen) {
        return null;
    }

    const target = event.target;
    const tag = target?.tagName;

    if (target?.isContentEditable || tag === 'TEXTAREA' || tag === 'SELECT' || (tag === 'INPUT' && !TEXTLESS_INPUTS.includes(target.type))) {
        return null;
    }

    const action = Object.hasOwn(KEYS, event.key) ? KEYS[event.key] : null;

    // Held keys only move: they must not archive or delete a run of items.
    if (action === null || (event.repeat && action !== 'next' && action !== 'previous')) {
        return null;
    }

    return enabled || action === 'help' ? action : null;
}

/**
 * The row j or k moves to, staying within the list.
 */
export function nextIndex(current, step, count) {
    if (count < 1) {
        return -1;
    }

    return current < 0 ? 0 : Math.min(count - 1, Math.max(0, current + step));
}

/** The tag picker hides the input it replaces, so it is asked to take focus. */
const focusTags = (field) => (field?.tomselect ?? field)?.focus();

/** The bulk tag box appears, and becomes a picker, a moment after the row is ticked. */
const focusBulkTags = (root, tries = 40) => {
    const field = root.getElementById('bulk-tags');
    const target = field?.tomselect?.control_input ?? field;

    if (target?.offsetParent) {
        focusTags(field);
        target.scrollIntoView({ block: 'center' });
    }

    if (tries > 0 && root.activeElement !== target) {
        window.setTimeout(() => focusBulkTags(root, tries - 1), 50);
    }
};

export default function shortcuts(root) {
    const rows = () => [...root.querySelectorAll('[data-shortcut-row]')];
    let cursor = -1;

    const enabled = () => {
        try {
            return window.localStorage.getItem(STORAGE_KEY) !== 'off';
        } catch {
            return true;
        }
    };

    // Buttons stop naming their key while the keys are turned off.
    const hints = () => root.documentElement.toggleAttribute('data-shortcuts-off', !enabled());
    hints();

    const moveTo = (index) => {
        const list = rows();
        cursor = Math.min(index, list.length - 1);
        list.forEach((row, position) => row.toggleAttribute('data-cursor', position === cursor));
        list[cursor]?.querySelector('[data-shortcut-open]')?.focus({ preventScroll: true });
        list[cursor]?.scrollIntoView({ block: 'nearest' });
    };

    // The row holding focus wins, so Tab and j/k never disagree.
    const currentRow = () => root.activeElement?.closest('[data-shortcut-row]') ?? rows()[cursor] ?? null;

    const submit = (action, row) => {
        const scope = row ?? (rows().length === 0 ? root : null);
        const form = scope?.querySelector(`form[data-shortcut="${action}"]`);

        if (!form) {
            return;
        }

        if (row) {
            try {
                window.sessionStorage.setItem(CURSOR_KEY, JSON.stringify({ url: window.location.href, index: rows().indexOf(row) }));
            } catch {
                // Storage unavailable: the cursor just starts again.
            }
        }

        form.requestSubmit();
    };

    const tag = (row) => {
        if (row) {
            const box = row.querySelector('input[type="checkbox"]');
            if (box && !box.checked) {
                box.click();
            }

            // The bulk controls appear once something is ticked.
            window.setTimeout(() => {
                const select = root.getElementById('bulk-action');
                if (select) {
                    select.value = 'tag';
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    focusBulkTags(root);
                }
            }, 0);

            return;
        }

        const field = root.querySelector('[data-shortcut-tags]');
        if (field) {
            field.closest('details')?.setAttribute('open', '');
            focusTags(field);
        }
    };

    const search = () => {
        // The page's own search first, then the menu's, which is hidden on a phone.
        const field = root.querySelector('main input[type="search"][name="q"], header input[type="search"][name="q"]')
            ?? [...root.querySelectorAll('[role="search"] input')].find((input) => input.offsetParent !== null);

        if (field) {
            field.focus();
            field.select();
        } else {
            const url = root.querySelector('[data-shortcut-search-url]')?.dataset.shortcutSearchUrl;
            if (url) {
                window.location.assign(url);
            }
        }
    };

    const run = (action, row = currentRow()) => {
        if (action === 'open') {
            row?.querySelector('[data-shortcut-open]')?.click();
        } else if (action === 'tag') {
            tag(row);
        } else if (action === 'highlight') {
            root.querySelector('[data-highlight-toolbar]:not([hidden]) [data-highlight-add]')?.click();
        } else if (action === 'search') {
            search();
        } else if (action === 'undo') {
            // The list's own notice comes after the page's message, so the newest Undo wins.
            [...root.querySelectorAll('[data-undo]')].at(-1)?.click();
        } else if (action === 'help') {
            root.getElementById('shortcuts-dialog')?.showModal();
        } else {
            submit(action, row);
        }
    };

    root.addEventListener('keydown', (event) => {
        const action = actionFor(event, { dialogOpen: root.querySelector('dialog[open]') !== null, enabled: enabled() });

        if (action === null) {
            return;
        }

        if (action === 'next' || action === 'previous') {
            if (rows().length === 0) {
                return;
            }
            event.preventDefault();
            moveTo(nextIndex(currentRow() ? rows().indexOf(currentRow()) : cursor, action === 'next' ? 1 : -1, rows().length));

            return;
        }

        event.preventDefault();
        run(action);
    });

    const toggle = root.querySelector('[data-shortcuts-toggle]');
    if (toggle) {
        toggle.checked = enabled();
        toggle.addEventListener('change', () => {
            try {
                window.localStorage.setItem(STORAGE_KEY, toggle.checked ? 'on' : 'off');
            } catch {
                // Private browsing: the choice cannot be remembered.
            }
            hints();
        });
    }

    try {
        const saved = JSON.parse(window.sessionStorage.getItem(CURSOR_KEY) || 'null');
        window.sessionStorage.removeItem(CURSOR_KEY);
        if (saved?.url === window.location.href && rows().length > 0) {
            moveTo(saved.index);
        }
    } catch {
        // Nothing to restore.
    }

    // The command palette runs the same actions.
    return { run, current: currentRow };
}
