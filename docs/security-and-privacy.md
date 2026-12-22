---
title: Security and privacy
description: Understand what Docket stores, how it fetches hostile links, and how to protect a self-hosted installation.
order: 7
---

Docket is designed for self-hosting. Saved URLs and article content stay in your installation's database and private storage. Docket does not make telemetry calls.

## Protect the installation

- Use HTTPS and keep PHP, the operating system and Docket updated.
- Behind Cloudflare's proxy, tick **Docket is behind Cloudflare** in **Settings**. The installer offers the same tick box, ticked for you when it is reached through Cloudflare, and Settings points it out if Docket notices Cloudflare later. Behind another reverse proxy, set `DOCKET_TRUSTED_PROXIES` in `.env` (`*` when only the proxy can reach the server, or a list of IPs and CIDR ranges). Without either, every visitor appears to come from the proxy's address, so login throttling is shared by everyone and HTTPS at the proxy looks like plain HTTP.
- Keep the document root pointed at `public/`; never expose the app root, `.env`, SQLite database or `storage/` over the web.
- Use a strong owner password and keep API and web-cron tokens private.
- Restrict filesystem write permissions to the app's required directories.
- Keep off-site backups and periodically test restoring them.

## Fetching saved URLs

Saved links are untrusted input. Docket resolves and checks destination addresses, blocks private and reserved networks, pins the validated address during the request, limits redirects and response size, and accepts only supported web protocols. Article HTML is sanitised before storage and served under a restrictive Content Security Policy.

These measures reduce risk but do not replace securing the server and network where Docket runs. Do not expose private services to a machine that fetches arbitrary public web pages.

## Account model

Each installation currently has one owner account. The installer is disabled after the first account is created. Docket does not provide public registration or multi-user sharing in this release.

## Authenticator app setup and recovery

In **Settings → Security**, enable two-factor authentication and scan the QR code with an authenticator app or enter the setup key manually. Confirm setup with the six-digit code from your app. Save all eight recovery codes somewhere private when they appear. Docket shows them only once.

At your next sign-in, enter your password and then the current code from your app. If the app is unavailable, use a recovery code instead. Each recovery code works once. If you regenerate them, the previous codes stop working. Changing these settings requires recent password confirmation. If prompted, confirm your password and repeat the action.

If you lose your authenticator and all recovery codes, the instance owner can restore access from the server with `php artisan docket:reset-two-factor`. The command asks for confirmation, clears the authenticator and recovery codes, and leaves the account and its data intact. Sign in with the owner password, then set two-factor authentication up again in Settings → Security. There is no public recovery bypass.

Two-factor authentication applies to password sign-ins. Password reset changes the password but does not disable the authenticator requirement.

## Devices and sessions

**Settings → Security → Devices & sessions** lists the browsers signed in to Docket, with their browser, system, network address and when they were last active, and the extensions you have connected. End or disconnect one, tick several and choose **End selected**, or choose **Sign out everywhere**, which also signs out the browser you are using and disconnects every extension. API tokens you created yourself are listed separately and are not revoked. Changing or resetting your password does not disconnect extensions, so disconnect any you do not recognise here.

Ending a website session also turns off **Remember me** in every browser, so none can sign itself back in. Other sessions stay signed in until they expire. Website sessions can be listed only with `SESSION_DRIVER=database`, the default. Offline copies already saved on a device stay there until that browser next reaches Docket or you clear its site data.

## Passkeys

A passkey lets you sign in with your fingerprint, face, device PIN or a security key. In **Settings → Security**, confirm your password, give the passkey a name and choose **Add passkey**. You can add several, for example one for each device. On the login page, choose **Sign in with a passkey**.

A passkey is a sign-in method of its own: it needs your device and its unlock, so Docket does not also ask for an authenticator code. A password sign-in still asks for the code when two-factor authentication is on.

Your password keeps working. If you lose a device, sign in with your password (and authenticator or recovery code) and remove its passkey in **Settings → Security**. Changing or resetting your password does not remove passkeys, so remove any you do not recognise there too.

Passkeys need HTTPS at a domain name, or `localhost`. An IP address will not work. Docket takes the domain from `APP_URL`, not from the request, so behind a reverse proxy set `APP_URL` to the public address you open in the browser. Passkeys belong to that domain: if you change it, sign in with your password and add them again.
