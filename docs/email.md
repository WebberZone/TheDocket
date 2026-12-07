---
title: Email and SMTP
description: Set up outgoing email in Settings so Docket can send password resets and backup alerts, with host and port hints for common providers.
order: 9
---

Docket sends email for password resets and backup failure alerts. A fresh install only writes messages to a log file, so nothing is delivered until you add an SMTP account. You do not need to edit `.env`.

## Set up SMTP

1. Open **Settings → Email**.
2. Choose **SMTP** under **Send email using**.
3. Enter the host, port, encryption, username and password from your email provider.
4. Enter a **From address** your provider allows you to send from, and optionally a **From name**.
5. Choose **Save email settings**.
6. Choose **Send a test email**. Docket sends a message to your account address and reports success or the error the mail server returned.

Test results use the saved settings, so save before testing.

## Common settings

Check your provider's own SMTP page for the exact values. These are typical:

| Provider | Host | Port | Encryption | Username and password |
| --- | --- | --- | --- | --- |
| Brevo | `smtp-relay.brevo.com` | 587 | TLS | Your SMTP login and an SMTP key |
| Mailgun | `smtp.mailgun.org` (`smtp.eu.mailgun.org` in the EU) | 587 | TLS | An SMTP credential for your sending domain |
| Postmark | `smtp.postmarkapp.com` | 587 | TLS | Server API token as both |
| Amazon SES | `email-smtp.<region>.amazonaws.com` | 587 | TLS | SES SMTP credentials |
| Gmail or Google Workspace | `smtp.gmail.com` | 587 | TLS | Your address and an app password |
| Fastmail | `smtp.fastmail.com` | 587 | TLS | Your address and an app password |

Use port 465 with **SSL** if your provider only offers implicit TLS. Choose **None** only for a trusted local mail relay.

## Sending domain

Providers reject or spam-folder mail from a domain they have not verified. Add the SPF and DKIM records your provider gives you to your domain's DNS, and use a From address on that domain.

## Security

The password is encrypted in the database with the installation's `APP_KEY` and is never shown again after saving. Leave the field blank to keep the saved password, or tick **Remove the saved password**. Keep a secure copy of `APP_KEY`: without it, a saved password cannot be decrypted.

## Environment settings

Servers that already use `MAIL_*` values in `.env` keep working. Once you save email settings in Docket, the saved values take priority. **Remove saved email settings** returns to the `.env` values.
