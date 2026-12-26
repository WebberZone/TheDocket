---
title: Troubleshooting
description: Fix common installation, fetching, scheduler and offline-reading problems.
section: Running Docket
order: 5
---

## The installer reports a missing requirement

Run `php artisan docket:check-requirements` from the application directory where shell access is available. Confirm that the PHP CLI and PHP-FPM versions both have the required extensions, especially PDO SQLite with FTS5.

## The setup page or app returns an error

Confirm the web-server document root ends in `/public`, `storage/` and `bootstrap/cache/` are writable by the PHP process, and the app URL and database settings in `.env` match the server. Review the application log under `storage/logs/` without publishing secrets from `.env`.

## Docket says it is being updated

Wait a minute: the page tries again by itself. If it stays, return to the update screen, which names any step that failed. See [Tools](/docs/tools/).

## Saved articles stay pending

Single-link saves can fetch inline if the queue driver is synchronous. Otherwise, queued jobs need a running scheduler or configured queue worker. Check [Server settings](/docs/server-settings/) for scheduler health and [Tools](/docs/tools/) for failed jobs.

## A site cannot be fetched

Some sites block automated requests, require sign-in, or return formats Docket cannot extract. The link remains saved even if its article cannot be fetched. Open the original site, use **Try again** (under **More**) or choose **Keep as link** to clear the error without losing the link. You can still choose **Refresh article** in the reader later. Docket labels genuine fetch problems as errors; link-heavy homepages it intentionally leaves as links are marked **Link only** instead.

If a refresh completes but the extracted page is still wrong, the source may have unusual markup or mostly client-rendered content. Docket uses its Readability parser and a cleaned semantic `<main>` or `<article>` fallback. It rejects pages that look like link-heavy landing pages instead of saving the whole page as an article. A failed refresh keeps the last readable copy. **Link only** means there is no readable copy because Docket found a landing page or you chose **Keep as link**. Use **Open the original** to read that page.

## An article image is missing

Article images are stored privately and served through the signed-in app. Current release image links end in `/view`; older links are updated by the database migration. After updating, sign in, open **Tools** and run **Run migrations**. If a browser or proxy cached an old 404, clear that URL from its cache or open it in a private window.

Image filenames are SHA-256 hashes of the downloaded image bytes, followed by the detected file type (for example, `.webp`). They are stable for identical image data and change when the source image changes; the hash does not expose the original image URL.

The library thumbnail uses a Cloudflare Browser Run screenshot when one has been captured, then the page's Open Graph or Readability lead image, then a bundled placeholder. Screenshot previews are optional and off by default. See [Screenshot previews](/docs/screenshot-previews/) to configure a Cloudflare account and token. Docket sends saved page URLs to Cloudflare only after you configure the credentials and enable the setting.

## A PDF has no searchable text

The page says why. Scans have no text layer, and the server needs `pdftotext` or PHP's `gd` extension. See [PDFs](/docs/pdfs/).

## Backups are missing

Confirm the off-site destination credentials and bucket, then check that the scheduler is healthy. Run **Run backup now** from [Tools](/docs/tools/) and read the result.

## Offline pages are missing

Open Docket while online so it can save the newest Inbox articles. Check HTTPS, the number under **Settings → Reading**, and whether the browser has cleared its storage. See [Offline reading](/docs/offline-reading/).
