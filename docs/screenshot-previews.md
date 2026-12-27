---
title: Screenshot previews
description: Set up optional page screenshots with Cloudflare Browser Run.
section: Saving
order: 9
---

A screenshot preview is a small picture of a saved page, used as its thumbnail and taken by Cloudflare Browser Run. It is not a copy of the page: for that, see [Page copies](/docs/page-copies/). This is optional and off by default. You do not install Chromium, Docker or any extra software on the Docket server.

When enabled, Docket sends the saved page URL to Cloudflare and receives a JPEG screenshot. It disables Cloudflare's short-lived URL cache for these requests. It validates the image and stores it on Docket's private storage disk. Screenshots are served only to a signed-in user. Docket does not send its login cookies, saved article text or Cloudflare token to the page being captured.

Cloudflare processes the screenshot request using your Cloudflare account. Browser Run usage and any applicable limits or charges are controlled by Cloudflare; check your account's current plan and usage before enabling it.

## Set it up

1. In Docket, switch on **Screenshots** under **Settings → Features**. This adds the **Screenshots** tab.
2. In the Cloudflare dashboard, [create a custom API token](https://developers.cloudflare.com/fundamentals/api/get-started/create-token/) with the **Browser Run - Edit** permission only, for the account that will capture pages.
3. [Copy your account ID](https://developers.cloudflare.com/fundamentals/account/find-account-and-zone-ids/). Under **Workers & Pages**, it is in **Account Details**.
4. In Docket, open **Settings → Screenshots**. Enter the **Cloudflare account ID** and **Cloudflare API token**, then choose **Save screenshot settings**. Docket encrypts the token and never shows it again.

![The Screenshots settings tab](images/screenshot-previews-settings.png)

**Remove saved Cloudflare API token** deletes it. Keep a copy of your `APP_KEY`: without it a saved token cannot be read after a restore.

## Capture and refresh

Docket requests a screenshot after a successful article fetch. It runs as a separate queue job, so a screenshot failure does not change the article-fetch result. On a saved link, choose **More**, then **Capture screenshot preview**. If Cloudflare refuses a capture, for example because too many arrive at once, Docket skips it and does not try again on its own. Captures wait in their own queue, so they do not slow article fetching. They are spaced by **Seconds between captures** (10 to begin with, which suits Cloudflare's free plan; it also limits browser time to 10 minutes a day). Docket limits repeat requests for the same link and keeps the previous preview until a new image has been checked and stored.

The preview shows a 1280 × 1600 viewport, not a full-page archive. Docket stores a JPEG of at most 5 MB. Some sites block automated browsers, require sign-in or do not finish loading; Docket then keeps the existing screenshot, featured image or placeholder.

## Privacy and troubleshooting

- The saved page URL is disclosed to Cloudflare when a screenshot is requested. The page itself does not receive Docket credentials or saved content.
- Check **Screenshot previews** on the **System status** page. Both the account ID and API token must be present.
- If the Cloudflare request fails, check that the token has **Browser Run – Edit** permission for the configured account and review Browser Run usage in Cloudflare.
- If captures stay pending, check **Admin settings → Server** and make sure the scheduler or queue worker is running (see [Server settings](/docs/server-settings/)).
- Switch off **Screenshots** under **Settings → Features** to stop new captures. Existing screenshots remain private. To remove a screenshot, open the article and choose [Manage images](/docs/reading/#manage-images).
