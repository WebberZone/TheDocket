---
title: Offline reading
description: Install Docket as a PWA and choose which saved articles are available on this device without a network connection.
order: 4
---

Docket can keep selected saved articles on a device for offline reading. Install the site as a Progressive Web App from your browser, then open the item's offline action while connected.

The service worker stores selected article pages and their local images. The offline page shows what is currently stored on this device; it does not make the whole library available offline automatically.

Offline copies are device-specific. They do not replace the server-side article and image files or a proper backup. Logging out clears the saved offline copies from that browser.

If offline reading does not work, check that the site uses HTTPS, the browser supports service workers, and the item has finished fetching. Private browsing modes and browser storage limits can prevent offline storage.
