import test from 'node:test';
import assert from 'node:assert/strict';
import { actionFor, nextIndex } from '../../resources/js/shortcuts.js';

const press = (key, extra = {}) => ({ key, target: { tagName: 'BODY' }, ...extra });

test('keys map to actions', () => {
    assert.equal(actionFor(press('j')), 'next');
    assert.equal(actionFor(press('k')), 'previous');
    assert.equal(actionFor(press('#')), 'delete');
    assert.equal(actionFor(press('?')), 'help');
    assert.equal(actionFor(press('x')), null);
    assert.equal(actionFor(press('toString')), null);
});

test('typing, modifiers and open dialogs are left alone', () => {
    assert.equal(actionFor(press('e', { target: { tagName: 'INPUT', type: 'text' } })), null);
    assert.equal(actionFor(press('e', { target: { tagName: 'TEXTAREA' } })), null);
    assert.equal(actionFor(press('e', { target: { tagName: 'INPUT', type: 'checkbox' } })), 'archive');
    assert.equal(actionFor(press('f', { metaKey: true })), null);
    assert.equal(actionFor(press('f', { ctrlKey: true })), null);
    assert.equal(actionFor(press('e'), { dialogOpen: true }), null);
});

test('a held key moves but does not act', () => {
    assert.equal(actionFor(press('j', { repeat: true })), 'next');
    assert.equal(actionFor(press('#', { repeat: true })), null);
});

test('turned off, only help still works', () => {
    assert.equal(actionFor(press('e'), { enabled: false }), null);
    assert.equal(actionFor(press('?'), { enabled: false }), 'help');
});

test('the cursor stays within the list', () => {
    assert.equal(nextIndex(-1, 1, 3), 0);
    assert.equal(nextIndex(2, 1, 3), 2);
    assert.equal(nextIndex(0, -1, 3), 0);
    assert.equal(nextIndex(0, 1, 0), -1);
});

test('Option and AltGr are let through only to type #', () => {
    const altGr = { ctrlKey: true, altKey: true, getModifierState: (key) => key === 'AltGraph' };

    assert.equal(actionFor(press('#', altGr)), 'delete');
    assert.equal(actionFor(press('e', altGr)), null);
    assert.equal(actionFor(press('#', { altKey: true })), 'delete');
    assert.equal(actionFor(press('e', { altKey: true })), null);
    assert.equal(actionFor(press('#', { altKey: true, metaKey: true })), null);
    assert.equal(actionFor(press('#', { altKey: true, ctrlKey: true })), null);
});
