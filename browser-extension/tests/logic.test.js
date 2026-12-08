import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { apiEndpoint, fetchWithTimeout, isSupportedPageUrl, normaliseDocketUrl, permissionPattern, SaveTimeoutError, saveResultMessage } from '../logic.js';

test('gives up on a request that gets no response in time', async () => {
    const hangingFetch = (url, { signal }) => new Promise((resolve, reject) => {
        signal.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')));
    });

    await assert.rejects(
        fetchWithTimeout('https://docket.example/api/items', {}, 20, hangingFetch),
        (error) => error instanceof SaveTimeoutError && /did not respond in time/.test(error.message),
    );
});

test('passes through responses and network errors that arrive in time', async () => {
    const response = await fetchWithTimeout('https://docket.example/api/items', {}, 1000, async () => ({ status: 201 }));
    assert.equal(response.status, 201);

    await assert.rejects(
        fetchWithTimeout('https://docket.example/api/items', {}, 1000, async () => { throw new TypeError('Failed to fetch'); }),
        (error) => error instanceof TypeError,
    );
});

test('accepts Docket site URLs and builds the API endpoint, including a path prefix', () => {
    assert.equal(
        normaliseDocketUrl('https://docket.example/reading/'),
        'https://docket.example/reading',
    );
    assert.equal(apiEndpoint('https://docket.example/reading/'), 'https://docket.example/reading/api/items');
    assert.equal(apiEndpoint('https://app.thedocket.uk/'), 'https://app.thedocket.uk/api/items');
});

test('accepts HTTP only for local development hosts', () => {
    assert.equal(normaliseDocketUrl('http://localhost:8000/'), 'http://localhost:8000');
    assert.equal(apiEndpoint('http://127.0.0.1:8000'), 'http://127.0.0.1:8000/api/items');
    assert.throws(() => normaliseDocketUrl('http://docket.example/'), /Use HTTPS/);
});

test('rejects invalid API URLs and ambiguous request targets', () => {
    assert.throws(() => normaliseDocketUrl('not a URL'), /base URL/);
    assert.throws(() => normaliseDocketUrl('javascript:alert(1)'), /must use HTTPS/);
    assert.throws(() => normaliseDocketUrl('https://user:pass@docket.example/'), /must not contain credentials/);
    assert.throws(() => normaliseDocketUrl('https://docket.example/?next=other'), /must not contain credentials/);
    assert.throws(() => normaliseDocketUrl('https://docket.example/api/items'), /not its \/api\/items endpoint/);
});

test('requests access only to the configured API origin', () => {
    assert.equal(permissionPattern('https://docket.example/prefix'), 'https://docket.example/*');
    assert.equal(permissionPattern('http://localhost:8000'), 'http://localhost/*');
});

test('allows only regular web pages to be saved', () => {
    assert.equal(isSupportedPageUrl('https://example.com/article'), true);
    assert.equal(isSupportedPageUrl('http://localhost:8000/article'), true);
    assert.equal(isSupportedPageUrl('chrome://extensions'), false);
    assert.equal(isSupportedPageUrl('javascript:alert(1)'), false);
});

test('formats save, duplicate, authentication and API errors', () => {
    assert.equal(saveResultMessage(201, true), 'Saved to Docket.');
    assert.equal(saveResultMessage(200, false), 'This page is already in Docket.');
    assert.match(saveResultMessage(401, false), /rejected this token/);
    assert.match(saveResultMessage(422, false), /could not save this page/);
    assert.match(saveResultMessage(429, false), /too quickly/);
    assert.match(saveResultMessage(500, false), /error \(500\)/);
});

test('browser manifests use narrow invocation permissions and Firefox data disclosures', async () => {
    const chromeManifest = JSON.parse(await readFile(new URL('../manifest.chrome.json', import.meta.url)));
    const firefoxManifest = JSON.parse(await readFile(new URL('../manifest.firefox.json', import.meta.url)));

    for (const manifest of [chromeManifest, firefoxManifest]) {
        assert.equal(manifest.manifest_version, 3);
        assert.deepEqual(manifest.permissions, ['activeTab', 'storage']);
        assert.equal('content_scripts' in manifest, false);
        assert.equal('host_permissions' in manifest, false);
        assert.ok(manifest.optional_host_permissions.includes('https://*/*'));
    }

    const icon = await readFile(new URL('../icons/icon-128.png', import.meta.url));
    assert.equal(icon.readUInt32BE(16), 128);
    assert.equal(icon.readUInt32BE(20), 128);

    assert.equal(firefoxManifest.browser_specific_settings.gecko.strict_min_version, '140.0');
    assert.deepEqual(firefoxManifest.browser_specific_settings.gecko.data_collection_permissions.required, [
        'authenticationInfo',
        'browsingActivity',
        'websiteContent',
    ]);
});

test('store images have the expected dimensions', async () => {
    for (const [path, width, height] of [
        ['../store-assets/setup.png', 1280, 800],
        ['../store-assets/promotional-tile.png', 440, 280],
    ]) {
        const image = await readFile(new URL(path, import.meta.url));
        assert.equal(image.readUInt32BE(16), width);
        assert.equal(image.readUInt32BE(20), height);
    }
});
