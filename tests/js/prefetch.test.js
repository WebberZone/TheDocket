import assert from 'node:assert/strict';
import test from 'node:test';
import { articlePath } from '../../resources/js/prefetch.js';

const link = (href, download = false) => ({ href, hasAttribute: () => download });
const origin = 'https://app.test';

test('only reader addresses are fetched ahead', () => {
    assert.equal(articlePath(link(`${origin}/items/12`), origin), '/items/12');
    assert.equal(articlePath(link(`${origin}/items/12#note`), origin), '/items/12');

    for (const href of ['/items/12/epub', '/items/12/pdf', '/logout', '/items/12?x=1', '/unread']) {
        assert.equal(articlePath(link(`${origin}${href}`), origin), null, href);
    }

    assert.equal(articlePath(link('https://other.test/items/12'), origin), null);
    assert.equal(articlePath(link(`${origin}/items/12`, true), origin), null);
    assert.equal(articlePath(null, origin), null);
});
