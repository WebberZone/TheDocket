---
title: Browser add-ons
description: Save the current page from Chrome, Edge or Firefox with the Save to ISentThis add-on.
section: Saving
order: 2
---

The **Save to ISentThis** add-on saves the page you are on to your own Docket. It is one add-on for Docket and for [ISentThis](https://isentthis.com), the hosted service. It is not yet in the browser stores, so for now you load it from the source. It is in beta. There is no Safari add-on.

## Load the add-on

1. Get the [add-on's source](https://github.com/WebberZone/thedocket-extensions).
2. In its folder, run `./build.sh`.
3. In Chrome, open `chrome://extensions`, enable Developer mode, choose **Load unpacked** and select `dist/chrome`. In Edge, do the same at `edge://extensions`.
4. In Firefox, open `about:debugging#/runtime/this-firefox`, choose **Load Temporary Add-on** and select `dist/firefox/manifest.json`. Firefox removes a temporary add-on when it closes.

Google explains [loading an unpacked extension](https://developer.chrome.com/docs/extensions/get-started/tutorial/hello-world#load-unpacked) and Mozilla explains [temporary add-ons](https://extensionworkshop.com/documentation/develop/temporary-installation-in-firefox/).

## Connect it to Docket

1. Open the add-on's settings, then **Use your own Docket server**, and enter the address you use to open Docket, such as `https://read.example.com/`.
2. Tick the box, then choose **Connect to your Docket server**.
3. Allow the browser's request to reach your Docket site.
4. Docket opens in a tab. Sign in if asked and confirm your password. Check what the add-on may do, name the connection if you like, and choose **Allow**. **Cancel** grants nothing.
5. Keep the settings page open until it says it is connected.

Each browser and profile connects separately. A connection made this way may only save pages. It cannot read your library, and it never sees your password.

The address must use HTTPS (`localhost` is the exception) and match `APP_URL` on your server.

You can instead paste an [API token](/docs/api/) in **API token (optional)**, then choose **Save token**.

## Save a page

Click the add-on's toolbar button. It sends the page's address and title to your Docket. Choose **Open in Docket** to see the saved item. Clicking again tells you the link was already saved and moves it back to the top of your unread list.

If [Notes](/docs/highlights/#add-a-note-to-a-link) is on, you can then type a note and choose **Save note**. It is added after any note the link already has. If it could not be saved, your text stays in the box.

It sends nothing until you click, apart from connecting and disconnecting. It does not read the page's text, your cookies or your history, and with your own Docket it sends nothing to ISentThis or WebberZone.

## If something goes wrong

- The add-on cannot reach the site: check the address and your connection.
- The add-on says it is no longer connected: it was disconnected or its token revoked. Connect again.
- Browser settings pages, extension stores and other non-web tabs cannot be saved.

## Disconnect

Choose **Disconnect** in the add-on's settings. For a browser you no longer have, open **Settings → Security → Devices & sessions** and choose **Disconnect** beside it. Revoke a token you pasted in under **API tokens**.
