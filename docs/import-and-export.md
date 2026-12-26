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
| **Full library** | A zip file | Your links and settings, plus article text (PDF text included), highlights, notes, AI summaries and suggested tags. |
| **Links only** | A zip file | Your links and settings. No article text, highlights, notes or PDFs. Emails and uploaded PDFs are left out. |
| **CSV** | A CSV file | Title, address, date added, tags and Inbox or archive status, in Pocket's layout, exactly as stored. No favorites or lists. Emails and uploaded PDFs are left out. |
| **Spreadsheet CSV** | A CSV file | The same, for Excel and other spreadsheets: readable dates and accents, and no title can run as a formula. |
| **Highlights and notes (Markdown)** | A text file | Your highlights and notes. With [Notes](/docs/highlights/#add-a-note-to-a-link) off, it is **Highlights (Markdown)** and holds highlights only. |
| **Feeds (OPML)** | An OPML file | The feeds you follow (self-hosted Docket only). |

The two Docket zips share one layout. `links.json` holds your links with their tags, lists, favorites, archive state, reminders and dates. `settings.json` holds your preferences, feature switches, rules, saved views, followed feeds, and your lists and tags, empty ones included.

Neither zip holds files: article images, preview images, thumbnails, screenshots, page copies and PDFs are left out. To save your PDFs, use **Download PDFs** in the [Media library](/docs/media-library/). [Off-site backups](/docs/backups-and-scheduler/) include all of these files.

For **Full library**, keep the page open until it finishes, then choose **Download your export**. The file is kept for a day.

Every export leaves out links in the Trash, your Kindle address, your account and password, API keys and tokens for connected services, and email waiting to be saved. They also leave out public share links and the public feed addresses of your lists and tags, so make new ones after a restore.

## Automatic exports

Switch on **Automatic exports** under [**Settings → Features**](/docs/features/) and Docket makes a **Full library** export every week. The last four are listed on **Import & export**, each with its date and size. Choose one to download it, or **Delete** it.

Use one to undo a mistake, such as deleting a list or the wrong links: download the export made before it happened and [restore](#restore) it. A restore adds what is missing and changes nothing else.

They need the [scheduler](/docs/backups-and-scheduler/). An empty library is not exported, so clearing it by mistake does not replace your older exports. Every export is deleted after five weeks, even with the feature off, and a link you delete stays in them until then.

## Restore

1. Under **Restore**, choose your Docket zip.
2. Choose **Restore**.

A link you already have is not duplicated. Restoring fills gaps: missing tags, lists, highlights, notes and article text. A note you wrote here is never replaced. A link in your Trash stays there. A full library brings its article text with it, so pages that have gone still read. Links only are fetched again.

Pictures are downloaded again afterward, from the addresses they first came from, and count towards your storage. They come back gradually: by default one article every 10 seconds, set by **Import spacing (seconds)** under **Admin settings → Fetching & images**. This needs the [scheduler](/docs/backups-and-scheduler/) or another queue worker. A picture that has gone stays missing, and the article still reads. Articles saved by an earlier version of Docket have no address for their inline images: open one and choose **Refresh article**. PDFs saved from links are downloaded again when **PDFs** is on. A restore never replaces the text already restored for one. An uploaded PDF keeps its text and details but says its file is missing; upload the same file again to attach it. If the file cannot be downloaded or has changed, the link keeps its text and shows why it has no PDF. Choosing **Refresh article** fetches what is at the address now, which can replace the text.

A restore on a hosted Docket names any part it does not offer and leaves it out.

Your preferences come back first, so reading times and feed limits follow them. A setting you have already changed stays as it is. An entry too large to read is left out and counted in the result.

If a whole export is bigger than a restore accepts, Docket says so beside the download.

## Large libraries

The page shows the largest file your server accepts: the smaller of PHP's `upload_max_filesize` and `post_max_size`. To raise it, increase both. A CSV file or a Pocket ZIP may be at most 20 MB. Hosted Docket has its own limit. For a bigger file on your own server, run these from Docket's folder:

```bash
php artisan docket:export /path/to/docket.zip
php artisan docket:import /path/to/docket.zip
```

`docket:export` writes the full library, or add `--links` for links only. Both leave out images, screenshots, page copies and PDFs; links only also leaves out article text, highlights, notes, emails and uploaded PDFs. It will not write over an existing file. `docket:import` reads a Docket export and the other formats below, apart from Pocket. For a Pocket ZIP or CSV, use `docket:import-pocket` instead. It is safe to run either again.

An export holds your whole library. Keep it somewhere private. It is not a replacement for [backups](/docs/backups-and-scheduler/), which include your account and settings.

## Bring links from another app

1. Under **Bring links from another app**, choose the app.
2. Follow the steps shown there to get your file.
3. Choose the **Export file** and **Import**.

| From | Upload | What arrives |
| --- | --- | --- |
| Pocket | The ZIP you saved, or a CSV from it | Links, tags, dates and archive state. Pocket has closed, so you need an export you already have. |
| Instapaper | CSV from its settings page | Check the columns Docket picks. Archive links arrive archived, Starred become favorites, other folders become lists. |
| Readwise Reader | **Export Library as CSV** | Titles, tags, dates and archived state. Shortlist and Feed become lists. Entries that came by email are skipped and counted. |
| Raindrop | HTML export | Collections become lists, nested ones named `Parent/Child`. |
| wallabag | JSON from **All articles** | Tags, archived and starred state, dates. |
| Omnivore | The export ZIP | Labels become tags; archived state, reading position, dates and highlights are kept where the export has them. Omnivore has closed, so you need an export you already have. |
| Linkwarden | JSON from **Export Data** (bookmarks HTML also works) | Names, tags, dates, collections as lists, pinned links as favorites. Descriptions become notes. |
| Karakeep | JSON export (bookmarks HTML also works) | Titles, tags, dates, archived state, lists and the notes on links. Text notes, files and smart lists are left out. |
| Browsers | Bookmarks HTML | Folders become lists; dates are kept where present. |
| Others | CSV | Docket asks which column holds what, a note included. |

Pocket's annotations are not imported. Highlights are imported from Omnivore only. A note arrives from Omnivore (on its highlights), Karakeep, Linkwarden or a CSV column. An imported note fills an empty note only, and is cut at 10,000 characters. Docket fetches each article again, and keeps the link even if the page has gone. Rows that are not web links are skipped.

A CSV whose first row already holds a link is read as having no header.

## Feeds

Choose an OPML file under **Import an OPML file**. See [Feeds](/docs/feeds/). Feeds need a self-hosted Docket.

## If an import stops

Without a working [scheduler](/docs/backups-and-scheduler/), the import runs while the page is open. Leave it until it finishes. If it fails part way, upload the same file again: links already imported are skipped. A large library is fetched gradually, which can take hours. Failed fetches can be retried from [Tools](/docs/tools/).
