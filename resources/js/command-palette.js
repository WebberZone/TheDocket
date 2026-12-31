/**
 * The command palette: Cmd+K on macOS, Ctrl+K elsewhere. Pages come from the
 * server on first use; an action is offered only where this page can run it.
 */
const LIMIT = 100;

const plain = (text) => String(text).normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();

export function isOpenKey(event, mac) {
    const modifier = mac ? event.metaKey && !event.ctrlKey : event.ctrlKey && !event.metaKey;

    return Boolean(modifier) && !event.altKey && !event.shiftKey && !event.isComposing && event.key?.toLowerCase() === 'k';
}

/**
 * The entries holding every typed word, those starting with the query first.
 */
export function matches(commands, query) {
    const words = plain(query).split(/\s+/).filter(Boolean);
    const typed = words.join(' ');
    const rank = (command) => {
        const label = plain(command.label);

        if (label.startsWith(typed)) {
            return 0;
        }

        return label.includes(` ${typed}`) ? 1 : 2;
    };
    const found = commands.filter((command) => {
        const text = plain(`${command.label} ${command.group}`);

        return words.every((word) => text.includes(word));
    });

    return words.length === 0 ? found : found.sort((a, b) => rank(a) - rank(b));
}

export default function commandPalette(root, win, shortcuts) {
    const dialog = root.getElementById('command-palette');

    if (!dialog) {
        return;
    }

    const input = dialog.querySelector('input');
    const list = dialog.querySelector('[role="listbox"]');
    const error = dialog.querySelector('[data-command-error]');
    const mac = /Mac|iPhone|iPad/.test(win.navigator.platform);
    let commands = null;
    let loading = false;
    let row = null;
    let active = 0;

    const rows = () => root.querySelector('[data-shortcut-row]') !== null;
    const has = (selector) => (row ?? (rows() ? null : root))?.querySelector(selector) != null;
    const can = {
        save: () => root.querySelector('[data-dialog-open="quick-add-dialog"]') !== null,
        open: () => row !== null,
        archive: () => has('form[data-shortcut="archive"]'),
        favourite: () => has('form[data-shortcut="favourite"]'),
        delete: () => has('form[data-shortcut="delete"]'),
        tag: () => row !== null || root.querySelector('[data-shortcut-tags]') !== null,
        undo: () => root.querySelector('[data-undo]') !== null,
        help: () => root.getElementById('shortcuts-dialog') !== null,
    };

    const select = (index) => {
        const options = [...list.children];
        active = options.length === 0 ? 0 : (index + options.length) % options.length;
        options.forEach((option, position) => option.setAttribute('aria-selected', String(position === active)));

        if (options[active]) {
            input.setAttribute('aria-activedescendant', options[active].id);
            options[active].scrollIntoView({ block: 'nearest' });
        } else {
            input.removeAttribute('aria-activedescendant');
        }
    };

    const run = (action) => {
        // Closed first, so focus is back where it was before the action moves it.
        dialog.close();

        if (action === 'save') {
            root.querySelector('[data-dialog-open="quick-add-dialog"]')?.click();
        } else {
            shortcuts.run(action, row);
        }
    };

    const option = (command, position) => {
        const element = root.createElement(command.url ? 'a' : 'button');

        if (command.url) {
            element.href = command.url;
            element.addEventListener('click', () => dialog.close());
        } else {
            element.type = 'button';
            element.addEventListener('click', () => run(command.action));
        }

        element.id = `command-${position}`;
        element.tabIndex = -1;
        element.setAttribute('role', 'option');
        element.className = 'docket-command-option';

        const label = root.createElement('span');
        label.className = 'min-w-0 flex-1 truncate';
        label.textContent = command.label;

        const group = root.createElement('span');
        group.className = 'max-w-[45%] shrink-0 truncate text-xs text-slate-500';
        group.textContent = command.group;
        element.append(label, group);

        if (command.keys && !root.documentElement.hasAttribute('data-shortcuts-off')) {
            const keys = root.createElement('kbd');
            keys.className = 'shrink-0 rounded border border-slate-300 px-1.5 font-mono text-xs';
            keys.textContent = command.keys;
            element.append(keys);
        }

        element.addEventListener('mousemove', () => select(position));

        return element;
    };

    const render = () => {
        const title = row?.querySelector('[data-shortcut-open]')?.textContent.trim();
        // Tags go to every ticked link, so then they are not this link's alone.
        const shared = [...root.querySelectorAll('[data-shortcut-row] input[type="checkbox"]:checked')].some((box) => !row?.contains(box));
        const own = ['open', 'archive', 'favourite', 'delete', ...(shared ? [] : ['tag'])];
        const available = (commands ?? [])
            .filter((command) => command.url || can[command.action]?.())
            .map((command) => (title && own.includes(command.action)
                ? { ...command, group: `${dialog.dataset.linkGroup}: ${title}` }
                : command));
        const query = input.value.trim();
        const found = matches(available, query).slice(0, LIMIT);

        if (query !== '' && commands !== null) {
            found.push({
                label: dialog.dataset.searchLabel.replace(':query', () => query),
                group: '',
                url: `${dialog.dataset.searchUrl}?q=${encodeURIComponent(query)}`,
            });
        }

        list.replaceChildren(...found.map(option));
        select(0);
    };

    const load = async () => {
        if (commands !== null || loading) {
            return;
        }

        loading = true;
        error.hidden = true;

        try {
            const response = await win.fetch(dialog.dataset.commandsUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } });

            if (!response.ok || response.redirected) {
                throw new Error(String(response.status));
            }

            commands = (await response.json()).commands;
            render();
        } catch {
            error.hidden = false;
        }

        loading = false;
    };

    root.addEventListener('keydown', (event) => {
        if (!isOpenKey(event, mac) || event.defaultPrevented) {
            return;
        }

        // A held key must not open and close it over and over.
        if (event.repeat) {
            event.preventDefault();

            return;
        }

        if (dialog.open) {
            event.preventDefault();
            dialog.close();

            return;
        }

        if (root.querySelector('dialog[open]')) {
            return;
        }

        event.preventDefault();
        row = shortcuts.current();
        input.value = '';
        dialog.showModal();
        input.focus();
        render();
        load();
    });

    input.addEventListener('input', render);

    input.addEventListener('keydown', (event) => {
        if (event.isComposing) {
            return;
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            select(active + (event.key === 'ArrowDown' ? 1 : -1));
        } else if (event.key === 'Enter') {
            event.preventDefault();

            if (!event.repeat) {
                list.children[active]?.click();
            }
        }
    });

    // A click on the backdrop closes it, like Esc.
    dialog.addEventListener('click', (event) => {
        if (event.target !== dialog) {
            return;
        }

        const box = dialog.getBoundingClientRect();

        if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) {
            dialog.close();
        }
    });

    // A page restored from the back button must not come back with it open.
    win.addEventListener('pagehide', () => dialog.close());
}
