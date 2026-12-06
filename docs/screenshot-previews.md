---
title: Screenshot previews
description: Set up optional page screenshots with Cloudflare Browser Run.
order: 11
---

Docket can use Cloudflare Browser Run to make a screenshot preview of a saved page. This is optional and off by default. You do not install Chromium, Docker or any extra software on the Docket server.

When enabled, Docket sends the saved page URL to Cloudflare and receives a JPEG screenshot. It disables Cloudflare's short-lived URL cache for these requests. It validates the image and stores it on Docket's private storage disk. Screenshots are served only to a signed-in user. Docket does not send its login cookies, saved article text or Cloudflare token to the page being captured.

Cloudflare processes the screenshot request using your Cloudflare account. Browser Run usage and any applicable limits or charges are controlled by Cloudflare; check your account's current plan and usage before enabling it.

## Configure Cloudflare

1. In Cloudflare, create an API token scoped to the account that will capture pages. Give it **Browser Run – Edit** permission only.
2. Copy the account ID from the Cloudflare dashboard.
3. In Docket, open **Settings → Screenshot previews**. Paste the account ID and token, then save. Docket encrypts the token in its database using Laravel encryption and the installation's `APP_KEY`. It never displays the saved token again.
4. Turn on **Capture browser screenshot previews** and save.

Keep the Docket `APP_KEY` private and include it in encrypted backups. Docket needs the same key to decrypt the Cloudflare token after a restore. If you change or lose the key, enter a new Cloudflare token in Settings.

## Capture and refresh

Docket requests a screenshot after a successful article fetch. It runs as a separate queue job, so a screenshot failure does not change the article-fetch result. On a saved link, choose **Capture screenshot preview** to request one manually. Docket limits repeat requests for the same link and keeps the previous preview until a new image has been checked and stored.

The preview shows a 1280 × 1600 viewport, not a full-page archive. Docket stores a JPEG of at most 5 MB. Some sites block automated browsers, require sign-in or do not finish loading; Docket then keeps the existing screenshot, featured image or placeholder.

## Privacy and troubleshooting

- The saved page URL is disclosed to Cloudflare when a screenshot is requested. The page itself does not receive Docket credentials or saved content.
- Check the **Screenshot provider** status in **Settings**. Both the account ID and API token must be present before captures can run.
- If the Cloudflare request fails, check that the token has **Browser Run – Edit** permission for the configured account and review Browser Run usage in Cloudflare.
- If captures stay pending, check **Settings → Background tasks** and make sure the scheduler or queue worker is running.
- Turn screenshots off to stop new captures. Existing screenshots remain private. To remove saved screenshots, delete them from the private `storage/app/items/` directory after making a backup.
