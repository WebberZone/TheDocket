import test from 'node:test';
import assert from 'node:assert/strict';
import { challengeFor, codeFromUrl, connectUrl, randomToken } from '../pairing.js';

const site = 'https://docket.example';

test('the challenge is the S256 digest of the verifier', async () => {
    // RFC 7636, appendix B.
    assert.equal(await challengeFor('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk'), 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM');
    assert.match(randomToken(), /^[A-Za-z0-9_-]{43}$/);
});

test('only the exact redirect address with this state gives a code', () => {
    assert.equal(new URL(connectUrl(site, 'chrome', 'c', 's')).searchParams.get('redirect_uri'), `${site}/extensions/connected`);
    assert.equal(codeFromUrl(`${site}/extensions/connected#code=abc&state=s`, site, 's'), 'abc');
    assert.equal(codeFromUrl(`${site}/extensions/connected#code=abc&state=other`, site, 's'), null);
    assert.equal(codeFromUrl(`${site}/extensions/connected-x#code=abc&state=s`, site, 's'), null);
    assert.equal(codeFromUrl('https://evil.example/extensions/connected#code=abc&state=s', site, 's'), null);
    assert.equal(codeFromUrl(undefined, site, 's'), null);
    assert.throws(() => codeFromUrl(`${site}/extensions/connected#error=access_denied&state=s`, site, 's'), /cancelled/);
});

test('connecting stores the token, and disconnecting revokes it', async () => {
    const elements = new Map();
    const element = (name) => {
        if (!elements.has(name)) {
            const listeners = {};
            elements.set(name, { value: '', textContent: '', checked: false, listeners, classList: { toggle() {} }, addEventListener: (type, fn) => { listeners[type] = fn; } });
        }

        return elements.get(name);
    };
    const storage = {};
    const requests = [];
    const removedTabs = [];
    let updated;
    const released = [];
    let approve = '';

    globalThis.document = { querySelector: element };
    globalThis.chrome = undefined;
    globalThis.browser = {
        runtime: { getBrowserInfo: async () => ({}) },
        permissions: { request: async () => true, remove: async ({ origins }) => released.push(...origins) },
        storage: { local: {
            get: async (keys) => Object.fromEntries(keys.filter((key) => key in storage).map((key) => [key, storage[key]])),
            set: async (values) => { Object.assign(storage, values); },
            remove: async (keys) => { keys.forEach((key) => delete storage[key]); },
        } },
        tabs: {
            create: async ({ url }) => {
                const state = new URL(url).searchParams.get('state');
                setImmediate(() => updated(7, { url: `${site}/extensions/connected#${approve}&state=${state}` }));
                return { id: 7 };
            },
            remove: async (id) => removedTabs.push(id),
            onUpdated: { addListener: (fn) => { updated = fn; }, removeListener() {} },
            onRemoved: { addListener() {}, removeListener() {} },
        },
    };
    globalThis.fetch = async (url, init) => {
        requests.push([init.method, url, init.body && JSON.parse(init.body)]);

        return init.method === 'DELETE'
            ? { ok: true, status: 204, json: async () => ({}) }
            : { ok: true, status: 201, json: async () => ({ token: '1|secret' }) };
    };

    await import('../options.js');
    element('#docket-url').value = `${site}/`;
    element('#consent').checked = true;
    const connect = () => element('#settings-form').listeners.submit({ preventDefault() {} });

    approve = 'error=access_denied';
    await connect();
    assert.equal(element('#status').textContent, 'The connection was cancelled.');
    assert.deepEqual([storage.token, requests.length], [undefined, 0]);
    assert.deepEqual(released.splice(0), ['https://docket.example/*']);

    approve = 'code=abc';
    await connect();
    assert.deepEqual([storage.token, storage.connected, storage.docketUrl], ['1|secret', true, site]);
    assert.equal(requests[0][2].code, 'abc');
    assert.equal(element('#token').value, '');
    assert.deepEqual(removedTabs, [7, 7]);

    // A failed reconnection keeps access to the site already connected, and no other.
    approve = 'error=access_denied';
    await connect();
    assert.deepEqual(released, []);
    element('#docket-url').value = 'https://other.example';
    globalThis.browser.tabs.create = async () => { throw new Error('No tab.'); };
    await connect();
    assert.deepEqual(released.splice(0), ['https://other.example/*']);

    await element('#clear').listeners.click();
    assert.deepEqual(requests[1].slice(0, 2), ['DELETE', `${site}/api/extensions/token`]);
    assert.deepEqual(storage, {});
});
