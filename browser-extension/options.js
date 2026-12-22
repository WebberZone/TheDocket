import { fetchJsonWithTimeout, normaliseDocketUrl, permissionPattern } from './logic.js';
import { challengeFor, codeFromUrl, connectUrl, randomToken, redirectUri } from './pairing.js';

const isFirefox = typeof globalThis.browser?.runtime?.getBrowserInfo === 'function';
const extensionApi = isFirefox ? globalThis.browser : globalThis.chrome ?? globalThis.browser;
const form = document.querySelector('#settings-form');
const docketUrlInput = document.querySelector('#docket-url');
const tokenInput = document.querySelector('#token');
const consentInput = document.querySelector('#consent');
const statusElement = document.querySelector('#status');
const clearButton = document.querySelector('#clear');
const saveTokenButton = document.querySelector('#save-token');

function callApi(target, method, ...args) {
    if (isFirefox) {
        return target[method](...args);
    }

    return new Promise((resolve, reject) => {
        target[method](...args, (result) => {
            const error = extensionApi.runtime.lastError;

            if (error) {
                reject(new Error(error.message));
                return;
            }

            resolve(result);
        });
    });
}

function showStatus(message, isError = false) {
    statusElement.textContent = message;
    statusElement.classList.toggle('error', isError);
}

const client = isFirefox ? 'firefox' : (globalThis.navigator?.userAgent ?? '').includes('Chrome/') ? 'chrome' : 'safari';
// Long enough to sign in with an authenticator code.
const CONNECT_TIMEOUT_MS = 5 * 60 * 1000;

async function loadSettings() {
    const stored = await callApi(extensionApi.storage.local, 'get', ['docketUrl', 'token', 'consentAccepted', 'connected']);

    docketUrlInput.value = stored.docketUrl ?? '';
    tokenInput.value = stored.connected ? '' : stored.token ?? '';
    consentInput.checked = stored.consentAccepted === true;
    clearButton.disabled = !stored.docketUrl && !stored.token;

    if (stored.connected) {
        showStatus('Connected. Click the toolbar button on a page to save it to Docket.');
    }
}

// Checks the address and consent, and asks for access to that site only.
async function prepare() {
    const docketUrl = normaliseDocketUrl(docketUrlInput.value);

    if (!consentInput.checked) {
        throw new Error('Confirm how the add-on uses your page details and token.');
    }

    let granted;

    try {
        granted = await callApi(extensionApi.permissions, 'request', { origins: [permissionPattern(docketUrl)] });
    } catch {
        throw new Error('Could not save settings or request site access. Try again.');
    }

    if (!granted) {
        throw new Error('Permission was not granted. The add-on cannot connect to this Docket site.');
    }

    return docketUrl;
}

// Ends the token Docket issued to this add-on. A hand-made one is left alone.
async function revoke(stored) {
    if (!stored.connected || !stored.token || !stored.docketUrl) {
        return true;
    }

    try {
        const { status } = await fetchJsonWithTimeout(`${stored.docketUrl}/api/extensions/token`, {
            method: 'DELETE',
            redirect: 'error',
            headers: { Accept: 'application/json', Authorization: `Bearer ${stored.token}` },
        });

        return status === 204 || status === 401;
    } catch {
        return false;
    }
}

async function store(docketUrl, token, connected) {
    const old = await callApi(extensionApi.storage.local, 'get', ['docketUrl', 'token', 'connected']);
    const oldPattern = old.docketUrl ? permissionPattern(old.docketUrl) : null;

    if (old.token !== token) {
        await revoke(old);
    }

    await callApi(extensionApi.storage.local, 'set', { docketUrl, token, connected, consentAccepted: true });

    if (oldPattern && oldPattern !== permissionPattern(docketUrl)) {
        await callApi(extensionApi.permissions, 'remove', { origins: [oldPattern] }).catch(() => {});
    }

    clearButton.disabled = false;
}

// Opens the approval page and waits for the tab to reach the redirect address.
async function approvalCode(docketUrl, state, challenge) {
    const tab = await callApi(extensionApi.tabs, 'create', { url: connectUrl(docketUrl, client, challenge, state) });
    let stop;

    try {
        return await new Promise((resolve, reject) => {
            const updated = (tabId, change) => {
                if (tabId !== tab.id) {
                    return;
                }

                try {
                    const code = codeFromUrl(change.url, docketUrl, state);

                    if (code !== null) {
                        resolve(code);
                    }
                } catch (error) {
                    reject(error);
                }
            };
            const removed = (tabId) => {
                if (tabId === tab.id) {
                    reject(new Error('The Docket tab was closed before you allowed the connection.'));
                }
            };
            const timer = setTimeout(() => reject(new Error('The connection timed out. Try again.')), CONNECT_TIMEOUT_MS);

            stop = () => {
                clearTimeout(timer);
                extensionApi.tabs.onUpdated.removeListener(updated);
                extensionApi.tabs.onRemoved.removeListener(removed);
            };
            extensionApi.tabs.onUpdated.addListener(updated);
            extensionApi.tabs.onRemoved.addListener(removed);
        });
    } finally {
        stop?.();
        await callApi(extensionApi.tabs, 'remove', tab.id).catch(() => {});
    }
}

// Gives back access to a site that did not end up connected.
async function release(docketUrl) {
    const stored = await callApi(extensionApi.storage.local, 'get', ['docketUrl']);
    const pattern = permissionPattern(docketUrl);

    if (!stored.docketUrl || permissionPattern(stored.docketUrl) !== pattern) {
        await callApi(extensionApi.permissions, 'remove', { origins: [pattern] }).catch(() => {});
    }
}

async function connect() {
    const docketUrl = await prepare();

    try {
        await authorise(docketUrl);
    } catch (error) {
        await release(docketUrl);
        throw error;
    }
}

async function authorise(docketUrl) {
    const verifier = randomToken();
    const state = randomToken();

    showStatus('Waiting for you to allow the connection in Docket…');

    const code = await approvalCode(docketUrl, state, await challengeFor(verifier));
    const { ok, data } = await fetchJsonWithTimeout(`${docketUrl}/api/extensions/token`, {
        method: 'POST',
        redirect: 'error',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ code, code_verifier: verifier, redirect_uri: redirectUri(docketUrl) }),
    });

    if (!ok || typeof data.token !== 'string') {
        throw new Error(data.message ?? 'Docket did not accept the connection. Try again.');
    }

    await store(docketUrl, data.token, true);
    tokenInput.value = '';
    showStatus('Connected. Click the toolbar button on a page to save it to Docket.');
}

async function saveToken() {
    const token = tokenInput.value.trim();

    if (!token) {
        throw new Error('Enter an API token.');
    }

    await store(await prepare(), token, false);
    showStatus('Settings saved. Click the toolbar button on a page to save it to Docket.');
}

async function run(action) {
    showStatus('');

    try {
        await action();
    } catch (error) {
        showStatus(error.message, true);
    }
}

form.addEventListener('submit', (event) => {
    event.preventDefault();

    return run(connect);
});

saveTokenButton.addEventListener('click', () => run(saveToken));

clearButton.addEventListener('click', async () => {
    const stored = await callApi(extensionApi.storage.local, 'get', ['docketUrl', 'token', 'connected']);
    // Before the site permission goes.
    const revoked = await revoke(stored);

    if (stored.docketUrl) {
        await callApi(extensionApi.permissions, 'remove', { origins: [permissionPattern(stored.docketUrl)] }).catch(() => {});
    }

    await callApi(extensionApi.storage.local, 'remove', ['docketUrl', 'token', 'consentAccepted', 'connected']);
    docketUrlInput.value = '';
    tokenInput.value = '';
    consentInput.checked = false;
    clearButton.disabled = true;

    if (!revoked) {
        showStatus('Removed from this browser, but Docket could not be reached. Disconnect it in Docket under Settings → Security.', true);
    } else {
        showStatus(stored.connected ? 'Disconnected.' : 'Disconnected. Revoke the API token in Docket if you no longer need it.');
    }
});

loadSettings().catch(() => showStatus('Could not load add-on settings.', true));
