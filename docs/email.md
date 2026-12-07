---
title: Email and SMTP
description: Set up outgoing email in Settings so Docket can send password resets and backup alerts, with step-by-step pointers for Brevo, Mailgun, Postmark, Amazon SES, Gmail and Fastmail.
order: 9
---

Docket sends email for password resets and backup failure alerts. A fresh install only writes messages to a log file, so nothing is delivered until you choose how to send. You do not need to edit `.env`.

## Choose how to send

Open **Settings → Email** and pick one of the options under **Send email using**.

| Option | Setup | Delivery | Use when |
| --- | --- | --- | --- |
| **SMTP** | Details from an email provider | Reliable | You want mail to arrive in the inbox. Recommended. |
| **Server mail** | None, only a From address | Often lands in spam | You want something working immediately on a host that has its own mail program. |
| **Log only** | None | Nothing is sent | You do not need email. |

**Server mail** hands messages to the mail program installed on your server (`sendmail`). Docket checks for it, and the option shows as "not available on this server" when it is missing. This is common on containers, minimal VPS images and some shared hosts, and you cannot choose it there. Messages sent this way come from your server's own address, so they usually fail SPF and DKIM checks and are often filtered as spam or rejected. Use SMTP for anything you care about, such as password resets.

## Set up SMTP

1. Get SMTP details from an email provider (see the next section).
2. Open **Settings → Email** and choose **SMTP**.
3. Enter the host, port, encryption, username and password.
4. Enter a **From address** your provider allows you to send from, and optionally a **From name**.
5. Choose **Save email settings**.
6. Choose **Send a test email**. Docket sends a message to your account address and reports success or the error the mail server returned.

Test results use the saved settings, so save before testing.

## Where to find your SMTP details

Every provider calls these something slightly different. Look for "SMTP", "SMTP relay" or "SMTP credentials" in its dashboard. These are the usual values; use the provider's own page for anything that differs.

| Provider | Host | Port | Encryption | Where to get the login and password |
| --- | --- | --- | --- | --- |
| [Brevo](https://developers.brevo.com/docs/smtp-integration) | `smtp-relay.brevo.com` | 587 | TLS | Brevo dashboard → SMTP & API → SMTP. The login is shown there; create an SMTP key and use it as the password. |
| [Mailgun](https://documentation.mailgun.com/docs/mailgun/user-manual/sending-messages/send-smtp) | `smtp.mailgun.org` (`smtp.eu.mailgun.org` for EU accounts) | 587 | TLS | Sending → Domains → your domain → SMTP credentials. Add a new SMTP user such as `docket@your-domain` and set its password. |
| [Postmark](https://postmarkapp.com/developer/user-guide/send-email-with-smtp) | `smtp.postmarkapp.com` | 587 | TLS | Servers → your server → API Tokens. Use the Server API token as both username and password. |
| [Amazon SES](https://docs.aws.amazon.com/ses/latest/dg/send-email-smtp.html) | `email-smtp.<region>.amazonaws.com` | 587 | TLS | SES console → SMTP settings → Create SMTP credentials. The username and password are not your AWS login. |
| [Gmail or Google Workspace](https://support.google.com/accounts/answer/185833) | `smtp.gmail.com` | 587 | TLS | Turn on 2-step verification, then create an app password. Use your address and the app password. |
| [Fastmail](https://www.fastmail.help/hc/en-us/articles/360058752854) | `smtp.fastmail.com` | 587 | TLS | Settings → Privacy & Security → Integrations → New app password with SMTP access. |

Use port 465 with **SSL** if your provider only offers implicit TLS. Choose **None** only for a trusted local mail relay.

Your hosting company's own mail server also works. Use the SMTP details from your host's email section.

## From address and your sending domain

The From address must belong to a domain or address your provider has verified. Add the SPF and DKIM records the provider shows you to your domain's DNS, and use a From address on that domain. Without them, providers reject the message or it lands in spam. Free Gmail and Fastmail addresses can only send as themselves.

## Security

The password is encrypted in the database with the installation's `APP_KEY` and is never shown again after saving. Leave the field blank to keep the saved password, or tick **Remove the saved password**. Keep a secure copy of `APP_KEY`: without it, a saved password cannot be decrypted.

## Environment settings

Servers that already use `MAIL_*` values in `.env` keep working. Once you save email settings in Docket, the saved values take priority. **Remove saved email settings** returns to the `.env` values.

## If the test email fails

- **Authentication failed**: check the username and password. Many providers need an app password or SMTP key, not your normal login.
- **Connection timed out**: check the port and encryption pair (587 with TLS, 465 with SSL). Some hosts block outgoing SMTP ports. Ask your host, or try port 2525 if your provider offers it.
- **Sender not allowed**: the From address is not verified with your provider.
- **Sent but not received**: check your spam folder, then your provider's sending log.
