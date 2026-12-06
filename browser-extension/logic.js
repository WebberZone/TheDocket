export function normaliseApiEndpoint(value) {
    let endpoint;

    try {
        endpoint = new URL(value.trim());
    } catch {
        throw new Error('Enter the complete API URL shown in Docket Settings.');
    }

    if (!['https:', 'http:'].includes(endpoint.protocol)) {
        throw new Error('The API URL must use HTTPS.');
    }

    const localHosts = new Set(['localhost', '127.0.0.1']);

    if (endpoint.protocol === 'http:' && !localHosts.has(endpoint.hostname.toLowerCase())) {
        throw new Error('Use HTTPS for your Docket site. HTTP is allowed only on localhost.');
    }

    if (endpoint.username || endpoint.password || endpoint.search || endpoint.hash) {
        throw new Error('The API URL must not contain credentials, a query string, or a fragment.');
    }

    const path = endpoint.pathname.replace(/\/+$/, '');

    if (!path.endsWith('/api/items')) {
        throw new Error('The API URL must end in /api/items. Copy it from Docket Settings → API tokens.');
    }

    endpoint.pathname = path;

    return endpoint.href;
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
