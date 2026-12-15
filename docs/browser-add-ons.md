---
title: Browser add-ons
description: Save the current page to your self-hosted Docket from the WebberZone browser add-on.
order: 4
---

**WebberZone Docket – Save to Docket** saves the current page to a self-hosted Docket installation; there is no shared Docket service or account. Install it from its Chrome Web Store or Firefox Browser Add-ons listing when available. Until then, the source packages can be built from the [Docket repository](https://github.com/WebberZone/TheDocket/tree/master/browser-extension). Safari requires a containing app for installation on macOS and iOS; the source package alone is not an installable Safari app.

## Build and load the add-on locally

For local testing, build the packages with `./browser-extension/build.sh` and extract the package. In Chrome, open `chrome://extensions`, enable Developer mode, then choose **Load unpacked** and select the extracted folder. In Firefox, open `about:debugging#/runtime/this-firefox`, choose **Load Temporary Add-on**, then select the extracted `manifest.json`. See Google's [load an unpacked extension guide](https://developer.chrome.com/docs/extensions/get-started/tutorial/hello-world#load-unpacked) and Mozilla's [temporary add-on guide](https://extensionworkshop.com/documentation/develop/temporary-installation-in-firefox/). For regular use, install **WebberZone Docket – Save to Docket** from its official browser listing when available.

## Connect your Docket site

1. Sign in to your Docket installation and open **Settings → API tokens**.
2. Create a dedicated API token named **Docket browser add-on** and copy it. Docket shows the token once; it stores only a hash.
3. Open the add-on settings. Enter the base address you use to open your Docket site, such as `https://app.example.com/`, and paste the token. Do not add `/api/items`; the add-on builds that API endpoint automatically.
4. Read and accept the data-use notice, then save the settings.
5. Approve the browser's request to access your Docket site.

Use HTTPS for your Docket site. HTTP is allowed only for `localhost` and `127.0.0.1` during development. The add-on requests access only to the hostname in the site URL you entered.

## Save a page

Open an HTTP or HTTPS page and click the Docket toolbar button. The add-on sends that page's URL and title to the configured Docket API. A success message confirms that the link is saved; Docket fetches its readable copy in the background. Choose **Open in Docket** to view the saved item. Clicking again reports that the page is already saved and offers the same link.

Browser settings pages, extension stores and other non-web tabs cannot be saved. If Docket is unavailable, the add-on reports that it could not reach the site; check the site address and connection, then try again. If a token has been revoked, the add-on reports that Docket rejected it. Create a new token in Docket and replace the saved token in add-on settings.

The add-on does not read the page body, cookies, or browsing history. It sends nothing until you click its button, and it sends the request directly to the Docket site you configured. The API token stays in local browser extension storage and is not sent to WebberZone.

## Disconnect or replace a token

Open the add-on settings and choose **Disconnect** to remove its stored Docket site URL, token and hostname permission. Then open **Settings → API tokens** in Docket and revoke the token if you no longer need it. Revoking the token immediately prevents the add-on from saving pages until you configure a new one.

See the [API and integrations guide](/docs/api/) for details about the API endpoint and other integrations.
