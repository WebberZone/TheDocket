---
title: Dashboard and system status
description: See your reading queue at a glance and check that this installation is healthy.
section: Getting started
order: 3
---

## Dashboard

The **Dashboard** is the first page you see after signing in. The cards at the top show how many links are in your Inbox and how many are waiting to be fetched. **System health** says **OK** or how many problems System status has found. **Reminders due** appears when a reminder has come round.

![The Dashboard with its cards, Inbox and recently opened links](images/dashboard-and-status-dashboard.png)

Below the cards, in two columns (one on a phone):

- **Daily digest**, if the [digest](/docs/digest/) is on.
- **Inbox** lists the newest links you have not archived. Opening a link does not remove it.
- **Recently opened** lists the last five links you opened, whether they are in your Inbox or Archive.
- **Your tags** and **Your lists** link to each tag and list.
- **Fetch errors**, across the bottom, lists pages Docket could not download, each with **Retry fetch**. **Retry all** tries every one again. Links kept as links only are not errors.

Use the **+** button on any page to [save a link](/docs/saving-links/).

## System status

Hosted Docket does not show this page or the **System health** card.

Open **Admin → System status** in the menu, or choose the **System health** card on the Dashboard. It says **Operational** or **Needs attention**, then shows:

- **Installation details**, such as the Docket and PHP versions, the time zone and the upload limit.
- **Service checks**: database, full-text search, article storage, WebP conversion, fetch queue, scheduler, off-site backup and screenshot previews.
- **Runtime requirements**: the PHP extensions Docket uses.

![The System status page with its service checks](images/dashboard-and-status-status.png)

The page is private. It shows no saved content, passwords or server paths, and it contacts no outside service.

## If something needs attention

- **Scheduler**: check the cron line. See [Backups and the scheduler](/docs/backups-and-scheduler/).
- **Fetch queue**: an external queue needs its own worker, which this page cannot check.
- **Off-site backup**: run one from [Tools](/docs/tools/) and read the result.
