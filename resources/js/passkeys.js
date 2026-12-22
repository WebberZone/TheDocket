// Passkey sign-in and registration. Binary WebAuthn fields travel as
// base64url, converted here so no newer browser helper or package is needed.

export function toBytes(value) {
    const binary = atob(value.replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(binary, (char) => char.charCodeAt(0));
}

export function toText(buffer) {
    const binary = Array.from(new Uint8Array(buffer), (byte) => String.fromCharCode(byte)).join('');
    return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

const withBytes = (list) => (list || []).map((item) => ({ ...item, id: toBytes(item.id) }));

export function creationOptions(options) {
    return {
        ...options,
        challenge: toBytes(options.challenge),
        user: { ...options.user, id: toBytes(options.user.id) },
        excludeCredentials: withBytes(options.excludeCredentials),
    };
}

export function requestOptions(options) {
    return { ...options, challenge: toBytes(options.challenge), allowCredentials: withBytes(options.allowCredentials) };
}

export function credentialJson(credential) {
    const response = {};

    for (const key of ['clientDataJSON', 'attestationObject', 'authenticatorData', 'signature', 'userHandle']) {
        if (credential.response[key]) {
            response[key] = toText(credential.response[key]);
        }
    }

    if (credential.response.getTransports) {
        response.transports = credential.response.getTransports();
    }

    return { id: credential.id, rawId: toText(credential.rawId), type: credential.type, response };
}

function failure(error) {
    if (error.name === 'NotAllowedError' || error.name === 'AbortError') {
        return 'The passkey request was cancelled or timed out.';
    }

    if (error.name === 'InvalidStateError') {
        return 'This device already has a passkey for Docket.';
    }

    return error.message || 'The passkey could not be used.';
}

export function initPasskeys(root, win) {
    const signIn = root.querySelector('[data-passkey-login]');
    const register = root.querySelector('[data-passkey-register]');

    if (!signIn && !register) {
        return;
    }

    const status = root.querySelector('[data-passkey-status]');
    const supported = Boolean(win.PublicKeyCredential && win.navigator.credentials);
    const say = (message) => {
        status.textContent = message;
    };

    async function call(url, body) {
        const headers = { Accept: 'application/json' };

        if (body) {
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-TOKEN'] = root.querySelector('meta[name="csrf-token"]').content;
        }

        const response = await win.fetch(url, {
            method: body ? 'POST' : 'GET',
            headers,
            body: body ? JSON.stringify(body) : undefined,
            credentials: 'same-origin',
        });

        // The password confirmation has expired.
        if (response.status === 423) {
            win.location.assign(register.dataset.confirmUrl);
            return null;
        }

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new Error(response.status === 429 ? 'Too many attempts. Wait a minute and try again.' : data.message);
        }

        return data;
    }

    async function run(button, ceremony) {
        button.disabled = true;
        say('');

        try {
            await ceremony();
        } catch (error) {
            say(failure(error));
        }

        button.disabled = false;
    }

    if (!supported) {
        (signIn || register).hidden = true;
        say('This browser does not support passkeys.');
        return;
    }

    signIn?.addEventListener('click', () => run(signIn, async () => {
        const { options } = await call(signIn.dataset.optionsUrl);
        const credential = await win.navigator.credentials.get({ publicKey: requestOptions(options) });
        const remember = root.querySelector('input[name="remember"]')?.checked === true;
        const result = await call(signIn.dataset.url, { credential: credentialJson(credential), remember });
        win.location.assign(result.redirect);
    }));

    register?.addEventListener('submit', (event) => {
        event.preventDefault();

        run(register.querySelector('button'), async () => {
            const data = await call(register.dataset.optionsUrl);

            if (!data) {
                return;
            }

            const credential = await win.navigator.credentials.create({ publicKey: creationOptions(data.options) });
            const name = register.querySelector('input[name="name"]').value;

            if (await call(register.action, { name, credential: credentialJson(credential) })) {
                win.location.reload();
            }
        });
    });
}
