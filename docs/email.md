---
title: Email
description: Set up outgoing email so Docket can send password resets, backup alerts, reminders and books for Kindle.
section: Connections
order: 6
---

Docket sends email for password resets, backup failure alerts, the daily email of [reminders](/docs/reminders/) and [digest](/docs/digest/) links, and [Send to Kindle](/docs/kindle-and-epub/). A fresh install only writes messages to a log file, so nothing is delivered until you choose how to send. You do not need to edit `.env`. Hosted Docket has no **Email** tab.

## Choose how to send

Open **Admin settings → Email**. Each way of sending is a card: open one, fill in its fields and connect it. One is in use at a time, and **Not set up** means nothing is sent. The cards are in two groups:

- **SMTP** works with almost any email service or host, using the server, username and password that service gives you. Pick this unless you have a reason not to. **Server mail** sits here too.
- **API key** is for services with their own connection. Pick one if your host blocks SMTP.

| Card | What it needs | Use when |
| --- | --- | --- |
| **SMTP** | Details from your host or email service | It works with any provider. |
| **Server mail** | Only a From address | You want something working at once. It often lands in spam. |
| **Amazon SES** | Region, access key ID and secret access key | You send from AWS. |
| **Brevo**, **Postmark**, **Resend** | An API key or server token | Your host blocks SMTP. |
| **Mailgun** | Sending domain, region and account API key | Your host blocks SMTP. |
| **Cloudflare** | Account ID and API token | Your domain is on Cloudflare. |

Amazon SES, Brevo, Cloudflare, Mailgun, Postmark and Resend are in beta and have not been tested with real accounts: please [report problems](https://github.com/WebberZone/TheDocket/issues). Brevo, Mailgun, Postmark and Resend keys are checked before they are stored. The other cards show **Needs attention** until a test email is accepted.

**Server mail** hands messages to the mail program installed on your server (`sendmail`). The card is missing where there is none, which is common on containers and minimal VPS images. Messages sent this way usually fail SPF and DKIM checks, so use a provider for anything you care about, such as password resets.

![The Email settings tab with the ways of sending](images/email-settings.png)

For any card, confirm your password if asked, fill in the fields, choose **Connect**, then send a test.

## Set up SMTP

1. Get SMTP details from an email provider (see the next section).
2. Open **Admin settings → Email** and open the **SMTP** card. Under **Your service**, choose yours: the link fills in the host, port and encryption (and the username, where it is always the same) and says what to sign in with.
3. Enter the username and password.
4. Enter a **From address** your provider allows you to send from, and optionally a **From name**.
5. Choose **Connect**.
6. Under **Send a test email**, check the address and send. Docket reports success or the error the mail server returned.

## Where to find your SMTP details

Every provider calls these something slightly different. Look for "SMTP", "SMTP relay" or "SMTP credentials" in its dashboard. These are the usual values; use the provider's own page for anything that differs.

| Provider | Host | Port | Encryption | Where to get the login and password |
| --- | --- | --- | --- | --- |
| [Brevo](https://developers.brevo.com/docs/smtp-integration) | `smtp-relay.brevo.com` | 587 | TLS | [SMTP and API settings](https://app.brevo.com/settings/keys/smtp), **SMTP** tab. Create an SMTP key, not an API key, for the password. |
| [Mailgun](https://documentation.mailgun.com/docs/mailgun/user-manual/sending-messages/send-smtp) | `smtp.mailgun.org` (`smtp.eu.mailgun.org` for EU accounts) | 587 | TLS | **Sending → Domain Settings**, your domain, **SMTP Credentials**. |
| [Postmark](https://postmarkapp.com/developer/user-guide/send-email-with-smtp) | `smtp.postmarkapp.com` | 587 | TLS | Your server, its message stream, **Settings**. Use the server API token as both username and password. |
| [Amazon SES](https://docs.aws.amazon.com/ses/latest/dg/send-email-smtp.html) | `email-smtp.<region>.amazonaws.com` | 587 | TLS | SES console → SMTP settings → Create SMTP credentials. The username and password are not your AWS login. |
| [Gmail](https://support.google.com/accounts/answer/185833) | `smtp.gmail.com` | 587 | TLS | Turn on 2-Step Verification, then create an [app password](https://myaccount.google.com/apppasswords). Work and school accounts may not offer one. |
| [Zoho Mail](https://www.zoho.com/mail/help/zoho-smtp.html) | `smtp.zoho.com` (paid organization accounts: `smtppro.zoho.com`; other data centers differ) | 587 | TLS | Your full Zoho address. With two-factor authentication, an app password. Your account shows the exact server. |
| [Zoho CPaaS (formerly ZeptoMail)](https://www.zoho.com/cpaas/help/smtp-home.html) | `smtp.zeptomail.com` | 587 | TLS | The username is `emailapikey`; the password is the token from its dashboard. |
| [Fastmail](https://www.fastmail.com/help/articles/360058752854) | `smtp.fastmail.com` | 587 | TLS | **Settings → Privacy & Security → Manage app passwords and access → New app password**. |

Use port 465 with **SSL** if your provider only offers implicit TLS. Choose **None** only for a trusted local mail relay.

Your hosting company's own mail server also works. Use the SMTP details from your host's email section.

## Set up a provider with its API

In each case, verify your sending domain or address with the provider first.

### Amazon SES

1. In the AWS console, create an access key for an IAM user that may send with SES: choose your user name, **Security credentials**, then **Create access key**. [AWS explains access keys](https://docs.aws.amazon.com/IAM/latest/UserGuide/access-key-self-managed.html).
2. In Docket, open the **Amazon SES** card. Enter the **Region** (such as `eu-west-1`), **Access key ID** and **Secret access key**.

### Brevo

1. In your Brevo account, create an API key in the SMTP and API settings.
2. Paste it into **API key** on the **Brevo** card.

### Cloudflare

1. In Cloudflare, go to **Compute → Email Service → Email Sending** and choose **Onboard Domain**.
2. [Create an API token](https://developers.cloudflare.com/fundamentals/api/get-started/create-token/) with the **Email Sending: Edit** permission.
3. On the **Cloudflare** card enter the **Account ID** ([where to find it](https://developers.cloudflare.com/fundamentals/account/find-account-and-zone-ids/)) and the **API token**.

[Cloudflare explains sending](https://developers.cloudflare.com/email-service/get-started/send-emails/).

### Mailgun

1. In Mailgun, open **Account Settings**, then **API keys**, and choose **Create key**. Use an account key: a domain sending key cannot be checked.
2. On the **Mailgun** card enter the **Sending domain**, **Region** and **API key**.

[Mailgun explains its keys](https://documentation.mailgun.com/docs/mailgun/user-manual/api-key-mgmt/rbac-mgmt).

### Postmark

1. In Postmark, open your server, then **API Tokens**.
2. Paste the server token into **Server token** on the **Postmark** card.

[Postmark explains its tokens](https://postmarkapp.com/support/article/1008-what-are-the-account-and-server-api-tokens).

### Resend

1. In Resend, open **API keys** and choose **Create API Key**. **Sending access** is enough.
2. Paste it into **API key** on the **Resend** card.

[Resend explains API keys](https://resend.com/docs/create-an-api-key).

## From address and your sending domain

The From address must belong to a domain or address your provider has verified. Add the SPF and DKIM records the provider shows you to your domain's DNS, and use a From address on that domain. Without them, providers reject the message or it lands in spam. Free Gmail and Fastmail addresses can only send as themselves.

## Security

Passwords, keys and tokens are encrypted in the database with the installation's `APP_KEY` and are never shown again. Leave the field blank to keep the stored one. **Disconnect** removes the saved email settings. Keep a secure copy of `APP_KEY`: without it, a stored secret cannot be decrypted.

## Environment settings

Servers that already use `MAIL_*` values in `.env` keep working until you connect a card, which then takes priority. **Disconnect** returns to the `.env` values.

## If the test email fails

- A sign-in error: check the username and password. Many providers need an app password or SMTP key, not your normal login.
- A timeout: check the port and encryption pair (587 with TLS, 465 with SSL). Some hosts block outgoing SMTP ports. Ask your host, or try port 2525 if your provider offers it.
- A refused sender: the From address is not verified with your provider.
- The test is sent but does not arrive: check your spam folder, then your provider's sending log.
