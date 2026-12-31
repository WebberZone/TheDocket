---
title: Offline reading
description: Install Docket as a PWA and choose which saved articles are available on this device without a network connection.
section: Reading
order: 5
---

Under **Settings → Reading**, set **Articles kept for offline reading** to the number of recent Inbox articles you want on each device. The default is 30. Set it to 0 to turn off offline copies.

Sign in from a browser, or install Docket with **Install app** or **Add to Home screen**, and open it while online. Each one automatically saves the newest Inbox articles that have a readable copy. Docket downloads up to four missing images at a time and skips images already stored on that device. The offline page lists the articles available to read.

The first download starts as soon as you sign in on a new browser or device, and later ones fetch only new or changed articles. It uses data, including on a mobile connection. A lower number uses less.

![The offline page on a phone, listing saved articles](images/offline-reading-list.png)

When you remove an image, archive a link or delete an article, each device removes its offline copy of that content on the next successful sync.

Offline copies are device-specific. They do not replace the server-side article and image files or a proper backup. Logging out clears the saved offline copies from that browser.

If offline reading does not work, check that the site uses HTTPS, the browser supports service workers, and the item has finished fetching. Private browsing modes and browser storage limits can prevent offline storage.
