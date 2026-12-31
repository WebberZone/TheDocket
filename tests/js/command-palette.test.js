import assert from 'node:assert/strict';
import test from 'node:test';
import { isOpenKey, matches } from '../../resources/js/command-palette.js';

const press = (extra) => ({ key: 'k', ...extra });

test('it opens with the platform modifier only', () => {
    assert.equal(isOpenKey(press({ metaKey: true }), true), true);
    assert.equal(isOpenKey(press({ ctrlKey: true }), true), false);
    assert.equal(isOpenKey(press({ ctrlKey: true }), false), true);
    assert.equal(isOpenKey(press({ ctrlKey: true, shiftKey: true }), false), false);
    assert.equal(isOpenKey(press({}), false), false);
});

test('every word must match, and a leading match comes first', () => {
    const commands = [
        { label: 'Media library', group: 'Library' },
        { label: 'Lists', group: 'Library' },
        { label: 'Café', group: 'Tag' },
    ];

    assert.deepEqual(matches(commands, 'li').map((c) => c.label), ['Lists', 'Media library']);
    assert.deepEqual(matches(commands, 'cafe tag').map((c) => c.label), ['Café']);
    assert.deepEqual(matches(commands, 'zzz'), []);
});
