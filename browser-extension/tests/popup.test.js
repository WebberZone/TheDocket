import test from 'node:test';
import assert from 'node:assert/strict';

class Element {
    constructor() {
        this.textContent = '';
        this.value = '';
        this.dataset = {};
        this.listeners = {};
        this.classList = {
            values: new Set(['hidden']),
            add: (...values) => values.forEach((value) => this.classList.values.add(value)),
            remove: (...values) => values.forEach((value) => this.classList.values.delete(value)),
            toggle: (value, enabled) => enabled ? this.classList.values.add(value) : this.classList.values.delete(value),
            contains: (value) => this.classList.values.has(value),
        };
    }

    addEventListener(name, callback) {
        this.listeners[name] = callback;
    }

    click() {
        return this.listeners.click?.();
    }
}

async function openPopup({ chrome = false, stored = {}, tabUrl = 'https://example.com/story', response, fetchError, noteResponse, noteError } = {}) {
    const elements = new Map([
        ['#status', new Element()],
        ['#settings', new Element()],
        ['#open-docket', new Element()],
        ['#note-area', new Element()],
        ['#note', new Element()],
        ['#save-note', new Element()],
    ]);
    const calls = { requests: [], createdTabs: [], optionsOpened: 0 };
    const browser = {
        runtime: {
            getBrowserInfo: async () => ({}),
            openOptionsPage: async () => { calls.optionsOpened++; },
        },
        storage: { local: { get: async () => stored } },
        tabs: {
            query: async () => [{ url: tabUrl, title: 'Example story' }],
            create: async (options) => calls.createdTabs.push(options),
        },
        permissions: { contains: async () => true },
    };

    globalThis.browser = chrome ? undefined : browser;
    globalThis.chrome = chrome ? {
        runtime: {},
        storage: { local: { get: (_, done) => done(stored) } },
        tabs: {
            query: (_, done) => done([{ url: tabUrl, title: 'Example story' }]),
            create: (options, done) => { calls.createdTabs.push(options); done(); },
        },
        permissions: { contains: (_, done) => done(true) },
    } : undefined;
    globalThis.document = { querySelector: (selector) => elements.get(selector) };
    globalThis.fetch = async (url, options) => {
        calls.requests.push({ url, options });
        const isNote = calls.requests.length > 1;
        const failure = isNote ? noteError : fetchError;

        if (failure) {
            throw failure;
        }

        const reply = isNote ? noteResponse : response;

        return {
            status: reply?.status ?? 201,
            ok: reply?.ok ?? true,
            json: async () => reply?.body ?? { created: true, data: { id: 17, web_url: '/reading/items/17' } },
        };
    };

    await import(`../popup.js?case=${Math.random()}`);
    await new Promise((resolve) => setTimeout(resolve, 0));

    return { calls, elements };
}

const configured = {
    docketUrl: 'https://docket.example/reading',
    token: 'test-token',
    consentAccepted: true,
};

test('first run directs the user to setup without sending a request', async () => {
    const { calls, elements } = await openPopup();

    assert.match(elements.get('#status').textContent, /Connect this add-on/);
    assert.equal(elements.get('#settings').classList.contains('hidden'), false);
    assert.equal(calls.requests.length, 0);
});

test('first save confirms background extraction and opens the saved Docket item on request', async () => {
    const { calls, elements } = await openPopup({ stored: configured });

    assert.match(elements.get('#status').textContent, /saved to Docket.*extraction will run in the background/i);
    assert.equal(calls.requests.length, 1);
    assert.equal(calls.requests[0].url, 'https://docket.example/reading/api/items');
    assert.equal(calls.requests[0].options.headers.Authorization, 'Bearer test-token');
    assert.deepEqual(JSON.parse(calls.requests[0].options.body), {
        url: 'https://example.com/story',
        title: 'Example story',
    });
    assert.equal(elements.get('#open-docket').classList.contains('hidden'), false);

    await elements.get('#open-docket').click();
    assert.deepEqual(calls.createdTabs, [{ url: 'https://docket.example/reading/items/17' }]);
});

test('repeat save reports the duplicate and keeps its Open in Docket link', async () => {
    const { calls, elements } = await openPopup({
        stored: configured,
        response: { status: 200, ok: true, body: { created: false, data: { id: 17, web_url: 'https://docket.example/reading/items/17' } } },
    });

    assert.match(elements.get('#status').textContent, /already saved in Docket/i);
    await elements.get('#open-docket').click();
    assert.deepEqual(calls.createdTabs, [{ url: 'https://docket.example/reading/items/17' }]);
});

test('a revoked token is reported without exposing the token value', async () => {
    const { elements } = await openPopup({
        stored: configured,
        response: { status: 401, ok: false, body: {} },
    });

    assert.match(elements.get('#status').textContent, /rejected this token/i);
    assert.doesNotMatch(elements.get('#status').textContent, /test-token/);
});

test('an unavailable Docket server is reported without exposing the token value', async () => {
    const { elements } = await openPopup({ stored: configured, fetchError: new TypeError('network error') });

    assert.match(elements.get('#status').textContent, /Could not reach Docket/);
    assert.doesNotMatch(elements.get('#status').textContent, /test-token/);
});

test('a non-web tab is rejected before a request is sent', async () => {
    const { calls, elements } = await openPopup({ stored: configured, tabUrl: 'chrome://extensions' });

    assert.match(elements.get('#status').textContent, /regular HTTP or HTTPS page/);
    assert.equal(calls.requests.length, 0);
});

test('Chrome opens new and duplicate items on the configured instance', async () => {
    for (const created of [true, false]) {
        const { calls, elements } = await openPopup({
            chrome: true,
            stored: configured,
            response: { status: created ? 201 : 200, body: { created, data: { id: 17, web_url: 'http://internal/items/17' } } },
        });

        assert.equal(elements.get('#open-docket').classList.contains('hidden'), false);
        await elements.get('#open-docket').click();
        assert.deepEqual(calls.createdTabs, [{ url: 'https://docket.example/reading/items/17' }]);
    }
});

const takesNotes = { status: 201, ok: true, body: { created: true, notes: true, data: { id: 17 } } };

test('a note is offered after saving and sent with the same link', async () => {
    const { calls, elements } = await openPopup({
        stored: configured,
        response: takesNotes,
        noteResponse: { status: 200, body: { created: false, notes: true, data: { id: 17 } } },
    });

    assert.equal(elements.get('#note-area').classList.contains('hidden'), false);
    elements.get('#note').value = 'Read before Friday';
    await elements.get('#save-note').click();

    assert.deepEqual(JSON.parse(calls.requests[1].options.body), {
        url: 'https://example.com/story',
        title: 'Example story',
        note: 'Read before Friday',
    });
    assert.equal(elements.get('#note').value, '');
    assert.match(elements.get('#status').textContent, /Note saved/);
});

test('no note is offered when Docket does not take notes', async () => {
    const { elements } = await openPopup({ stored: configured });

    assert.equal(elements.get('#note-area').classList.contains('hidden'), true);
});

test('a note that is not saved stays in the field', async () => {
    const failures = [
        { noteResponse: { status: 422, ok: false, body: { errors: { note: ['Too long.'] } } } },
        { noteResponse: { status: 200, body: { created: false, notes: false } } },
        { noteError: new TypeError('network error') },
    ];

    for (const failure of failures) {
        const { elements } = await openPopup({ stored: configured, response: takesNotes, ...failure });

        elements.get('#note').value = 'Keep me';
        await elements.get('#save-note').click();

        assert.equal(elements.get('#note').value, 'Keep me');
        assert.equal(elements.get('#status').classList.contains('error'), true);
        assert.equal(elements.get('#save-note').disabled, false);
    }
});
