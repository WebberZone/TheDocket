import assert from 'node:assert/strict';
import test from 'node:test';
import { initCaptureShare } from '../../resources/js/capture-share.js';

function harness({ canShare = true, shareSupported = true, fetchResponse, shareResult = Promise.resolve() } = {}) {
    const handlers = {};
    const button = {
        dataset: { shortcutUrl: '/downloads/Share%20to%20Docket.shortcut', shortcutTitle: 'Share to Docket' },
        disabled: false,
        hidden: true,
        addEventListener: (name, callback) => { handlers[name] = callback; },
    };
    const status = { textContent: '' };
    let active = true;
    let shared = null;
    const browser = {
        File: class {
            constructor(parts, name, options) {
                this.parts = parts;
                this.name = name;
                this.type = options.type;
            }
        },
        fetch: async () => fetchResponse ?? {
            ok: true,
            redirected: false,
            headers: { get: () => 'application/octet-stream' },
            blob: async () => ({ size: 10 }),
        },
        navigator: {
            canShare: () => canShare,
            share: shareSupported ? (data) => {
                assert.equal(active, true);
                shared = data;
                return shareResult;
            } : undefined,
        },
    };
    const root = { querySelector: (selector) => selector === '[data-shortcut-share]' ? button : status };

    initCaptureShare(root, browser);

    return {
        button,
        browser,
        handlers,
        setActive: (value) => { active = value; },
        shared: () => shared,
        status,
    };
}

test('prepares the signed file before enabling a user-gesture share', async () => {
    const testHarness = harness();
    await new Promise((resolve) => setImmediate(resolve));

    assert.equal(testHarness.button.disabled, false);
    testHarness.handlers.click();
    assert.equal(testHarness.shared().files[0].name, 'Share to Docket.shortcut');
    assert.equal(testHarness.shared().files[0].type, 'application/octet-stream');
    await new Promise((resolve) => setImmediate(resolve));
    assert.match(testHarness.status.textContent, /share sheet closed/i);
});

test('keeps download fallback and does not force another action when sharing is canceled', async () => {
    let rejectShare;
    const shareResult = new Promise((resolve, reject) => { rejectShare = reject; });
    const error = new Error('cancelled');
    error.name = 'AbortError';
    const testHarness = harness({ shareResult });
    await new Promise((resolve) => setImmediate(resolve));
    testHarness.handlers.click();
    rejectShare(error);
    await new Promise((resolve) => setImmediate(resolve));

    assert.match(testHarness.status.textContent, /canceled/i);
    assert.equal(testHarness.button.hidden, false);
});

test('hides file sharing and leaves the separate download fallback when file sharing is unsupported', async () => {
    const testHarness = harness({ canShare: false });
    await new Promise((resolve) => setImmediate(resolve));

    assert.equal(testHarness.button.hidden, true);
    assert.match(testHarness.status.textContent, /download button/i);
});

test('explains the fallback when the browser has no file share API', () => {
    const testHarness = harness({ shareSupported: false });

    assert.equal(testHarness.button.hidden, true);
    assert.match(testHarness.status.textContent, /download button/i);
});

test('does not share a login redirect or non-shortcut response', async () => {
    const testHarness = harness({ fetchResponse: {
        ok: true,
        redirected: true,
        headers: { get: () => 'text/html' },
    } });
    await new Promise((resolve) => setImmediate(resolve));

    assert.equal(testHarness.button.hidden, true);
    assert.equal(testHarness.shared(), null);
});
