---
title: API and integrations
description: Create a Sanctum token and save links to Docket from scripts or other tools.
order: 6
---

## Create an API token

Open **Settings → API tokens**, create a token with a recognisable name and copy it when shown. Docket stores only a hash of the token. You can revoke a token from Settings at any time.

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

The URL must use HTTP or HTTPS. Tags are optional and can be supplied as an array or a comma-separated string. A URL already saved in Docket is de-duplicated and returned as the existing item.

## Bookmarklet and mobile sharing

The bookmarklet and Android PWA share target use your signed-in session and show a confirmation before saving. On iPhone and iPad, use the [Share to Docket guide](/docs/ios-shortcut/); it opens the same confirmation page in your browser and does not use an API token.

## Chrome and Firefox add-ons

The Chrome and Firefox add-ons are coming soon. The [browser add-on guide](/docs/browser-add-ons/) explains how to connect one to your own Docket site when the store listings are approved. The add-on uses this API endpoint and a dedicated token.
