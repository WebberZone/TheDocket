---
title: Backups and the scheduler
description: Run Docket's background tasks, and copy your library to off-site storage.
section: Running Docket
order: 3
---

## Set up the scheduler

The scheduler is a task your server runs every minute. Feeds, broken link checks, highlight sync, the digest email and backups need it. Imports and exports run without it while their page is open.

The installer shows a cron command similar to:

```text
* * * * * cd /var/www/docket && php artisan schedule:run >> /dev/null 2>&1
```

Use the actual application path shown by your installer and run the cron as the web-server user that owns the app files. It runs Laravel's scheduler once a minute. The scheduler drains queued fetch and import jobs, updates a heartbeat used by the health notice, and runs configured maintenance tasks.

If your host does not provide system cron, Docket can use its secret web cron URL from **Admin settings → Server**. Treat the URL as a secret and regenerate its token if it is exposed. Do not configure both methods unless you understand how your host prevents overlapping runs.

## Set up off-site backups

Hosted Docket has no **Backups** tab.

Docket can upload compressed backups to an S3-compatible destination such as Backblaze B2 or Cloudflare R2. Configure the bucket, endpoint, region and credentials under **Admin settings → Backups**, confirming your password if asked, then choose **Save backup settings**. Docket encrypts the credentials and optional archive password in the database with `APP_KEY`; keep a secure copy of that key because saved values cannot be decrypted without it. Server-side `BACKUP_*` environment variables are still supported and can be used instead of the in-app settings.

![The Backups settings tab](images/backups-and-scheduler-settings.png)

**Remove saved backup credentials** forgets them.

Optionally add an archive password there to encrypt the backup archive itself. Store that password separately; you need it to restore an encrypted archive. Scheduled backups are registered after the off-site destination is configured. The scheduler cleans old backups, makes a new backup and, six hours later, checks that it arrived.

Under **When to back up**, choose every day or one day of the week, and the hour. The time is in your [time zone](/docs/reading/), shown under the menu. Docket backs up every day at 02:00 until you change it.

After saving, open **Tools**, run **Run backup now**, then **List backups**. Restore it on a separate copy of the installation before you rely on it. A useful backup holds the SQLite database and the private files. An [export](/docs/import-and-export/) is not a full backup: it leaves out images, screenshots, page copies and PDFs.

## Scheduler health

**Admin settings → Server** shows when the scheduler last ran. If it becomes stale, confirm the cron user, application path, PHP CLI executable and permissions. The scheduler writes its heartbeat under `storage/app/`. The [System status](/docs/dashboard-and-status/) page shows it too.
