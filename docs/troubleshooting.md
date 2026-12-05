---
title: Troubleshooting
description: Fix common installation, fetching, scheduler and offline-reading problems.
order: 8
---

## The installer reports a missing requirement

Run `php artisan docket:check-requirements` from the application directory where shell access is available. Confirm that the PHP CLI and PHP-FPM versions both have the required extensions, especially PDO SQLite with FTS5.

## The setup page or app returns an error

Confirm the web-server document root ends in `/public`, `storage/` and `bootstrap/cache/` are writable by the PHP process, and the app URL and database settings in `.env` match the server. Review the application log under `storage/logs/` without publishing secrets from `.env`.

## Saved articles stay pending

Single-link saves can fetch inline if the queue driver is synchronous. Otherwise, queued jobs need a running scheduler or configured queue worker. Check **Settings** for scheduler health and **Tools** for failed fetches.

## A site cannot be fetched

Some sites block automated requests, require sign-in, or return formats Docket cannot extract. The link remains saved even if its article cannot be fetched. Open the original site or use **Try again** later if the failure was temporary.

If a refresh completes but the extracted page is still wrong, the source may have unusual markup or mostly client-rendered content. Docket first uses its Readability parser, then falls back to a cleaned semantic `<main>` or `<article>` when the parser selects very little of the page. The original link remains available from the reader.

## An article image is missing

Article images are stored privately and served through the signed-in app. Current release image links end in `/view`; older links are updated by the database migration. After updating, sign in and run **Tools → Run migrations**. If a browser or proxy cached an old 404, clear that URL from its cache or open it in a private window.

Image filenames are SHA-256 hashes of the downloaded image bytes, followed by the detected file type (for example, `.webp`). They are stable for identical image data and change when the source image changes; the hash does not expose the original image URL.

The library thumbnail uses a browser screenshot when one has been captured, then the page's Open Graph or Readability lead image, then a bundled placeholder. Screenshot previews are optional and off by default. They need the separate self-hosted renderer described in [Screenshot previews](/docs/screenshot-previews/); Docket sends saved page URLs to that renderer only after you configure it and enable the setting.

## Backups are missing

Confirm the off-site destination credentials and bucket, then check that the scheduler is healthy. Run a backup manually from **Tools** and inspect the result there.

## Offline pages are missing

Open the item once while online and use its offline action. Check HTTPS, browser storage settings and whether the browser has evicted old offline data.
