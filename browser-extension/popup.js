import { apiEndpoint, fetchJsonWithTimeout, isSupportedPageUrl, itemPageUrl, normaliseDocketUrl, noteResultMessage, permissionPattern, SaveTimeoutError, saveResultMessage } from './logic.js';

const isFirefox = typeof globalThis.browser?.runtime?.getBrowserInfo === 'function';
const extensionApi = isFirefox ? globalThis.browser : globalThis.chrome ?? globalThis.browser;
const statusElement = document.querySelector('#status');
const settingsButton = document.querySelector('#settings');
const openDocketButton = document.querySelector('#open-docket');
const noteArea = document.querySelector('#note-area');
const noteInput = document.querySelector('#note');
const saveNoteButton = document.querySelector('#save-note');
const UNREACHABLE_MESSAGE = 'Could not reach Docket. Check the site URL, connection and browser site permission.';
// Set once the page is saved: posts the same link again with a note.
let sendNote;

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

openDocketButton.addEventListener('click', () => {
    if (openDocketButton.dataset.url) {
        callApi(extensionApi.tabs, 'create', { url: openDocketButton.dataset.url });
    }
});

function postLink(docketUrl, token, link) {
    return fetchJsonWithTimeout(apiEndpoint(docketUrl), {
        method: 'POST',
        redirect: 'error',
        headers: {
            Accept: 'application/json',
            Authorization: `Bearer ${token}`,
            'Content-Type': 'application/json',
        },
        body: JSON.stringify(link),
    });
}

async function saveNote() {
    const note = noteInput.value;

    if (!note.trim() || !sendNote) {
        return;
    }

    saveNoteButton.disabled = true;
    noteInput.readOnly = true;
    showStatus('Saving your note…');

    try {
        const { status, ok, data } = await sendNote(note);
        const saved = ok && data.notes === true;

        if (saved) {
            noteInput.value = '';
        }

        showStatus(noteResultMessage(status, ok, data), !saved);
    } catch (error) {
        showStatus(error instanceof SaveTimeoutError ? error.message : UNREACHABLE_MESSAGE, true);
    } finally {
        saveNoteButton.disabled = false;
        noteInput.readOnly = false;
    }
}

saveNoteButton.addEventListener('click', saveNote);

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

    const link = {
        url: tab.url,
        ...(typeof tab.title === 'string' && tab.title.trim() ? { title: tab.title.trim().slice(0, 1000) } : {}),
    };

    try {
        const { status, ok, data } = await postLink(docketUrl, stored.token, link);

        const message = saveResultMessage(status, data.created === true);
        showStatus(message, !ok);

        const itemUrl = ok ? itemPageUrl(docketUrl, data.data?.id) : null;

        if (itemUrl) {
            openDocketButton.dataset.url = itemUrl;
            openDocketButton.classList.remove('hidden');
        }

        if (ok && data.notes === true) {
            sendNote = (note) => postLink(docketUrl, stored.token, { ...link, note });
            noteArea.classList.remove('hidden');
        }
    } catch (error) {
        if (error instanceof SaveTimeoutError) {
            showStatus(error.message, true);
            return;
        }

        showStatus(UNREACHABLE_MESSAGE, true);
    }
}

saveCurrentPage().catch(() => showStatus('Could not save this page. Check the add-on settings and try again.', true));
