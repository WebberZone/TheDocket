// Passkey buttons on the sign-in and security pages. Laravel's client runs the
// browser prompt and talks to the server, which makes every security decision.
import { Passkeys } from '@laravel/passkeys';

export function initPasskeys(root, win, client = Passkeys) {
    const signIn = root.querySelector('[data-passkey-login]');
    const register = root.querySelector('[data-passkey-register]');

    if (!signIn && !register) {
        return;
    }

    const status = root.querySelector('[data-passkey-status]');

    if (!client.isSupported()) {
        (signIn || register).hidden = true;
        status.textContent = 'This browser does not support passkeys.';
        return;
    }

    async function run(button, ceremony) {
        button.disabled = true;
        status.textContent = '';

        try {
            await ceremony();
        } catch (error) {
            if (error.status === 423) {
                // The password confirmation has expired.
                win.location.assign(register.dataset.confirmUrl);
            } else {
                status.textContent = error.status === 429 ? 'Too many attempts. Wait a minute and try again.' : error.message;
            }
        }

        button.disabled = false;
    }

    signIn?.addEventListener('click', () => run(signIn, async () => {
        const { redirect } = await client.verify({
            remember: () => root.querySelector('input[name="remember"]')?.checked === true,
            routes: { options: signIn.dataset.optionsUrl, submit: signIn.dataset.url },
        });
        win.location.assign(redirect);
    }));

    register?.addEventListener('submit', (event) => {
        event.preventDefault();

        return run(register.querySelector('button'), async () => {
            await client.register({
                name: register.querySelector('input[name="name"]').value,
                routes: { options: register.dataset.optionsUrl, submit: register.action },
            });
            win.location.reload();
        });
    });
}
