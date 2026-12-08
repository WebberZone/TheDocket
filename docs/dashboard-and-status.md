---
title: Dashboard and system status
description: Use the dashboard to see your reading queue and the private status page to check this Docket installation.
order: 6
---

## Dashboard

The dashboard is the home page after you sign in. It summarises Inbox links, articles waiting to be fetched, recently opened articles, tags and lists. Genuine fetch errors appear in a quieter section below your reading and organisation lists. Link-only pages are not counted as fetch errors. Choose a section to open the related links or manage its tags and lists. Use the **+** button to save a link from any page.

The dashboard does not display saved article text. Its lists show a small number of recent items so the page stays quick to load.

## System status

**System status** is a private page available only after sign-in. It checks the database, full-text search, article storage, GD WebP support, queue configuration, scheduler heartbeat, PHP version and (when configured) the last recorded off-site backup. For external queue backends, it reports that a worker check was not performed. It does not expose server paths, credentials, saved article content or raw error messages, and it does not contact external services when opened.

The scheduler heartbeat is refreshed by `schedule:run`. If it is stale, check that the server cron is running; the **Tools** page can show the scheduled tasks and run a backup manually. Backup status is recorded when Spatie's backup events report success or failure. A backup destination must be configured before an off-site backup can run.
