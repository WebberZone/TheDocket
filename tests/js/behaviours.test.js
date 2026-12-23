import test, { afterEach } from 'node:test';
import assert from 'node:assert/strict';
import behaviours from '../../resources/js/behaviours.js';

const originalGlobals = new Map();

function setGlobal(name, value) {
    if (!originalGlobals.has(name)) {
        originalGlobals.set(name, Object.getOwnPropertyDescriptor(globalThis, name));
    }

    Object.defineProperty(globalThis, name, { configurable: true, writable: true, value });
}

afterEach(() => {
    for (const [name, descriptor] of originalGlobals) {
        if (descriptor) {
            Object.defineProperty(globalThis, name, descriptor);
        } else {
            delete globalThis[name];
        }
    }
    originalGlobals.clear();
});

function copyControl({ writeText, execCommand = () => false, userAgent = 'Macintosh', withFeedback = true }) {
    class Element {}
    class HTMLElement extends Element {
        constructor(dataset = {}) {
            super();
            this.dataset = dataset;
            this.textContent = '';
        }
    }
    class HTMLInputElement extends HTMLElement {
        constructor(value) {
            super();
            this.value = value;
            this.selected = false;
            this.focused = false;
        }

        focus() { this.focused = true; }
        select() { this.selected = true; }
    }
    class HTMLTextAreaElement extends HTMLInputElement {}

    setGlobal('Element', Element);
    setGlobal('HTMLElement', HTMLElement);
    setGlobal('HTMLInputElement', HTMLInputElement);
    setGlobal('HTMLTextAreaElement', HTMLTextAreaElement);

    const source = new HTMLInputElement('dck_test_secret');
    const feedback = new HTMLElement();
    const button = new HTMLElement({
        copyTarget: '#token',
        ...(withFeedback && { copyFeedback: '#feedback' }),
    });
    button.textContent = 'Copy icon';
    const target = new Element();
    target.closest = (selector) => selector === '[data-copy-target]' ? button : null;
    const listeners = {};
    const root = { addEventListener: (name, callback) => { listeners[name] = callback; } };

    setGlobal('document', {
        querySelector: (selector) => ({ '#token': source, '#feedback': feedback })[selector] ?? null,
        execCommand,
    });
    setGlobal('navigator', { clipboard: writeText ? { writeText } : undefined, userAgent });
    setGlobal('window', { getSelection: () => null });
    setGlobal('setTimeout', () => 1);

    behaviours(root);
    listeners.click({ target });

    return { source, button, feedback };
}

test('copy control copies the complete value and announces success without replacing its icon', async () => {
    let copied;
    const result = copyControl({ writeText: async (value) => { copied = value; } });

    await Promise.resolve();

    assert.equal(copied, 'dck_test_secret');
    assert.equal(result.feedback.textContent, 'Copied');
    assert.equal(result.button.textContent, 'Copy icon');
});

test('copy fallback selects the value and announces manual-copy instructions', async () => {
    const result = copyControl({
        writeText: async () => { throw new Error('clipboard unavailable'); },
        execCommand: () => false,
    });

    await Promise.resolve();
    await Promise.resolve();

    assert.equal(result.source.focused, true);
    assert.equal(result.source.selected, true);
    assert.match(result.feedback.textContent, /text is selected; press ⌘C/);
});

test('a button without a feedback element shows a short hint on itself', () => {
    const { button, feedback } = copyControl({ withFeedback: false });

    assert.equal(button.textContent, 'Press ⌘C');
    assert.equal(feedback.textContent, '');
});

test('popovers close on an outside click and on Escape', () => {
    setGlobal('Element', class {});
    setGlobal('HTMLElement', class {});
    setGlobal('HTMLInputElement', class {});
    setGlobal('HTMLTextAreaElement', class {});
    let focused = false;
    const inside = {};
    const popover = {
        open: true,
        contains: (target) => target === inside,
        querySelector: () => ({ focus: () => { focused = true; } }),
    };
    const listeners = {};
    behaviours({
        addEventListener: (type, listener) => (listeners[type] ??= []).push(listener),
        querySelectorAll: (selector) => (selector === 'details[data-popover][open]' && popover.open ? [popover] : []),
        querySelector: () => null,
    });
    const click = (target) => listeners.click.forEach((listener) => listener({ target, preventDefault() {} }));

    click(inside);
    assert.equal(popover.open, true);
    click({});
    assert.equal(popover.open, false);

    popover.open = true;
    listeners.keydown.forEach((listener) => listener({ key: 'Escape' }));
    assert.equal(popover.open, false);
    assert.equal(focused, true);
});
