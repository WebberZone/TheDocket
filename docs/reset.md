---
title: Reset content or installation
description: Choose what Docket deletes when you use either reset action in Tools.
order: 11
---

Docket's **Tools → Danger zone: reset Docket** has two separate actions. Both require your current password and the exact phrase shown beside the form. There is no undo. Existing off-site backups are not deleted, and the server cannot remove offline copies stored in other browsers or devices.

## Reset content

This deletes all saved links, extracted article text and images, tags, reading lists and saved views. Link numbering starts again at 1. Your owner account, settings, API tokens and installation remain.

## Reset installation

This deletes saved content and images, tags, lists, saved views, API tokens, settings, queued and failed work, sessions, and the owner account. It keeps Docket's files, database schema, `.env`, and application key. The app returns to `/install`.

The reset grants installer access only to the browser that submitted the reset. Complete installation in that same browser. Other visitors are blocked from claiming the account while this reset is pending. Completing installation closes the installer again and generates a new web-cron token when needed.

The reset does not delete existing off-site backup archives. It also cannot clear offline article copies already stored by service workers on other devices. Clear those copies from each browser if you need to remove them.
