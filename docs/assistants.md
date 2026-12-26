---
title: Claude and ChatGPT
description: Let an AI assistant search and read your Docket library. It cannot change anything.
section: Connections
order: 7
---

You can connect Claude or ChatGPT to Docket, then ask it to find and read the links you saved. This is in beta, and has not been tried with a real Claude or ChatGPT account yet. Please [report problems](https://github.com/WebberZone/TheDocket/issues).

## Before you start

- What the assistant reads is sent to the company that makes it.
- Saved pages are other people's words. A page could try to mislead the assistant.
- Docket must be reachable from the internet over HTTPS. An app on your own computer, such as Claude Code, can also connect to a Docket that only your computer can reach.
- It is off to begin with. Switch on **Claude and ChatGPT** under [**Settings → Features**](/docs/features/).

The server address is your Docket address followed by `/api/mcp`. **Settings → Claude and ChatGPT** shows it.

## Connect Claude

1. In Claude, open **Settings → Connectors** and choose **Add custom connector**.
2. Paste the server address.
3. Choose **Connect**. Sign in to Docket, confirm your password and choose **Allow**.

## Connect ChatGPT

ChatGPT offers custom MCP servers on ChatGPT Business, Enterprise and Edu, on the web.

1. Open **Plugins**, choose the plus button, then **Add custom MCP server**.
2. Paste the server address.
3. Sign in to Docket, confirm your password and choose **Allow**.

## What it can do

- Search your library. `#tag` asks for a tag and `-#tag` leaves one out.
- Read an article with its details, tags, lists, note and highlights. Very long articles are cut after 100,000 characters.
- List the links in your inbox, archive or favorites, or all of them.
- List your tags and lists.

It cannot save, change or delete anything. It never sees links in the Trash. Your note on a link is left out while **Notes** is off.

## Disconnect

Open **Settings → Security → Devices & sessions** and choose **Disconnect** beside the assistant. The connection lasts until you do.
