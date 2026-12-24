---
title: Send highlights to Obsidian
description: Copy your Docket highlights and notes into an Obsidian vault, one note per article, with a small script that runs on your computer.
section: Connections
order: 5
---

Obsidian keeps its notes on your computer, which your Docket server cannot reach. A small script on that computer fetches your highlights instead. It is in beta and has not been tested with a real vault. The **Obsidian** card under **Settings → Highlights to apps** explains the same steps.

## What you need

- Node 18 or later on the computer that holds your vault.
- The `clients/obsidian-sync.mjs` file from the [Docket repository](https://github.com/WebberZone/TheDocket).
- An API token from **Settings → Security** with **Can read highlights and notes** ticked (**Can read highlights** while Notes is off). A token that can read highlights also reads link notes while Notes is on, including a token made before Docket had them.

![Creating an API token that can read highlights](images/obsidian-token.png)

## Run it

```bash
DOCKET_URL=https://docket.example DOCKET_TOKEN=your-token node obsidian-sync.mjs "/path/to/Vault/Docket"
```

It writes one note per article that has highlights or a note into that folder and rewrites those notes on each run, so keep your own writing in other notes and link to them. Nothing is ever deleted. To keep the folder up to date, run it on a schedule with your computer's task scheduler.

If something goes wrong, [report a problem](https://github.com/WebberZone/TheDocket/issues).
