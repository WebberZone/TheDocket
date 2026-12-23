---
title: Send highlights to Readwise
description: Copy your Docket highlights and notes to Readwise every hour.
section: Connections
order: 3
---

Readwise brings your highlights back to you to review. This connection is in beta and has not been tested with a real account. Please [report problems](https://github.com/WebberZone/TheDocket/issues).

## Set it up

1. Get your access token from [readwise.io/access_token](https://readwise.io/access_token) while signed in to Readwise.
2. In Docket, open **Settings → Highlights to apps** and open the **Readwise** card. Confirm your password if asked.
3. Paste the **Access token** and choose **Connect**.
4. Choose **Sync now** to send what you have.

![The Highlights to apps settings tab](images/readwise-settings.png)

## How it behaves

Docket sends new and changed highlights every hour, which needs the [scheduler](/docs/backups-and-scheduler/). It sends the quote, your note, the article's title and address, the time, and a link back to the highlight in Docket. Connecting a different account sends every highlight again.

Docket only sends. Deleting a highlight in Docket leaves the copy in Readwise.

**Disconnect** removes the stored token.
