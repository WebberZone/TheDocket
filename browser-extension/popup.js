import { apiEndpoint, fetchWithTimeout, isSupportedPageUrl, normaliseDocketUrl, permissionPattern, SaveTimeoutError, saveResultMessage } from './logic.js';

const isFirefox = typeof globalThis.browser?.runtime?.getBrowserInfo === 'function';
const extensionApi = isFirefox ? globalThis.browser : globalThis.chrome ?? globalThis.browser;
const statusElement = document.querySelector('#status');
const settingsButton = document.querySelector('#settings');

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

function showSettingsButton() {
    settingsButton.classList.remove('hidden');
}

settingsButton.addEventListener('click', () => {
    callApi(extensionApi.runtime, 'openOptionsPage');
});

async function saveCurrentPage() {
    const stored = await callApi(extensionApi.storage.local, 'get', ['docketUrl', 'token', 'consentAccepted']);

    if (!stored.docketUrl || !stored.token || stored.consentAccepted !== true) {
        showStatus('Connect this add-on to your Docket site first.');
        showSettingsButton();
        return;
    }

    const tabs = await callApi(extensionApi.tabs, 'query', { active: true, currentWindow: true });
    const tab = tabs[0];

    if (!tab || !isSupportedPageUrl(tab.url)) {
        showStatus('This browser page cannot be saved. Open a regular HTTP or HTTPS page and try again.', true);
        return;
    }

    const docketUrl = normaliseDocketUrl(stored.docketUrl);
    const permitted = await callApi(extensionApi.permissions, 'contains', { origins: [permissionPattern(docketUrl)] });

    if (!permitted) {
        showStatus('Site access was removed. Reconnect the add-on in its settings.', true);
        showSettingsButton();
        return;
    }

    try {
        const response = await fetchWithTimeout(apiEndpoint(docketUrl), {
            method: 'POST',
            redirect: 'error',
            headers: {
                Accept: 'application/json',
                Authorization: `Bearer ${stored.token}`,
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                url: tab.url,
                ...(typeof tab.title === 'string' && tab.title.trim() ? { title: tab.title.trim().slice(0, 1000) } : {}),
            }),
        });

        let data = {};

        try {
            data = await response.json();
        } catch {
            data = {};
        }

        const message = saveResultMessage(response.status, data.created === true);
        showStatus(message, !response.ok);
    } catch (error) {
        if (error instanceof SaveTimeoutError) {
            showStatus(error.message, true);
            return;
        }

        showStatus('Could not reach Docket. Check the site URL, connection and browser site permission.', true);
    }
}

saveCurrentPage().catch(() => showStatus('Could not save this page. Check the add-on settings and try again.', true));
