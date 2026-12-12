---
title: Browser add-ons coming soon
description: Chrome, Firefox and Safari add-ons for saving pages to your own self-hosted Docket library are coming soon.
order: 4
---

The Docket add-ons for Chrome, Firefox and Safari are coming soon. Each person will connect an add-on to their own self-hosted Docket site; there is no shared Docket service or account. Store links will be added after the listings are approved. Safari requires a containing app for installation on macOS and iOS; the browser-extension source package alone is not an installable Safari app.

## Set it up after installation

The add-on is open source and its source is available in the [Docket repository](https://github.com/WebberZone/TheDocket/tree/master/browser-extension). Once it is available in your browser's store, install **Docket – Save to Docket** and follow these steps.

## Connect your Docket site

1. Sign in to your Docket installation and open **Settings → API tokens**.
2. Create a dedicated API token named **Docket browser add-on** and copy it. Docket shows the token once; it stores only a hash.
3. Open the add-on settings. Enter the base address you use to open your Docket site, such as `https://app.example.com/`, and paste the token. Do not add `/api/items`; the add-on builds that API endpoint automatically.
4. Read and accept the data-use notice, then save the settings.
5. Approve the browser's request to access your Docket site.

Use HTTPS for your Docket site. HTTP is allowed only for `localhost` and `127.0.0.1` during development. The add-on requests access only to the hostname in the site URL you entered.

## Save a page

Open an HTTP or HTTPS page and click the Docket toolbar button. The add-on sends that page's URL and title to the configured Docket API. Docket saves the link to your library and fetches its readable copy in the background. Clicking again reports that the page is already saved.

The add-on does not read the page body, cookies, or browsing history. It sends nothing until you click its button, and it sends the request directly to the Docket site you configured. The API token stays in local browser extension storage and is not sent to WebberZone.

## Disconnect or replace a token

Open the add-on settings and choose **Disconnect** to remove its stored Docket site URL, token and hostname permission. Then open **Settings → API tokens** in Docket and revoke the token if you no longer need it. Revoking the token immediately prevents the add-on from saving pages until you configure a new one.

See the [API and integrations guide](/docs/api/) for details about the API endpoint and other integrations.
