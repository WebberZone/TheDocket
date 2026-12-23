import assert from 'node:assert/strict';
import test from 'node:test';
import navGroups from '../../resources/js/nav-groups.js';

function group(name, open = false) {
    const listeners = {};
    const details = {
        open,
        dataset: { navGroup: name },
        querySelector: () => ({ addEventListener: (type, handler) => { listeners[type] = handler; } }),
    };
    details.click = () => {
        listeners.click();
        details.open = !details.open;
    };

    return details;
}

function memory() {
    const values = {};

    return { getItem: (key) => values[key] ?? null, setItem: (key, value) => { values[key] = value; } };
}

test('an opened menu group stays open on the next page until it is closed', () => {
    const storage = memory();
    const page = (groups) => navGroups({ querySelectorAll: () => groups }, () => storage);

    const first = group('library');
    page([first]);
    first.click();

    const second = group('library');
    page([second, group('manage')]);
    assert.equal(second.open, true);
    second.click();

    const third = group('library');
    page([third]);
    assert.equal(third.open, false);
});

test('the menu works where storage is blocked', () => {
    const blocked = () => { throw new Error('SecurityError'); };
    const details = group('library');

    navGroups({ querySelectorAll: () => [details] }, blocked);
    details.click();

    assert.equal(details.open, true);
});
