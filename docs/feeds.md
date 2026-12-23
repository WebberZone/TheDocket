---
title: Feeds
description: Follow a site's feed so its new articles arrive in your Inbox.
section: Saving
order: 5
---

Follow an RSS or Atom feed and Docket saves each new entry to your Inbox. It is for reading later, not a full feed reader: there is no separate unread list per feed. Feeds need a self-hosted Docket and the [scheduler](/docs/backups-and-scheduler/). Hosted Docket does not offer them, and a restore there leaves them out.

## Follow a feed

1. Open **Feeds**.
2. Enter the **Feed address**.
3. To save some existing entries too, set **Existing entries to save** (up to 20).
4. Choose **Follow**.

![The Feeds page with two followed feeds and the usage bars](images/feeds-list.png)

Docket checks each feed about once an hour. It saves at most 20 entries from one feed at each check. A feed that keeps failing is checked less often, and its last error shows beside it. **Unfollow** stops following; links already saved stay.

## Limits

The bars at the top show how much of each limit is used.

| Limit | Default | Set it under |
| --- | --- | --- |
| Feeds you can follow | 100 | **Admin settings → Fetching & images** |
| New articles from feeds a day | 25 | the same tab |
| Articles from feeds kept | 1000 | the same tab |

`0` means no limit. Entries left out by a limit are skipped and are not saved later, so no backlog builds up. Articles in the Trash count towards the number kept. Nothing is deleted to make room.

## Move your subscriptions

Under **Move your subscriptions**, choose your **OPML file** and **Import**. OPML is the file most feed readers export. The feeds are added. Articles they published before today are not saved, and folders in the file are ignored. **Download your feeds as OPML** takes your list elsewhere. You can also do both on **Import & export**.
