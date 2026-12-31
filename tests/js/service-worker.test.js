import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

test('offline sync fetches the read-only copy and caches it at the reader URL', async () => {
    const listeners = new Map();
    const stores = new Map();
    const requests = [];
    const item = {
        url: '/items/1',
        fetch_url: '/items/1/offline',
        version: 'v1',
        title: 'Article',
        site: 'example.com',
        minutes: 1,
        images: [],
    };
    const caches = {
        async open(name) {
            if (!stores.has(name)) stores.set(name, new Map());
            const store = stores.get(name);
            return {
                async match(key) { return store.get(pathOf(key)); },
                async put(key, value) { store.set(pathOf(key), value); },
                async delete(key) { return store.delete(pathOf(key)); },
                async keys() { return [...store.keys()].map((path) => new Request(`https://app.test${path}`)); },
                async addAll() {},
            };
        },
        async match(key) {
            for (const store of stores.values()) {
                if (store.has(pathOf(key))) return store.get(pathOf(key));
            }
            return undefined;
        },
        async keys() { return [...stores.keys()]; },
        async delete(name) { return stores.delete(name); },
    };
    const fetch = async (input) => {
        const path = pathOf(input);
        requests.push(path);
        if (path === '/offline/articles') {
            return Response.json({ items: [item] });
        }
        if (path === item.fetch_url) {
            return new Response('<html><body>Saved article</body></html>', { status: 200 });
        }
        throw new Error(`Unexpected fetch: ${path}`);
    };
    const self = {
        location: new URL('https://app.test'),
        clients: { claim() {} },
        skipWaiting() {},
        addEventListener(name, callback) { listeners.set(name, callback); },
    };
    const context = { self, caches, fetch, Request, Response, URL, Map, Set, Date, Promise, console };
    const source = await readFile(new URL('../../public/sw.js', import.meta.url), 'utf8');
    vm.runInNewContext(source, context);

    let work;
    listeners.get('message')({ data: { type: 'sync' }, waitUntil(promise) { work = promise; } });
    await work;

    assert.ok(requests.includes(item.fetch_url));
    assert.ok(!requests.includes(item.url));
    assert.ok(stores.get('docket-articles-v2').has(item.url));
    assert.ok(!stores.get('docket-articles-v2').has(item.fetch_url));
});

function pathOf(key) {
    return new URL(typeof key === 'string' ? key : key.url, 'https://app.test').pathname;
}

test('an article fetched ahead is used once, and not after anything is posted', async () => {
    const listeners = new Map();
    const requests = [];
    const self = { location: new URL('https://app.test'), clients: { claim() {} }, skipWaiting() {}, addEventListener(name, callback) { listeners.set(name, callback); } };
    const fetch = async (input, options) => {
        requests.push([pathOf(input), options?.headers?.Purpose ?? 'open']);
        return new Response('Article', { status: 200 });
    };
    vm.runInNewContext(await readFile(new URL('../../public/sw.js', import.meta.url), 'utf8'), { self, fetch, caches: {}, Request, Response, URL, Map, Set, Date, Promise });

    const prefetch = async (path) => {
        let done;
        listeners.get('message')({ data: { type: 'prefetch', path }, waitUntil(promise) { done = promise; } });
        await done;
    };
    const request = async (method, path, mode = 'navigate') => {
        let response;
        listeners.get('fetch')({ request: { method, mode, url: `https://app.test${path}` }, respondWith(promise) { response = promise; } });
        await response;
    };

    await prefetch('/logout');
    await prefetch('/items/1');
    await request('GET', '/items/1');
    await request('GET', '/items/1');
    await prefetch('/items/2');
    await request('POST', '/items/2/favorite');
    await request('GET', '/items/2');

    assert.deepEqual(requests, [['/items/1', 'prefetch'], ['/items/1', 'open'], ['/items/2', 'prefetch'], ['/items/2', 'open']]);
    requests.length = 0;

    // Fetched while a background action was still on its way.
    const posted = request('POST', '/items/3/favorite', 'cors');
    await prefetch('/items/3');
    await posted;
    await request('GET', '/items/3');

    assert.deepEqual(requests, [['/items/3/favorite', 'open'], ['/items/3', 'prefetch'], ['/items/3', 'open']]);
});
