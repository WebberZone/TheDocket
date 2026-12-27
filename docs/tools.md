---
title: Tools
description: Update Docket, run maintenance tasks and reset it.
section: Running Docket
order: 2
---

Open **Admin → Tools**. Hosted Docket does not show it.

![The Tools page](images/tools-page.png)

## Update Docket

Under **Docket updates**, choose **Check for updates**. It shows the installed version, the latest version and the download size. **View update details** lists what changed. **Install update** checks the release's checksum, backs up the application and SQLite database, installs, and runs database migrations. If a step fails, the screen names it and says whether the old version was restored. Keep the page open.

While an update is being installed, other open pages say so, with a **View progress** link. For a short time every page shows **Docket is being updated** and tries again every few seconds until Docket is back.

The updater needs a release ZIP installation, a writable folder, SQLite and free disk space. It is not available for Git checkouts or read-only hosts. Make your own [backup](/docs/backups-and-scheduler/) first.

To update by hand: back up, extract the new release ZIP over the old files, keep `.env`, your database, `storage/`, and `addons/`, then run **Run migrations** and **Clear cache**. A Git checkout can use `tools/update.sh`. Hosted Docket is updated for you.

## Maintenance tools

Each **Run** button runs one command and shows its output.

| Tool | Use it |
| --- | --- |
| **Clear cache** | After editing `.env` or updating by hand. |
| **Rebuild caches** | To speed up an install after a change. |
| **Run migrations** | After updating by hand. |
| **Restart queue worker** | So a running worker picks up new code. |
| **List failed jobs**, **Retry failed jobs** | When background work fails. |
| **Fetch failed and pending items** | To try articles again. |
| **Run backup now**, **List backups** | To test off-site backups. |
| **List scheduled tasks** | To see what the scheduler runs. |

Which tools appear depends on your installation.

## Reset

The **Danger zone** permanently deletes data. Read [Reset content or installation](/docs/reset/) first.
