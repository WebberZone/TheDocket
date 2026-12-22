---
title: Save and organise links
description: Save from the app, bookmarklet, phone share sheet or API, then use status, favourites, tags, lists and saved views to organise links.
order: 2
---

## Save a link

Paste a web address into the save form, or use the bookmarklet, Android PWA share target, iPhone/iPad Shortcut, or API. You can also [build the Chrome or Firefox add-on](/docs/browser-add-ons/) for local testing while store listings are pending. Docket accepts HTTP and HTTPS links. It checks the address before fetching, then stores the extracted article on your server. Android sharing and the Apple Shortcut use your signed-in session and show a confirmation before saving. See [the iPhone and iPad guide](/docs/ios-shortcut/) for setup.

Open a saved article and choose **Refresh article** to fetch its latest readable copy and images again. A failed refresh keeps the previous saved copy available; the reader displays a notice until a later refresh succeeds.

New links appear in **Inbox**. Saving a link already in Docket moves it back to the top of the Inbox and keeps its saved article, favourite and tags.

## What the navigation means

- **Inbox** is your working queue. Links stay there until you archive them; opening or reading a link does not remove it.
- **Archive** contains links you have finished with or want out of the queue. You can move them back to the Inbox.
- **Favourites** is a marker for links you want to prioritise or keep close. A favourite can be in your Inbox or Archive.
- **Tags** are labels such as `WordPress`, `Laravel` or `research`. A link can have several tags.
- **Lists** are named collections such as `WordPress project`. A link can belong to several lists. Use tags for cross-cutting labels and lists for collections you want to browse together.

## Manage links

Open a saved item to read it, change its title or tags, add it to lists, mark it favourite, archive it, or delete it. The list pages support sorting, searching and bulk actions. Deleting a list does not delete the links in it.

Deleting a link moves it to the **Trash**. Choose **Undo** straight away, or restore it later from the Trash screen. Saving the same link again also restores it. Links left in the Trash for 30 days are removed for good with their stored images; **Delete for good** and **Empty Trash** remove them sooner. Exports do not include trashed links.

## Search

Search matches saved metadata and extracted article text. Use the sort control to order results by relevance, newest, oldest or article length.

## Saved views

Saved views are named, reusable filters over the library. Create one from **Saved views** in the navigation, choose Inbox, Archive or any state, and optionally filter by search terms, maximum reading time, tags and source. Choose a sort order, then create the view. Its results update automatically as links are saved, archived, retagged or otherwise changed. A maximum reading time excludes links whose reading time is unknown.

Open a saved view from the navigation. Use the list search box to refine its results temporarily; the saved search terms remain part of its definition. Edit a view to change its name or filters, or delete it. Saved views never move or change links. Reading lists remain manually curated collections, and tags remain labels shared across the library.
