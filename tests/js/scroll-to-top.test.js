import test from 'node:test';
import assert from 'node:assert/strict';
import scrollToTop, { SCROLL_TO_TOP_THRESHOLD } from '../../resources/js/scroll-to-top.js';

test('scroll control appears after the reading threshold and tracks scrolling', () => {
    let listener;
    globalThis.window = {
        scrollY: SCROLL_TO_TOP_THRESHOLD,
        addEventListener: (name, callback, options) => { listener = { name, callback, options }; },
    };
    const component = scrollToTop();
    component.init();
    assert.equal(component.visible, false);
    assert.equal(listener.name, 'scroll');
    assert.equal(listener.options.passive, true);
    window.scrollY = SCROLL_TO_TOP_THRESHOLD + 1;
    listener.callback();
    assert.equal(component.visible, true);
});

test('scroll control focuses the reading landmark and honours reduced motion', () => {
    let focused = false;
    let scroll;
    globalThis.document = { getElementById: () => ({ focus: ({ preventScroll }) => { focused = preventScroll; } }) };
    globalThis.window = {
        matchMedia: () => ({ matches: true }),
        scrollTo: (...args) => { scroll = args; },
    };
    scrollToTop().go();
    assert.equal(focused, true);
    assert.deepEqual(scroll, [0, 0]);
});
