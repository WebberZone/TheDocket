# Docket browser add-on

Save the current page to a self-hosted Docket site from Chrome or Firefox. The add-on uses Docket's existing `POST /api/items` endpoint and needs no server-side changes.

## Connect your Docket site

1. Open **Settings → API tokens** in Docket.
2. Create a token named **Docket browser add-on** and copy it. The token is shown once.
3. Open the add-on settings, enter the base URL you use to open Docket (for example, `https://app.example.com/`) and paste the token, then confirm the data-use notice. The add-on appends `/api/items` automatically.
4. Approve access to that Docket site when the browser asks.
5. Open a page and click the add-on button to save it.

Use HTTPS for your Docket site. HTTP is supported only for `localhost` and `127.0.0.1` development sites. Disconnecting the add-on removes its local token and site permission; revoke the token in Docket as well if it is no longer needed.

## Build packages

Run `./browser-extension/build.sh` from the repository root. It creates `browser-extension/dist/docket-chrome.zip` and `browser-extension/dist/docket-firefox.zip`, each with `manifest.json` at the archive root for direct store submission. The source tree contains separate manifests for each browser and shares the popup, settings page and API logic. Extract the matching package to test it as an unpacked add-on.

## Store listing drafts

See [store-listing.md](store-listing.md) for listing copy and submission declarations, [PRIVACY.md](PRIVACY.md) for the source-tree privacy notice, and the [public privacy notice](https://thedocket.uk/browser-add-ons/privacy/). The Firefox package requires Firefox 140 or later to use Mozilla's built-in data collection consent prompt.
