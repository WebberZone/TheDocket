export function normaliseDocketUrl(value) {
    let docketUrl;

    try {
        docketUrl = new URL(value.trim());
    } catch {
        throw new Error('Enter the base URL of your Docket site.');
    }

    if (!['https:', 'http:'].includes(docketUrl.protocol)) {
        throw new Error('The Docket site URL must use HTTPS.');
    }

    const localHosts = new Set(['localhost', '127.0.0.1']);

    if (docketUrl.protocol === 'http:' && !localHosts.has(docketUrl.hostname.toLowerCase())) {
        throw new Error('Use HTTPS for your Docket site. HTTP is allowed only on localhost.');
    }

    if (docketUrl.username || docketUrl.password || docketUrl.search || docketUrl.hash) {
        throw new Error('The Docket site URL must not contain credentials, a query string, or a fragment.');
    }

    const path = docketUrl.pathname.replace(/\/+$/, '');

    if (path.endsWith('/api/items')) {
        throw new Error('Enter your Docket site URL, not its /api/items endpoint.');
    }

    docketUrl.pathname = path || '/';

    return docketUrl.href.replace(/\/$/, '');
}

export function apiEndpoint(value) {
    const docketUrl = new URL(normaliseDocketUrl(value));
    const path = docketUrl.pathname.replace(/\/+$/, '');

    docketUrl.pathname = `${path}/api/items`;

    return docketUrl.href;
}

export function itemPageUrl(value, id) {
    return Number.isSafeInteger(id) && id > 0 ? `${normaliseDocketUrl(value)}/items/${id}` : null;
}

export function permissionPattern(value) {
    const endpoint = new URL(value);

    return `${endpoint.protocol}//${endpoint.hostname}/*`;
}

export function isSupportedPageUrl(value) {
    try {
        const page = new URL(value);

        return ['http:', 'https:'].includes(page.protocol);
    } catch {
        return false;
    }
}

// How long the popup waits for Docket before giving up.
export const SAVE_TIMEOUT_MS = 15000;

export const TIMEOUT_MESSAGE = 'Docket did not respond in time. Check that your site is up, then try again.';

export class SaveTimeoutError extends Error {
    constructor() {
        super(TIMEOUT_MESSAGE);
        this.name = 'SaveTimeoutError';
    }
}

// fetch() with one deadline for the whole exchange: the response and its
// JSON body. Aborts the request and rejects with SaveTimeoutError if both
// have not arrived within timeoutMs. A body that is not JSON reads as {}.
export async function fetchJsonWithTimeout(url, options = {}, timeoutMs = SAVE_TIMEOUT_MS, fetchImpl = globalThis.fetch) {
    const controller = new AbortController();
    let timer;
    const deadline = new Promise((resolve, reject) => {
        timer = setTimeout(() => {
            controller.abort();
            reject(new SaveTimeoutError());
        }, timeoutMs);
    });

    // A stalled body does not always notice the abort, so the read races
    // the deadline as well.
    const exchange = (async () => {
        const response = await fetchImpl(url, { ...options, signal: controller.signal });
        let data = {};

        try {
            data = await response.json();
        } catch (error) {
            if (controller.signal.aborted) {
                throw error;
            }
        }

        return { status: response.status, ok: response.ok, data: data ?? {} };
    })();

    try {
        return await Promise.race([exchange, deadline]);
    } catch (error) {
        if (controller.signal.aborted) {
            throw new SaveTimeoutError();
        }

        throw error;
    } finally {
        clearTimeout(timer);
        exchange.catch(() => {});
    }
}

// A note counts as saved only when Docket still says it takes notes.
export function noteResultMessage(status, ok, data) {
    if (ok) {
        return data.notes === true ? 'Note saved.' : 'Docket is no longer taking notes, so your note was not saved.';
    }

    if (status === 422) {
        return data.errors?.note?.[0] ?? 'Docket could not save this note. It may be too long.';
    }

    return saveResultMessage(status, false);
}

export function saveResultMessage(status, created) {
    if (status === 401 || status === 403) {
        return 'Docket rejected this token. Connect again in the add-on settings.';
    }

    if (status === 422) {
        return 'Docket could not save this page. Try saving a regular web page.';
    }

    if (status === 429) {
        return 'Docket is receiving requests too quickly. Try again in a minute.';
    }

    if (status < 200 || status >= 300) {
        return `Docket returned an error (${status}). Check your site and try again.`;
    }

    return created
        ? 'Link saved to Docket. Extraction will run in the background.'
        : 'This link is already saved in Docket.';
}
