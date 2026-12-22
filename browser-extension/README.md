# WebberZone Docket browser extensions

Save the current page to a self-hosted Docket site from Chrome, Firefox or Safari. All three use the same save flow and Docket's `POST /api/items` endpoint. **Connect to Docket** needs Docket 0.22.0 or later; a pasted API token works with earlier versions.

## Connect your Docket site

1. Open the add-on settings and enter the base URL you use to open Docket (for example, `https://app.example.com/`).
2. Confirm the data-use notice, choose **Connect to Docket** and approve access to that site when the browser asks.
3. Sign in to Docket if asked, then choose **Allow**.
4. Open a page and click the add-on button to save it.

Or choose **Use an API token instead** and paste a token created under Docket's **Settings → Security**.

The connection is an authorisation code with PKCE (S256). Docket redirects only to its own `/extensions/connected` page, with the single-use code after the `#`; the settings page reads it from that tab and exchanges it at `/api/extensions/token`.

Use HTTPS for your Docket site. HTTP is supported only for `localhost` and `127.0.0.1` development sites. Disconnecting removes the local token and site permission, and ends the connection in Docket; revoke a pasted token in Docket yourself.

## Build packages

Run `./browser-extension/build.sh` from the repository root. It creates the Chrome and Firefox store packages and a Safari web-extension package at `browser-extension/dist/docket-safari-extension/` (also zipped as `docket-safari-extension.zip`). The manifests keep access optional until the user connects a Docket site; all browser builds share the popup, settings page and API logic.

### Safari local testing and distribution

On macOS, Safari can temporarily load the Safari package without Xcode: open **Safari → Settings → Advanced** and enable web developer features, then open the **Developer** tab and click **Add Temporary Extension…**. Select the `docket-safari-extension` folder. Safari removes temporary extensions when it quits or after 24 hours. The settings page still requires the user to enter their Docket base URL, then approve access to that site.

Safari extensions require a containing app for durable installation. Apple's [Safari Web Extension Packager](https://developer.apple.com/documentation/safariservices/packaging-a-web-extension-for-safari) can create a macOS and iOS Xcode project from the folder. With Xcode installed, run `xcrun safari-web-extension-packager --copy-resources browser-extension/dist/docket-safari-extension` from the repository root and choose the target platforms when prompted. The extension can also be submitted to the web packager in App Store Connect. An iOS build needs that app wrapper; the extension zip alone is not installable on iPhone or iPad. App Store/TestFlight distribution also needs the relevant Apple developer account and signing setup. None of those signing or store steps are part of this source build.

## Store listing drafts

See [store-listing.md](store-listing.md) for listing copy and submission declarations, [PRIVACY.md](PRIVACY.md) for the source-tree privacy notice, and the [public privacy notice](https://thedocket.uk/browser-add-ons/privacy/). The Firefox package requires Firefox 140 or later to use Mozilla's built-in data collection consent prompt.
