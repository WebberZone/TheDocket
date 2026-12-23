---
title: Import and export
description: Take your library out of Docket, restore it, or bring links from another app.
section: Your data
order: 1
---

Open **Import & export**. Restoring and importing only add. Nothing is overwritten.

![The Import & export page](images/import-and-export-page.png)

## Export your library

| Choose | You get | It holds |
| --- | --- | --- |
| **Everything** | A zip file | Links, article text, highlights, saved images, PDFs and page copies, plus the items below. |
| **Links only** | A JSON file | Links with their tags, lists, status and dates, plus the items below. No article text, files, highlights or notes. Emails and uploaded PDFs are left out. |
| **CSV** | A CSV file | Title, address, date added, tags and Inbox or archive status, in Pocket's layout, exactly as stored. No favorites or lists. Emails and uploaded PDFs are left out. |
| **Spreadsheet CSV** | A CSV file | The same, made safe to open in a spreadsheet. |
| **Highlights (Markdown)** | A text file | Your highlights and notes. |
| **Feeds (OPML)** | An OPML file | The feeds you follow. |

**Everything** and **Links only** also carry your lists, tags, rules, saved views, followed feeds and preferences.

For **Everything**, keep the page open until it finishes, then choose **Download your export**. The file is kept for a day.

Every export leaves out links in the Trash, your Kindle address, your account and password, API keys and tokens for connected services, and email waiting to be saved. They also leave out public share links and the public feed addresses of your lists and tags, so make new ones after a restore.

## Restore

1. Under **Restore**, choose your Docket zip or JSON file.
2. Choose **Restore**.

A link you already have is not duplicated. Restoring fills gaps: missing tags, lists, highlights, article text and files. A link in your Trash stays there. A full export brings its text and files with it, so pages that have gone still read. A links-only file is fetched again.

Your preferences come back first, so reading times and feed limits follow them. A setting you have already changed stays as it is. An entry too large to read is left out and counted in the result.

If a whole export is bigger than a restore accepts, Docket says so beside the download. A single article too large to restore is skipped, and the restore tells you how many were.

## Large libraries

The page shows the largest file your server accepts. For a bigger one, run these on the server, from Docket's folder:

```bash
php artisan docket:export /path/to/docket.zip
php artisan docket:import /path/to/docket.zip
```

`docket:export` writes everything, or add `--links` for links only. It will not write over an existing file. `docket:import` reads a Docket export and the other formats below, apart from Pocket. For a Pocket ZIP or CSV, use `docket:import-pocket` instead. It is safe to run either again.

An export holds your whole library. Keep it somewhere private. It is not a replacement for [backups](/docs/backups-and-scheduler/), which include your account and settings.

## Bring links from another app

1. Under **Bring links from another app**, choose the app.
2. Choose its **Export file** and **Import**.

| From | Upload | What arrives |
| --- | --- | --- |
| Pocket | The ZIP you saved, or a CSV from it | Links, tags, dates and archive state. Pocket has closed, so you need an export you already have. |
| Instapaper | CSV from its settings page | Check the columns Docket picks. Archive links arrive archived, Starred become favorites, other folders become lists. |
| Raindrop | HTML or CSV export | Collections become lists, nested ones named `Parent/Child`. |
| wallabag | JSON from **All articles** | Tags, archived and starred state, dates. |
| Omnivore | The export ZIP | Labels become tags; archived state, reading position, dates and highlights are kept where the export has them. |
| Linkwarden, Karakeep, browsers | Bookmarks HTML | Folders become lists; tags and dates are kept where present. |
| Readwise Reader and others | CSV | Docket asks which column holds what. |

Pocket's annotations are not imported. Outside Omnivore, notes and highlights are not imported. Docket fetches each article again, and keeps the link even if the page has gone. Rows that are not web links are skipped.

A CSV whose first row already holds a link is read as having no header.

## Feeds

Choose an OPML file under **Import an OPML file**. See [Feeds](/docs/feeds/).

## If an import stops

Without a working [scheduler](/docs/backups-and-scheduler/), the import runs while the page is open. Leave it until it finishes. If it fails part way, upload the same file again: links already imported are skipped. A large library is fetched gradually, which can take hours. Failed fetches can be retried from [Tools](/docs/tools/).
