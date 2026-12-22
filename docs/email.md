---
title: Email and SMTP
description: Set up outgoing email in Settings so Docket can send password resets and backup alerts, through SMTP or a provider's API, with pointers for Brevo, Mailgun, Postmark, Amazon SES, Gmail and Fastmail.
order: 9
---

Docket sends email for password resets and backup failure alerts. A fresh install only writes messages to a log file, so nothing is delivered until you choose how to send. You do not need to edit `.env`.

## Choose how to send

Open **Settings → Email**. Each way of sending is a card: open one, fill in its fields and connect it. One is in use at a time, and **Not set up** means nothing is sent.

| Card | What it needs | Use when |
| --- | --- | --- |
| **SMTP** | Details from your host or email service | It works with any provider. |
| **Server mail** | Only a From address | You want something working at once. It often lands in spam. |
| **Amazon SES** | Region, access key ID and secret access key | You send from AWS. |
| **Brevo**, **Postmark**, **Resend** | An API key or server token | Your host blocks SMTP. |
| **Mailgun** | Sending domain, region and account API key | Your host blocks SMTP. |
| **Cloudflare** | Account ID and API token | Your domain is on Cloudflare. |

Amazon SES, Brevo, Cloudflare, Mailgun, Postmark and Resend are in beta. Brevo, Mailgun, Postmark and Resend keys are checked before they are stored. The other cards show **Needs attention** until a test email is accepted.

**Server mail** hands messages to the mail program installed on your server (`sendmail`). The card is missing where there is none, which is common on containers and minimal VPS images. Messages sent this way usually fail SPF and DKIM checks, so use a provider for anything you care about, such as password resets.

## Set up SMTP

1. Get SMTP details from an email provider (see the next section).
2. Open **Settings → Email** and open the **SMTP** card. A **Fill in for** link enters the host, port and encryption for common providers.
3. Enter the username and password.
4. Enter a **From address** your provider allows you to send from, and optionally a **From name**.
5. Choose **Connect**.
6. Under **Send a test email**, check the address and send. Docket reports success or the error the mail server returned.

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

Passwords, keys and tokens are encrypted in the database with the installation's `APP_KEY` and are never shown again. Leave the field blank to keep the stored one. **Disconnect** removes the saved email settings. Keep a secure copy of `APP_KEY`: without it, a stored secret cannot be decrypted.

## Environment settings

Servers that already use `MAIL_*` values in `.env` keep working until you connect a card, which then takes priority. **Disconnect** returns to the `.env` values.

## If the test email fails

- **Authentication failed**: check the username and password. Many providers need an app password or SMTP key, not your normal login.
- **Connection timed out**: check the port and encryption pair (587 with TLS, 465 with SSL). Some hosts block outgoing SMTP ports. Ask your host, or try port 2525 if your provider offers it.
- **Sender not allowed**: the From address is not verified with your provider.
- **Sent but not received**: check your spam folder, then your provider's sending log.
