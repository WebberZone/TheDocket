---
title: Browser add-ons
description: Save the current page to your self-hosted Docket from the WebberZone browser add-on.
order: 4
---

**WebberZone Docket – Save to Docket** saves the current page to a self-hosted Docket installation; there is no shared Docket service or account. Install it from its Chrome Web Store or Firefox Browser Add-ons listing when available. Until then, the source packages can be built from the [Docket repository](https://github.com/WebberZone/TheDocket/tree/master/browser-extension). Safari requires a containing app for installation on macOS and iOS; the source package alone is not an installable Safari app.

## Build and load the add-on locally

For local testing, build the packages with `./browser-extension/build.sh` and extract the package. In Chrome, open `chrome://extensions`, enable Developer mode, then choose **Load unpacked** and select the extracted folder. In Firefox, open `about:debugging#/runtime/this-firefox`, choose **Load Temporary Add-on**, then select the extracted `manifest.json`. See Google's [load an unpacked extension guide](https://developer.chrome.com/docs/extensions/get-started/tutorial/hello-world#load-unpacked) and Mozilla's [temporary add-on guide](https://extensionworkshop.com/documentation/develop/temporary-installation-in-firefox/). For regular use, install **WebberZone Docket – Save to Docket** from its official browser listing when available.

## Connect your Docket site

1. Open the add-on settings and enter the address you use to open Docket, such as `https://app.example.com/`.
2. Read and accept the data-use notice, then choose **Connect to Docket**.
3. Approve the browser's request to access your Docket site.
4. Docket opens in a tab. Sign in if you are asked, including your authenticator code, and confirm your password. Check what the add-on may do, give this connection a name if you like, and choose **Allow**. **Cancel** grants nothing.
5. The tab closes and the add-on settings page says it is connected. Keep that page open until it does.

Each browser and browser profile connects separately. The add-on may only save pages; it cannot read your library or change settings. You do not give it your password.

Use HTTPS for your Docket site. HTTP is allowed only for `localhost` and `127.0.0.1` during development. The address you enter must be the one in Docket's `APP_URL`.

You can still create an API token under **Settings → Security** and paste it in under **Use an API token instead**.

## Save a page

Open an HTTP or HTTPS page and click the Docket toolbar button. The add-on sends that page's URL and title to the configured Docket API. A success message confirms that the link is saved; Docket fetches its readable copy in the background. Choose **Open in Docket** to view the saved item. Clicking again reports that the page is already saved and offers the same link.

Browser settings pages, extension stores and other non-web tabs cannot be saved. If Docket is unavailable, the add-on reports that it could not reach the site; check the site address and connection, then try again. If you disconnected it in Docket or revoked its token, the add-on reports that Docket rejected it. Connect again in the add-on settings.

The add-on does not read the page body, cookies, or browsing history. Apart from connecting and disconnecting, it sends nothing until you click its button, and it sends requests directly to the Docket site you configured. Its access token stays in local browser extension storage and is not sent to WebberZone.

## Disconnect

Choose **Disconnect** in the add-on settings to remove the stored address, token and site permission; a connected add-on also ends its access in Docket. To cut off a browser you no longer have, open **Settings → Security → Devices & sessions** and choose **Disconnect** next to it. A token you pasted in yourself is revoked under **API tokens** instead.

See the [API and integrations guide](/docs/api/) for details about the API endpoint and other integrations.
