// "Connect to Docket": an authorisation code with PKCE. Docket only ever
// redirects to its own /extensions/connected page, and puts the code after
// the "#" so it is not sent to the server or written to its logs.

const base64url = (bytes) => btoa(String.fromCharCode(...bytes)).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

export function randomToken() {
    return base64url(crypto.getRandomValues(new Uint8Array(32)));
}

export async function challengeFor(verifier) {
    return base64url(new Uint8Array(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(verifier))));
}

export function redirectUri(docketUrl) {
    return `${docketUrl}/extensions/connected`;
}

export function connectUrl(docketUrl, client, challenge, state) {
    const url = new URL(`${docketUrl}/extensions/connect`);

    url.search = new URLSearchParams({
        client,
        code_challenge: challenge,
        code_challenge_method: 'S256',
        redirect_uri: redirectUri(docketUrl),
        state,
    }).toString();

    return url.href;
}

// The code from the address Docket redirected to, or null for any other address.
export function codeFromUrl(value, docketUrl, state) {
    if (typeof value !== 'string' || !value.startsWith(`${redirectUri(docketUrl)}#`)) {
        return null;
    }

    const answer = new URLSearchParams(value.slice(value.indexOf('#') + 1));

    if (answer.get('state') !== state) {
        return null;
    }

    if (answer.get('error') || !answer.get('code')) {
        throw new Error('The connection was cancelled.');
    }

    return answer.get('code');
}
