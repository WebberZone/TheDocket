/**
 * Highlights in the reader. Each is found again by its quote and the text
 * around it, so a refetched article keeps them; one that cannot be placed
 * with confidence stays in the list and marks nothing.
 */

export const CONTEXT = 64;

/** The least surrounding text that may pick between repeats of a quote. */
const CONFIDENT = 8;

const BLOCKS = 'p, li, h1, h2, h3, h4, h5, h6, blockquote, pre, td, th, figcaption, dt, dd, div';

/**
 * Text with runs of white space made one space, and for each character the
 * position it came from.
 */
export function normalise(raw) {
    let text = '';
    const map = [];

    for (let index = 0; index < raw.length; index += 1) {
        const space = /\s/.test(raw[index]);

        if (space && (text === '' || text.endsWith(' '))) {
            continue;
        }

        text += space ? ' ' : raw[index];
        map.push(index);
    }

    return { text, map };
}

/** The quote and context for the raw range start to end. */
export function describe(raw, start, end) {
    const quote = normalise(raw.slice(start, end)).text.trim();

    if (quote === '') {
        return null;
    }

    const before = normalise(raw.slice(0, start)).text;
    const after = normalise(raw.slice(end)).text;
    const lead = /^\s/.test(raw.slice(start, end)) && !before.endsWith(' ') ? ' ' : '';
    const trail = /\s$/.test(raw.slice(start, end)) && !after.startsWith(' ') ? ' ' : '';

    // A cut through an emoji leaves half a character, which the server cannot read.
    const prefix = (before + lead).slice(-CONTEXT).replace(/^[\uDC00-\uDFFF]/, '');
    const suffix = (trail + after).slice(0, CONTEXT).replace(/[\uD800-\uDBFF]$/, '');

    return { quote, prefix, suffix };
}

function shared(a, b, fromEnd) {
    let count = 0;

    while (count < a.length && count < b.length && a[fromEnd ? a.length - 1 - count : count] === b[fromEnd ? b.length - 1 - count : count]) {
        count += 1;
    }

    return count;
}

/** The raw range a highlight belongs to, or null when unsure. */
export function locate(raw, { quote, prefix = '', suffix = '' }) {
    const { text, map } = normalise(raw);
    const wanted = normalise(quote).text.trim();
    const found = [];

    for (let at = text.indexOf(wanted); wanted !== '' && at !== -1; at = text.indexOf(wanted, at + 1)) {
        found.push({
            at,
            score: shared(text.slice(0, at), prefix, true) + shared(text.slice(at + wanted.length), suffix, false),
        });
    }

    found.sort((a, b) => b.score - a.score);

    if (found.length === 0 || (found.length > 1 && (found[0].score < CONFIDENT || found[0].score === found[1].score))) {
        return null;
    }

    const { at } = found[0];

    return { start: map[at], end: map[at + wanted.length - 1] + 1 };
}

const SVG = 'http://www.w3.org/2000/svg';

/**
 * The article's text nodes with their place in one string. A line break or a
 * new block reads as a space.
 */
export function collect(container) {
    const walker = document.createTreeWalker(container, 0x1 | 0x4) /* elements and text */;
    const parts = [];
    let raw = '';
    let block = null;

    while (walker.nextNode()) {
        const node = walker.currentNode;

        if (node.nodeType !== 3) {
            if (node.nodeName === 'BR') {
                raw += ' ';
            }
            continue;
        }

        // A <mark> inside a chart's labels would blank them.
        if (node.parentElement.namespaceURI === SVG) {
            continue;
        }

        const parent = node.parentElement.closest(BLOCKS);

        if (parent !== block) {
            raw += ' ';
            block = parent;
        }

        parts.push({ node, start: raw.length });
        raw += node.textContent;
    }

    return { raw, parts };
}

/** Where a selection's end sits in the collected string. */
function offsetOf(parts, container, offset) {
    for (const { node, start } of parts) {
        if (node === container) {
            return start + offset;
        }

        // An end given as an element and child index: the first text at or after it.
        const boundary = document.createRange();
        boundary.setStart(container, offset);

        if (boundary.comparePoint(node, 0) >= 0) {
            return start;
        }
    }

    const last = parts.at(-1);

    return last ? last.start + last.node.textContent.length : 0;
}

/** The server's words only for a refused highlight; "Failed to fetch" helps nobody. */
export function failureMessage(status, message) {
    return status === 422 && message ? message : 'The highlight could not be saved. Check your connection and try again.';
}

function unmark(content, id) {
    for (const mark of content.querySelectorAll(`mark[data-highlight-mark="${id}"]`)) {
        mark.replaceWith(...mark.childNodes);
    }
}

/** Mark one highlight in the article; false when it cannot be placed. */
function mark(content, entry) {
    const id = entry.dataset.highlight;
    const { raw, parts } = collect(content);
    const range = locate(raw, entry.dataset);

    if (range === null) {
        return false;
    }

    for (const { node, start } of parts) {
        const from = Math.max(0, range.start - start);
        const to = Math.min(node.textContent.length, range.end - start);

        if (from >= to || node.textContent.slice(from, to).trim() === '') {
            continue;
        }

        const piece = from > 0 ? node.splitText(from) : node;

        if (to - from < piece.textContent.length) {
            piece.splitText(to - from);
        }

        const element = document.createElement('mark');
        element.dataset.highlightMark = id;
        element.className = 'reader-highlight';
        element.tabIndex = 0;
        piece.replaceWith(element);
        element.append(piece);
    }

    return true;
}

function place(content, entry) {
    const placed = content !== null && mark(content, entry);
    entry.querySelector('[data-highlight-detached]').hidden = placed;
    entry.querySelector('[data-highlight-jump]').hidden = !placed;
}

export default function highlights(root) {
    const section = root.querySelector('[data-highlights]');

    if (!section) {
        return;
    }

    const content = root.querySelector('.reader-content');
    const list = section.querySelector('[data-highlight-list]');
    const toolbar = root.querySelector('[data-highlight-toolbar]');
    const dialog = root.querySelector('[data-highlight-dialog]');
    let selected = null;

    list.querySelectorAll('[data-highlight]').forEach((entry) => place(content, entry));

    list.addEventListener('click', (event) => {
        const id = event.target.closest('[data-highlight-jump]')?.closest('[data-highlight]').dataset.highlight;

        if (id) {
            const first = content.querySelector(`mark[data-highlight-mark="${id}"]`);
            first?.scrollIntoView({ block: 'center' });
            first?.focus({ preventScroll: true });
        }
    });

    if (!content || !toolbar) {
        return;
    }

    let popover = null;

    const closePopover = () => {
        popover?.remove();
        popover = null;
    };

    // Beside the passage, so the reader keeps their place.
    const openEntry = (event) => {
        const found = event.target.closest?.('mark[data-highlight-mark]');

        if (!found || event.target.closest('a') || window.getSelection()?.isCollapsed === false) {
            return;
        }

        const entry = root.getElementById(`highlight-${found.dataset.highlightMark}`);

        if (!entry) {
            return;
        }

        closePopover();
        popover = root.createElement('div');
        popover.className = 'reader-panel absolute z-20 w-64 space-y-2 rounded-lg border p-3 font-sans text-sm shadow-lg';
        popover.setAttribute('role', 'group');
        popover.setAttribute('aria-label', 'Highlight');

        const note = entry.querySelector('[data-highlight-note]');
        if (note) {
            const text = root.createElement('p');
            text.className = 'whitespace-pre-line';
            text.textContent = note.textContent;
            popover.append(text);
        }

        const actions = root.createElement('div');
        actions.className = 'flex gap-4';

        const button = (label, action) => {
            const element = root.createElement('button');
            element.type = 'button';
            element.className = 'underline underline-offset-2';
            element.textContent = label;
            element.addEventListener('click', action);
            actions.append(element);

            return element;
        };

        button('Note', () => {
            closePopover();
            const details = entry.querySelector('details');
            details.open = true;
            entry.scrollIntoView({ block: 'center' });
            details.querySelector('textarea').focus({ preventScroll: true });
        });
        const remove = button('Delete', () => entry.querySelector('[data-highlight-delete]').requestSubmit());

        popover.append(actions);
        root.body.append(popover);

        const box = found.getBoundingClientRect();
        popover.style.top = `${window.scrollY + box.bottom + 6}px`;
        popover.style.left = `${Math.max(8, Math.min(window.scrollX + box.left, window.innerWidth - popover.offsetWidth - 8))}px`;
        remove.focus({ preventScroll: true });
    };

    root.addEventListener('click', (event) => {
        if (popover && !popover.contains(event.target) && !event.target.closest?.('mark[data-highlight-mark], dialog')) {
            closePopover();
        }
    });
    root.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closePopover();
        }
    });

    // The dialog asks first; the confirmed submit arrives here.
    list.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-highlight-delete]');

        if (!form) {
            return;
        }

        event.preventDefault();

        const response = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json' }, body: new FormData(form) }).catch(() => null);

        if (!response?.ok) {
            form.submit();

            return;
        }

        const entry = form.closest('[data-highlight]');
        closePopover();
        unmark(content, entry.dataset.highlight);
        entry.remove();
        section.hidden = list.children.length === 0;
    });

    content.addEventListener('click', openEntry);
    content.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            openEntry(event);
        }
    });

    const error = toolbar.querySelector('[data-highlight-error]');

    // Remembered as it changes: tapping a button can clear the selection first.
    root.addEventListener('selectionchange', () => {
        const selection = window.getSelection();

        if (toolbar.contains(root.activeElement) || dialog.open) {
            return;
        }

        selected = null;

        if (selection && !selection.isCollapsed && selection.rangeCount > 0) {
            const range = selection.getRangeAt(0);

            if (content.contains(range.startContainer) && content.contains(range.endContainer)) {
                const { raw, parts } = collect(content);
                selected = describe(raw, offsetOf(parts, range.startContainer, range.startOffset), offsetOf(parts, range.endContainer, range.endOffset));
            }
        }

        toolbar.hidden = selected === null;
        error.hidden = true;
    });

    toolbar.addEventListener('pointerdown', (event) => event.preventDefault());

    const save = async (passage, note) => {
        let status = 0;
        let message = '';

        try {
            const response = await fetch(section.dataset.highlightsUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': root.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                body: JSON.stringify({ ...passage, note }),
            });
            status = response.status;
            const body = await response.json();

            if (!response.ok) {
                message = body.message;
                throw new Error(message);
            }

            const template = document.createElement('template');
            template.innerHTML = body.html.trim();
            const entry = template.content.firstElementChild;
            const old = root.getElementById(entry.id);

            unmark(content, body.id);
            if (old) {
                old.replaceWith(entry);
            } else {
                list.append(entry);
            }
            section.hidden = false;
            place(content, entry);
            window.getSelection()?.removeAllRanges();
            toolbar.hidden = true;
        } catch {
            error.textContent = failureMessage(status, message);
            error.hidden = false;
            toolbar.hidden = false;
        }
    };

    toolbar.addEventListener('click', (event) => {
        const button = event.target.closest('[data-highlight-add]');

        if (!button || selected === null) {
            return;
        }

        const passage = selected;

        if (button.dataset.highlightAdd !== 'note') {
            save(passage, '');

            return;
        }

        const field = dialog.querySelector('textarea');
        field.value = '';
        dialog.returnValue = '';
        dialog.addEventListener('close', () => {
            if (dialog.returnValue === 'save') {
                save(passage, field.value);
            }
        }, { once: true });
        dialog.showModal();
    });
}
