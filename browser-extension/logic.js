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

export function saveResultMessage(status, created) {
    if (status === 401 || status === 403) {
        return 'Docket rejected this token. Check it in the add-on settings or create a new token.';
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

    return created ? 'Saved to Docket.' : 'This page is already in Docket.';
}
