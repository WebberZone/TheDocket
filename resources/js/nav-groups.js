const KEY = 'docket.menu';

/**
 * Keeps the menu groups the reader has opened open on later pages. The
 * server already opens the group holding the current page.
 *
 * @since 0.23.0
 */
export default (document, storage) => {
    const read = () => {
        try {
            return new Set(JSON.parse(storage().getItem(KEY) || '[]'));
        } catch {
            return new Set();
        }
    };
    const remembered = read();

    document.querySelectorAll('details[data-nav-group]').forEach((group) => {
        const name = group.dataset.navGroup;

        if (remembered.has(name)) {
            group.open = true;
        }

        // On click, not "toggle", which also fires for groups drawn open.
        group.querySelector('summary').addEventListener('click', () => {
            const open = read();
            group.open ? open.delete(name) : open.add(name);

            try {
                storage().setItem(KEY, JSON.stringify([...open]));
            } catch {
                // Storage is full or blocked: the group still opens.
            }
        });
    });
};
