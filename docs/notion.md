---
title: Send highlights to Notion
description: Keep one Notion page per article, with your highlights and note on it.
section: Connections
order: 4
---

This connection is in beta and has not been tested with a real account. Please [report problems](https://github.com/WebberZone/TheDocket/issues).

## Set it up

Notion calls the key an API token and the thing that holds it a connection. You need to be an owner of the workspace to make one.

1. Open Notion's [developer connections page](https://app.notion.com/developers/connections) and choose **New connection**.
2. Name it, choose **API token** as the authentication method and choose **Create connection**.
3. On its **Configuration** tab, copy the API token.
4. Choose the Notion page to put articles under. On that page, open the **•••** menu, choose **Connections**, then **Add connection**, and pick yours.
5. Copy the page's link.
6. In Docket, open **Settings → Highlights to apps** and open the **Notion** card.
7. Paste the **Integration token** and, in **Notion page to put articles under**, the page link. Choose **Connect**.

![The Notion card with its two fields](images/notion-card.png)

[Notion's instructions](https://developers.notion.com/guides/get-started/internal-connections).

## How it behaves

Docket makes a page for each article that has highlights or, while **Notes** is on, a note, and updates it every hour. A new page starts with the note. A note added after the page was made goes at the bottom, and a changed note is updated where it is. **Sync now** runs it at once. Changing the parent page sends everything again. Deleting a highlight or clearing a note in Docket leaves the copy in Notion.

## If something goes wrong

If **Connect** is refused, check the token and that the page lists your connection under **Connections**.

**Disconnect** removes the stored token.
