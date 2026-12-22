import test from 'node:test';
import assert from 'node:assert/strict';
import { initPasskeys, toBytes, toText } from '../../resources/js/passkeys.js';

const bytes = (value) => Uint8Array.from(Buffer.from(value)).buffer;

function page(win) {
    const listeners = {};
    const button = { dataset: { optionsUrl: '/options', url: '/login' }, addEventListener: (type, fn) => { listeners[type] = fn; } };
    const status = { textContent: '' };
    const nodes = {
        '[data-passkey-login]': button,
        '[data-passkey-status]': status,
        'meta[name="csrf-token"]': { content: 'token' },
        'input[name="remember"]': { checked: true },
    };
    initPasskeys({ querySelector: (selector) => nodes[selector] ?? null }, win);

    return { button, status, click: () => listeners.click() };
}

test('binary fields round trip as base64url', () => {
    const value = Uint8Array.from([0, 250, 251, 255]);
    assert.equal(toText(value.buffer), 'APr7_w');
    assert.deepEqual(toBytes('APr7_w'), value);
});

test('signing in sends the assertion and follows the redirect', async () => {
    const sent = [];
    let target;
    const win = {
        PublicKeyCredential: {},
        location: { assign: (url) => { target = url; } },
        navigator: { credentials: { get: async ({ publicKey }) => {
            assert.deepEqual(publicKey.challenge, Uint8Array.from(Buffer.from('hi')));
            return { id: 'aWQ', rawId: bytes('id'), type: 'public-key', response: { clientDataJSON: bytes('c'), signature: bytes('s') } };
        } } },
        fetch: async (url, init) => {
            sent.push([url, init.body && JSON.parse(init.body)]);
            return { ok: true, status: 200, json: async () => (init.body ? { redirect: '/unread' } : { options: { challenge: 'aGk' } }) };
        },
    };

    await page(win).click();

    assert.equal(target, '/unread');
    assert.deepEqual(sent[1], ['/login', { credential: { id: 'aWQ', rawId: 'aWQ', type: 'public-key', response: { clientDataJSON: 'Yw', signature: 'cw' } }, remember: true }]);
});

test('a cancelled request says so and leaves the button usable', async () => {
    const win = {
        PublicKeyCredential: {},
        navigator: { credentials: { get: async () => { throw Object.assign(new Error('no'), { name: 'NotAllowedError' }); } } },
        fetch: async () => ({ ok: true, status: 200, json: async () => ({ options: { challenge: 'aGk' } }) }),
    };
    const { button, status, click } = page(win);

    await click();

    assert.equal(status.textContent, 'The passkey request was cancelled or timed out.');
    assert.equal(button.disabled, false);
});

test('an unsupported browser hides the button', () => {
    const { button, status } = page({ navigator: {} });

    assert.equal(button.hidden, true);
    assert.match(status.textContent, /does not support/);
});
