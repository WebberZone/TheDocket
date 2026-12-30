---
title: AI assistants
description: Let an AI assistant search and read your Docket library, and save and organize links if you allow it.
section: Connections
order: 7
---

You can connect an AI app, such as Claude, ChatGPT or a coding app, to Docket, then ask it to find and read the links you saved. This is in beta. Claude Code has been connected, Codex sign-in has been tested, and ChatGPT on the web has saved and read links in a hosted test library. Gemini, Cursor, VS Code and the other apps have not been tried yet. Please [report problems](https://github.com/WebberZone/TheDocket/issues).

## Before you start

- What the assistant reads is sent to the company that makes it.
- Saved pages are other people's words. A page could try to mislead the assistant.
- Docket must be reachable from the internet over HTTPS. An app on your own computer, such as Claude Code, can also connect to a Docket that only your computer can reach.
- It is off to begin with. Switch on **AI assistants** under [**Settings → Features**](/docs/features/).

The server address is your Docket address followed by `/api/mcp`. **Settings → AI assistants** shows it.

## Connect with the setup prompt

For Claude Code, Codex, Grok Build, OpenCode, Cursor, VS Code and T3 Code:

1. Open **Settings → AI assistants** and choose **Copy setup prompt**.
2. Paste it into the app.
3. When your browser opens, sign in to Docket, confirm your password, choose an expiry and permission if available, then choose **Allow**.

No API key or token is needed. The prompt holds your Docket address and a link to the instructions the app follows, which your Docket serves at `/connect/prompt.md`.

## Connect Claude

1. In Claude, open **Customize → Connectors** and choose **Add custom connector**.
2. Paste the server address.
3. Choose **Connect**. Sign in to Docket, confirm your password and choose **Allow**.

## Connect ChatGPT

ChatGPT offers custom MCP servers on ChatGPT Business, Enterprise and Edu, on the web.

1. Open **Plugins**, choose the plus button, then **Add custom MCP server**.
2. Paste the server address. Docket provides its own icon automatically to apps that support MCP icon metadata. If ChatGPT asks for an icon separately, upload a square PNG of your install’s logo (256 × 256 pixels or larger is recommended, up to 10 KB).
3. Sign in to Docket, confirm your password and choose **Allow**.

## Connect Gemini

On a computer, open **Connectors** in Gemini, choose **+ Custom**, paste the server address, then sign in to Docket and choose **Allow**.

## What it can do

- Search your library. `#tag` asks for a tag and `-#tag` leaves one out.
- Read an article with its details, tags, lists, note and highlights. Very long articles are cut after 100,000 characters.
- List the links in your inbox, archive or favorites, or all of them.
- List your tags and lists.

Unless you allow more, it cannot save or change anything. It never sees links in the Trash. Your note on a link is left out while **Notes** is off.

## Save and organize

Assistants can only read until you switch on **Let assistants save and organize** under **Settings → AI assistants**. The switch permits write access, but each connection must also be individually approved to save and organize when connecting. Existing read-only connections stay read-only. Turning the switch off immediately blocks writing, even for connections with a write grant. Reconnect an assistant to grant or remove its write permission. With it on, an assistant can:

- Save a link. One you already saved moves back to the top of your inbox, even from the Trash.
- Add and remove tags, and add a link to a list you already have.
- Archive a link or move it back, and mark or unmark it as a favorite.
- Add to a link's note, after what is already there.
- Move a link to the Trash, where you can restore it for 30 days.

It can never delete anything for good or replace a note. It cannot add to a public list, add a tag that has a public feed, restore a shared link from the Trash, or move a shared link to it. [Rules](/docs/rules/) you set up still apply to what it saves, including ones that add to a public list.

A saved page could contain hidden instructions that trick the assistant into saving a web address with your notes or highlights in it. Docket would fetch that address, sending them to someone else. Leave saving off if you do not need it, and keep your app's permission prompts on.

## Disconnect

To end access to your library, open **Settings → Security → Devices & sessions** in Docket and choose **Disconnect** beside the assistant. This revokes its credentials, including its ability to renew access. Turning Docket off or disabling an assistant in a conversation is not the same as revoking a connection.

Remove or disconnect the app in the AI provider's own settings too. Their guides explain the current controls:

- [ChatGPT: connect and manage app accounts](https://help.openai.com/en/articles/20001494-connecting-and-managing-app-accounts-in-chatgpt) (disconnect an app account).
- [Claude: custom connectors](https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp) (remove a custom connector).
- [Claude Code: manage MCP servers](https://code.claude.com/docs/en/mcp#managing-your-servers).
- [Codex: manage MCP server configuration](https://learn.chatgpt.com/docs/cli/reference#codex-mcp).
- [VS Code: manage and troubleshoot MCP servers](https://code.visualstudio.com/docs/agents/run/manage-mcp-servers).

Disconnecting does not erase information already shared in conversations or saved by the AI provider. For that, use its own data and privacy controls.

A connection lasts until you disconnect it or the expiry chosen when it was approved. **Settings → Security** shows its current permission and expiry date. To change a connection’s expiry, reconnect it and disconnect the old connection. New connections use short-lived access tokens that compatible assistants renew automatically. Renewal does not extend the expiry you chose. A connection with a finite expiry must be authorized again after that date. If outgoing email is available, you can opt into a one-time expiry reminder when connecting. It is included in the daily email when expiry is less than a day away, or in the next daily email after expiry if the scheduled check was missed. Access-token renewals do not trigger emails. See **Settings → Security** for the connection's expiry and email preference; reconnect to change either. Existing connection expiry dates are not changed by the update; legacy connections can read, but need to be reauthorized to gain write permission.
