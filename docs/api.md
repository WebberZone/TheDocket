---
title: API and integrations
description: Create a Sanctum token and save links to Docket from scripts or other tools.
section: Reference
order: 1
---

## Create an API token

Open **Settings → Security**, enter a **Token name** under **API tokens**, choose **Create token** and copy it when shown. Docket stores only a hash of the token. You can revoke a token from Settings at any time.

## Save a link

Send a `POST` request to `/api/items` with a bearer token and JSON body:

```http
POST /api/items
Authorization: Bearer YOUR_TOKEN
Content-Type: application/json
```

```json
{
  "url": "https://example.com/article",
  "tags": ["research", "web"]
}
```

The `url` must use HTTP or HTTPS. `title`, `tags` and `note` are optional. Tags can be an array or a comma-separated string. The reply holds the item under `data`, and `created` is `false` when the link was already saved.

`note` is your own text about the link, up to 10,000 characters. On a link that already has one, it is added after a blank line, unless that text is already there. If the note, or both together, would be too long, the reply is `422` with the reason under `errors.note`, and nothing is saved. The reply's top-level `notes` is `true` when **Notes** is on. When it is `false`, a note you send is ignored. A reply never includes the note.

Each token may only do what it was made for. A token you create can save links, and only a token that may save can use `POST /api/items`. The token an AI assistant gets when you [connect it](/docs/assistants/) works only at `/api/mcp`. It reads, and saves and organizes if you allowed that.

A token with **Can read highlights and notes** ticked (**Can read highlights** while Notes is off) can also read your highlights, and while Notes is on your link notes, at `GET /api/highlights/notes`, which the [Obsidian script](/docs/obsidian/) uses.

## Bookmarklet and mobile sharing

The bookmarklet and Android PWA share target use your signed-in session and show a confirmation before saving. On iPhone and iPad, use the [Share to Docket guide](/docs/ios-shortcut/); it opens the same confirmation page in your browser and does not use an API token.

## Chrome and Firefox add-ons

The [browser add-on guide](/docs/browser-add-ons/) explains how to build the Chrome or Firefox add-on from source and connect it to your Docket site. The add-on uses this API endpoint and a dedicated token.
