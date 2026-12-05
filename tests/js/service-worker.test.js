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
