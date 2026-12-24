# Store listing copy

## Chrome Web Store

**Name:** WebberZone Docket – Save to Docket

**Short description:** Save the current page to your self-hosted Docket library.

**Category:** Productivity

**Description:**

Save the page you are reading to your own Docket library with one click.

Docket is a free, open-source, self-hosted read-later app. This add-on connects to the Docket site you run yourself, so your reading library stays on your server.

After saving, choose **Open in Docket** to see the article, even if the link was already in your library.

Enter the base URL you use to open your Docket site, choose Connect to Docket and allow the connection on your own site. When you click it, the current tab's URL and title are sent directly to the Docket server you configured, and so is a note if you type one and choose Save note. It does not read the page body, cookies or browsing history, and, apart from connecting and disconnecting, sends nothing until you click. Your token is kept in local browser extension storage and can be revoked in Docket at any time.

The add-on asks for access only to your configured Docket site. HTTPS is required except for localhost development sites.

**Privacy policy URL:** `https://thedocket.uk/browser-add-ons/privacy/`

**Listing assets:** Use `store-assets/setup.png` as the product screenshot and `store-assets/promotional-tile.png` as the 440 × 280 small promotional image.

**Single purpose:** Save the current browser page to the user's own Docket installation.

**Privacy form:** The add-on handles the active page URL and title, an optional note the user types, and a user-provided API token. These are sent only to the Docket site configured by the user, for the single purpose of saving that page. The site URL, token and consent acknowledgment stay in local extension storage. No analytics or data transfer to WebberZone.

**Permission justifications:**

- `activeTab`: Read the current tab's URL and title only after the user clicks the toolbar button.
- `storage`: Store the user's Docket site URL, dedicated token and consent acknowledgment locally in that browser.
- Optional host access: Connect to the Docket server hostname that the user enters and explicitly approves. The hostname is not known in advance because Docket is self-hosted.

**Chrome Web Store privacy declaration:** The extension does not sell user data, use it for advertising, or transfer it to WebberZone. The user-initiated save request sends the page URL and title and API token, and a note if the user types one and chooses Save note, to the user's configured Docket server. The site URL, token and consent acknowledgment are stored locally in the browser.

## Firefox Add-ons

**Name:** WebberZone Docket – Save to Docket

**Summary:** Save the current page to your self-hosted Docket library.

**Category:** Bookmarks

**Description:**

Save the page you are reading to your own Docket library with one click. Docket is a free, open-source, self-hosted read-later app. This add-on connects to the Docket site you run yourself, so your reading library stays on your server.

After saving, choose **Open in Docket** to see the article, even if the link was already in your library.

Enter the base URL you use to open your Docket site, choose Connect to Docket and allow the connection on your own site. When you click it, the current tab's URL and title are sent directly to the Docket server you configured, and so is a note if you type one and choose Save note. It does not read the page body, cookies or browsing history, and, apart from connecting and disconnecting, sends nothing until you click. Your token stays in local browser extension storage and can be revoked in Docket at any time.

The add-on asks for access only to your configured Docket site. HTTPS is required except for localhost and 127.0.0.1 development sites. See the [privacy notice](https://thedocket.uk/browser-add-ons/privacy/).

**Data collection declaration:** Required data: `authenticationInfo`, `browsingActivity`, `websiteContent`. The token is an authentication credential; the active page URL and title are sent only when the user invokes the add-on to save that page. A note the user types is sent only when they choose Save note. No page body, cookies, analytics or data to WebberZone are collected.

**Listing assets:** Use `store-assets/setup.png` as a screenshot. Provide the privacy notice URL above.

## Safari

Safari uses the same web-extension source, packaged inside a containing app for macOS and iOS. Apple's Safari Web Extension Packager creates the Xcode project from `dist/docket-safari-extension/`; local Mac testing can temporarily load that folder in Safari's Developer settings. The web-extension zip is not a direct App Store or end-user install package. See Apple's [packaging guide](https://developer.apple.com/documentation/safariservices/packaging-a-web-extension-for-safari) and [App Store Connect distribution guide](https://developer.apple.com/documentation/safariservices/packaging-and-distributing-safari-web-extensions-with-app-store-connect).
