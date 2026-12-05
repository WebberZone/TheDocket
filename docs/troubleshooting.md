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

## Backups are missing

Confirm the off-site destination credentials and bucket, then check that the scheduler is healthy. Run a backup manually from **Tools** and inspect the result there.

## Offline pages are missing

Open the item once while online and use its offline action. Check HTTPS, browser storage settings and whether the browser has evicted old offline data.
