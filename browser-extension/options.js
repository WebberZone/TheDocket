import { normaliseApiEndpoint, permissionPattern } from './logic.js';

const isFirefox = typeof globalThis.browser?.runtime?.getBrowserInfo === 'function';
const extensionApi = isFirefox ? globalThis.browser : globalThis.chrome ?? globalThis.browser;
const form = document.querySelector('#settings-form');
const endpointInput = document.querySelector('#endpoint');
const tokenInput = document.querySelector('#token');
const consentInput = document.querySelector('#consent');
const statusElement = document.querySelector('#status');
const clearButton = document.querySelector('#clear');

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

async function loadSettings() {
    const stored = await callApi(extensionApi.storage.local, 'get', ['endpoint', 'token', 'consentAccepted']);

    endpointInput.value = stored.endpoint ?? '';
    tokenInput.value = stored.token ?? '';
    consentInput.checked = stored.consentAccepted === true;
    clearButton.disabled = !stored.endpoint && !stored.token;
}

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    showStatus('');

    let endpoint;

    try {
        endpoint = normaliseApiEndpoint(endpointInput.value);
    } catch (error) {
        showStatus(error.message, true);
        return;
    }

    const token = tokenInput.value.trim();

    if (!token) {
        showStatus('Enter an API token.', true);
        return;
    }

    if (!consentInput.checked) {
        showStatus('Confirm how the add-on uses your page details and token.', true);
        return;
    }

    try {
        const newPattern = permissionPattern(endpoint);
        const granted = await callApi(extensionApi.permissions, 'request', { origins: [newPattern] });

        if (!granted) {
            showStatus('Permission was not granted. The add-on cannot connect to this Docket site.', true);
            return;
        }

        const oldSettings = await callApi(extensionApi.storage.local, 'get', ['endpoint']);
        const oldPattern = oldSettings.endpoint ? permissionPattern(oldSettings.endpoint) : null;

        await callApi(extensionApi.storage.local, 'set', {
            endpoint,
            token,
            consentAccepted: true,
        });

        if (oldPattern && oldPattern !== newPattern) {
            await callApi(extensionApi.permissions, 'remove', { origins: [oldPattern] }).catch(() => {});
        }

        clearButton.disabled = false;
        showStatus('Settings saved. Click the toolbar button on a page to save it to Docket.');
    } catch {
        showStatus('Could not save settings or request site access. Try again.', true);
    }
});

clearButton.addEventListener('click', async () => {
    const stored = await callApi(extensionApi.storage.local, 'get', ['endpoint']);

    if (stored.endpoint) {
        await callApi(extensionApi.permissions, 'remove', { origins: [permissionPattern(stored.endpoint)] }).catch(() => {});
    }

    await callApi(extensionApi.storage.local, 'remove', ['endpoint', 'token', 'consentAccepted']);
    endpointInput.value = '';
    tokenInput.value = '';
    consentInput.checked = false;
    clearButton.disabled = true;
    showStatus('Disconnected. Revoke the API token in Docket if you no longer need it.');
});

loadSettings().catch(() => showStatus('Could not load add-on settings.', true));
