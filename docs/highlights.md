---
title: Highlights and notes
description: Mark passages, add notes and take them to the apps you use.
section: Reading
order: 2
---

![An article with a highlighted passage and its note](images/highlights-reader.png)

## Add a note to a link

A note is your own text about a whole link, apart from the notes on highlights. In the reader, choose **Add a note** or **Edit note**, then **Save note**. You can also type one as you save: in the **+** dialog, under **Add a note** on a list page, on the page the bookmarklet and phone sharing open, in the [browser add-on](/docs/browser-add-ons/) or through the [API](/docs/api/).

Search looks through notes, and a link with a note shows a **Note** label in lists. A note holds up to 10,000 characters. Saving a link you already have adds the new note after the old one and never replaces it. If the two together would be too long, nothing is saved and you are told.

To hide notes, switch off **Notes** under [Settings → Features](/docs/features/). Nothing is deleted.

## Highlight a passage

Select text in the saved article and choose **Highlight**, or **Highlight with note**. With a keyboard, select with your browser's caret browsing and press `h`. Highlights are listed below the article, where you can add or edit a note, jump to the passage or delete it. Select a highlight in the text to see its note or delete it without leaving your place. Search finds an article by the notes on its highlights.

Each highlight remembers its words and a little of the text around them, so it stays after **Refresh article**. If the passage has gone, or Docket cannot tell which of several matches it was, the highlight stays in the list and nothing is marked.

Adding and editing highlights needs a connection. An offline copy shows the highlights it had when it was last synced. Highlights and notes go to the Trash with their article and are removed when it is deleted for good. A full library export includes them.

## Download your highlights and notes

Choose **Download as Markdown** under an article's highlights, or under its note if it has no highlights. For one file with every article, choose **Highlights and notes (Markdown)** on **Import & export**. With Notes off, it is **Highlights (Markdown)** and holds highlights only.

## Send highlights to other apps

Set up one or more under **Settings → Highlights to apps**. All are in beta and have not been tested against real accounts: please [report problems](https://github.com/WebberZone/TheDocket/issues).

- [Readwise](/docs/readwise/)
- [Notion](/docs/notion/)
- [Obsidian](/docs/obsidian/)

They receive your link notes as well as your highlights while **Notes** is on. Clearing a note does not remove it everywhere:

- Readwise and Notion keep their copy.
- Obsidian: if the article still has highlights, the next run rewrites its file without the note. If it has none, the old file stays as it is.
