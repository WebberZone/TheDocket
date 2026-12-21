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

Without a working scheduler, the import itself still runs: it works in short slices while the **Import & export** page is open, which refreshes itself every 15 seconds. Leave the page open until it finishes; closing it pauses the import and opening it again carries on. If an import fails part-way, upload the same file again: links already imported are skipped.

Fetching the articles is separate. New articles are fetched in the background with a configurable gap between jobs, so a large library can take hours to process, and that needs the scheduler (the cron line or cron URL in **Settings**). On a server set to `QUEUE_CONNECTION=sync`, the fetches are put on the database queue and wait there until you switch to `QUEUE_CONNECTION=database` with the scheduler running. Failed fetches remain in your library and can be retried from **Tools**.

## Export from Docket

Use **Export CSV** or **Export JSON** on the Import & export page to download your saved link data. Keep separate backups of the SQLite database and stored images for a full restore.

## Import from another Docket

To move a library between installs, choose **Download JSON** on the old one and upload that file on the new one's **Import & export** page. Tags, lists, favourites, Inbox or archived status, reading position and saved dates come with it. Links already there, including any in the Trash, are not duplicated or changed, apart from gaining missing tags and lists.

Article text and images are not copied: Docket fetches each article again, so a page that has since disappeared arrives as a link only. Keep the JSON file if you need the old text.

For a file larger than your server accepts, use `php artisan docket:import path/to/docket.json`.

## Import bookmarks or a CSV

Upload a bookmarks HTML file, as browsers, Raindrop, Linkwarden and Karakeep export it. Folders become reading lists, nested ones named `Parent/Child`, and tags and saved dates are kept where the file has them.

A file whose first row already holds a link, such as a plain list with one address per line, is read as having no header. For any other CSV, for example from Instapaper or Readwise Reader, Docket asks which columns hold the link, title, tags, folder, saved date, archived state and favourite, with its best guess filled in. A folder becomes a reading list, apart from these names, in any capitals: Archive and Archived archive the link, Starred makes it a favourite, and Unread, Inbox and Unsorted are ignored. Notes and highlights are not imported.

Links already in your library are not duplicated. Each new link is fetched; if the page has gone, the link is still saved.

## Import from Instapaper, Omnivore, wallabag or Raindrop

- **Instapaper:** upload the CSV from its settings page and check the columns Docket picked. Links in Archive arrive archived, Starred links become favourites and other folders become lists.
- **Raindrop:** upload its HTML export, or its CSV and check the columns. Collections become lists, nested ones named `Parent/Child`.
- **wallabag:** upload the JSON export from **All articles**. Tags, archived and starred state and saved dates are kept.
- **Omnivore:** upload the export ZIP as it downloaded. Labels become tags, and archived state, reading position and saved dates are kept where the export has them. Highlights and notes are added to their links; the result says how many highlight files could not be matched or read.

Docket fetches each article again rather than using the copy in the export.
