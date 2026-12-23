import test from 'node:test';
import assert from 'node:assert/strict';
import importProgress from '../../resources/js/import-progress.js';

const region = (name, text) => ({
    dataset: { progress: name },
    className: 'box',
    contains(element) { return element === this.focused; },
    focused: {},
    childNodes: [text],
    replaceChildren(...nodes) { this.childNodes = nodes; },
});

function page(regions, running) {
    return {
        querySelectorAll: () => regions,
        querySelector: (selector) => selector === '[data-progress-poll]'
            ? (running ? {} : null)
            : regions.find((item) => selector === `[data-progress="${item.dataset.progress}"]`) ?? null,
    };
}

function run(current, fresh) {
    const timers = [];
    const win = {
        location: { href: '/import', reload: () => assert.fail('reloaded') },
        setTimeout: (callback) => timers.push(callback),
        fetch: async () => ({ ok: true, text: async () => '' }),
    };
    importProgress(current, win, () => fresh);

    return timers;
}

test('progress is swapped in place until the work ends', async () => {
    const status = region('import', 'Importing: 1');
    const current = page([status], true);

    const timers = run(current, page([region('import', 'Importing: 2')], true));
    await timers.shift()();
    assert.deepEqual(status.childNodes, ['Importing: 2']);
    assert.equal(timers.length, 1);

    const done = run(current, page([region('import', 'Finished')], false));
    await done.shift()();
    assert.deepEqual(status.childNodes, ['Finished']);
    assert.equal(done.length, 0);
});

test('a page without the progress boxes stops the polling', async () => {
    const status = region('import', 'Importing: 1');
    const timers = run(page([status], true), page([], false));
    await timers.shift()();
    assert.deepEqual(status.childNodes, ['Importing: 1']);
    assert.equal(timers.length, 0);
});

test('a box with the keyboard focus waits for the next update', async () => {
    const status = region('import', 'Importing: 1');
    const current = Object.assign(page([status], true), { activeElement: status.focused });
    const timers = run(current, page([region('import', 'Finished')], false));
    await timers.shift()();
    assert.deepEqual(status.childNodes, ['Importing: 1']);
    current.activeElement = null;
    await timers.shift()();
    assert.deepEqual(status.childNodes, ['Finished']);
    assert.equal(timers.length, 0);
});
