---
title: Reset content or installation
description: Choose what Docket deletes when you use either reset action in Tools.
section: Your data
order: 3
---

Docket's **Tools → Danger zone: reset Docket** has two separate actions. Both require your current password and a typed phrase, `RESET CONTENT` or `RESET INSTALLATION`. There is no undo. Existing off-site backups are not deleted, and the server cannot remove offline copies stored in other browsers or devices.

![The Danger zone on the Tools page](images/reset-danger-zone.png)

Make a [full library export](/docs/import-and-export/) first if you might want the library back. It leaves out images, screenshots, page copies and PDFs (save those with **Download PDFs** in the [Media library](/docs/media-library/)), and a **Links only** export also leaves out emails and uploaded PDFs. [Off-site backups](/docs/backups-and-scheduler/) keep those files.

## Reset content

This deletes all saved links, article text, highlights, notes and files, tags, lists, saved views, rules, followed feeds, email waiting to be saved and queued work. Link numbering starts again at 1. Your owner account, settings, API tokens and installation remain.

## Reset installation

This deletes all of the above, and also API tokens, passkeys, settings, sessions and the owner account. It keeps Docket's files, database schema, `.env`, and application key. The app returns to `/install`.

The reset grants installer access only to the browser that submitted the reset. Complete installation in that same browser. Other visitors are blocked from claiming the account while this reset is pending. Completing installation closes the installer again and generates a new web-cron token when needed.

The reset does not delete existing off-site backup archives. It also cannot clear offline article copies already stored by service workers on other devices. Clear those copies from each browser if you need to remove them.
