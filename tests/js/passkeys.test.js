import test from 'node:test';
import assert from 'node:assert/strict';
import { ServerError, UserCancelledError } from '@laravel/passkeys';
import { initPasskeys } from '../../resources/js/passkeys.js';

function page(client) {
    const listeners = {};
    const went = [];
    const listen = (type, fn) => { listeners[type] = fn; };
    const button = { dataset: { optionsUrl: '/options', url: '/login' }, addEventListener: listen };
    const add = {};
    const form = {
        action: '/store',
        dataset: { optionsUrl: '/new-options', confirmUrl: '/confirm' },
        addEventListener: listen,
        querySelector: (selector) => (selector === 'button' ? add : { value: 'My laptop' }),
    };
    const status = { textContent: '' };
    const nodes = {
        '[data-passkey-login]': button,
        '[data-passkey-register]': form,
        '[data-passkey-status]': status,
        'input[name="remember"]': { checked: true },
    };
    const win = { location: { assign: (url) => went.push(url), reload: () => went.push('reload') } };
    initPasskeys({ querySelector: (selector) => nodes[selector] ?? null }, win, { isSupported: () => true, ...client });

    return { button, add, status, went, click: () => listeners.click(), submit: () => listeners.submit({ preventDefault() {} }) };
}

test('signing in uses the page addresses and follows the redirect', async () => {
    let sent;
    const { went, click } = page({ verify: async (options) => { sent = options; return { redirect: '/unread' }; } });

    await click();

    assert.deepEqual(sent.routes, { options: '/options', submit: '/login' });
    assert.equal(sent.remember(), true);
    assert.deepEqual(went, ['/unread']);
});

test('adding a passkey sends its name and reloads the page', async () => {
    let sent;
    const { went, submit } = page({ register: async (options) => { sent = options; } });

    await submit();

    assert.deepEqual(sent, { name: 'My laptop', routes: { options: '/new-options', submit: '/store' } });
    assert.deepEqual(went, ['reload']);
});

test('an expired password confirmation is asked for again', async () => {
    const { status, went, submit } = page({ register: async () => { throw new ServerError('Password confirmation required.', 423); } });

    await submit();

    assert.deepEqual(went, ['/confirm']);
    assert.equal(status.textContent, '');
});

test('a failed request says why and leaves the button usable', async () => {
    for (const [error, message] of [[new UserCancelledError(), /cancelled/], [new ServerError('Too Many Attempts.', 429), /Wait a minute/]]) {
        const { button, status, went, click } = page({ verify: async () => { throw error; } });

        await click();

        assert.match(status.textContent, message);
        assert.equal(button.disabled, false);
        assert.deepEqual(went, []);
    }
});

test('an unsupported browser hides the button', () => {
    const { button, status } = page({ isSupported: () => false });

    assert.equal(button.hidden, true);
    assert.match(status.textContent, /does not support/);
});
