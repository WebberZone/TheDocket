---
title: Import from Pocket
description: Export your Pocket library and import saved links, tags, dates and archive state into Docket.
order: 3
---

Pocket has shut down. Docket cannot retrieve your Pocket data; you need the Pocket export that you already downloaded and saved elsewhere: the ZIP, or a CSV from inside it.

## Import into Docket

1. Open **Import & export** in Docket.
2. Choose the ZIP from Pocket's export as it downloaded (no need to unzip it) and start the import. A large library may be split across several CSV files in the ZIP; Docket imports them all, in order. The annotations in the ZIP are not imported.
3. Docket reads the file in the background. The **Import & export** page shows its progress and, once it finishes, the imported and skipped counts.

Docket keeps supported links, tags, original save dates and archive state. Invalid or non-HTTP(S) rows are skipped. The import is idempotent: importing the same file again does not duplicate links; existing items can gain tags they were missing.

New articles are fetched in the background with a configurable gap between jobs, so a large library can take hours to process. The scheduler must be running for queued imports to finish. Failed fetches remain in your library and can be retried from **Tools**. If an import stops part-way, upload the same file again: links already imported are skipped.

## Export from Docket

Use **Export CSV** or **Export JSON** on the Import & export page to download your saved link data. Keep separate backups of the SQLite database and stored images for a full restore.
