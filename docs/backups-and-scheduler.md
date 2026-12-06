---
title: Backups and the scheduler
description: Configure the minute-by-minute scheduler for fetching, imports, maintenance and optional off-site backups.
order: 5
---

## Configure the scheduler

The installer shows a cron command similar to:

```text
* * * * * cd /var/www/docket && php artisan schedule:run >> /dev/null 2>&1
```

Use the actual application path shown by your installer and run the cron as the web-server user that owns the app files. It runs Laravel's scheduler once a minute. The scheduler drains queued fetch and import jobs, updates a heartbeat used by the health notice, and runs configured maintenance tasks.

If your host does not provide system cron, Docket can use its authenticated web-cron URL from **Settings**. Treat the URL as a secret and regenerate its token if it is exposed. Do not configure both methods unless you understand how your host prevents overlapping runs.

## Off-site backups

Docket can upload compressed backups to an S3-compatible destination such as Backblaze B2 or Cloudflare R2. Configure the bucket, endpoint, region and credentials under **Settings → Off-site backups**. Docket encrypts the credentials and optional archive password in the database with `APP_KEY`; keep a secure copy of that key because saved values cannot be decrypted without it. Server-side `BACKUP_*` environment variables are still supported and can be used instead of the in-app settings.

Optionally add an archive password there to encrypt the backup archive itself. Store that password separately; you need it to restore an encrypted archive. Scheduled backups are registered after the off-site destination is configured. The scheduler cleans old backups, makes a new backup and checks that recent backups are arriving.

After saving the destination, open **Tools → Backups** and run a backup to confirm Docket can reach the bucket. Check that it appears in the backup list, then test restoring it on a separate copy of the installation before relying on it.

Test a backup and restore procedure before relying on it. A useful backup must include the SQLite database and the private files that hold downloaded article images. A CSV or JSON export is useful for portability but is not a full application backup.

## Scheduler health

The Settings page shows when the scheduler last ran. If it becomes stale, confirm the cron user, application path, PHP CLI executable and permissions. The scheduler writes its heartbeat under `storage/app/`.
