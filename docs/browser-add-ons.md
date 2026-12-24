---
title: Browser add-ons
description: Save the current page from Chrome or Firefox with the Docket add-on.
section: Saving
order: 2
---

The **WebberZone Docket – Save to Docket** add-on saves the page you are on to your own Docket. It is not yet in the Chrome Web Store or Firefox Browser Add-ons, so for now you load it from the source. It is in beta. There is no Safari add-on.

## Load the add-on

1. Get the [`browser-extension` folder](https://github.com/WebberZone/TheDocket/tree/master/browser-extension) from the Docket repository.
2. Run `./browser-extension/build.sh` and extract the package.
3. In Chrome, open `chrome://extensions`, enable Developer mode, choose **Load unpacked** and select the extracted folder.
4. In Firefox, open `about:debugging#/runtime/this-firefox`, choose **Load Temporary Add-on** and select the extracted `manifest.json`. Firefox removes a temporary add-on when it closes.

Google explains [loading an unpacked extension](https://developer.chrome.com/docs/extensions/get-started/tutorial/hello-world#load-unpacked) and Mozilla explains [temporary add-ons](https://extensionworkshop.com/documentation/develop/temporary-installation-in-firefox/).

## Connect it to Docket

1. Open the add-on's settings and enter the address you use to open Docket, such as `https://read.example.com/`.
2. Read and accept the data-use notice, then choose **Connect to Docket**.
3. Allow the browser's request to reach your Docket site.
4. Docket opens in a tab. Sign in if asked and confirm your password. Check what the add-on may do, name the connection if you like, and choose **Allow**. **Cancel** grants nothing.
5. Keep the settings page open until it says it is connected.

![The page in Docket asking you to allow the add-on](images/browser-add-ons-allow.png)

Each browser and profile connects separately. The add-on may only save pages. It cannot read your library, and it never sees your password.

The address must use HTTPS (`localhost` is the exception) and match `APP_URL` on your server.

You can paste an [API token](/docs/api/) under **Use an API token instead**.

## Save a page

Click the Docket toolbar button. The add-on sends the page's address and title to your Docket. Choose **Open in Docket** to see the saved item. Clicking again tells you the page is already saved.

If [Notes](/docs/highlights/#add-a-note-to-a-link) is on, you can then type a note and choose **Save note**. It is added after any note the link already has. If it could not be saved, your text stays in the box.

It sends nothing until you click, apart from connecting and disconnecting. It does not read the page's text, your cookies or your history, and it sends nothing to WebberZone.

## If something goes wrong

- The add-on cannot reach the site: check the address and your connection.
- Docket rejected the add-on: it was disconnected or its token revoked. Connect again.
- Browser settings pages, extension stores and other non-web tabs cannot be saved.

## Disconnect

Choose **Disconnect** in the add-on's settings. For a browser you no longer have, open **Settings → Security → Devices & sessions** and choose **Disconnect** beside it. Revoke a token you pasted in under **API tokens**.
