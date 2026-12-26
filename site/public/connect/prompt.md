# Connect a Docket library to this app

You are helping the user connect their Docket read-later library to the AI app you are running in. Docket is an MCP server over Streamable HTTP. It can only search and read: it cannot save, change or delete anything.

## Rules

- Use only the server address in the user's message. It ends in `/api/mcp`. If there is none, ask for it. They find it in Docket under **Settings → Claude and ChatGPT**.
- Do not ask for an API key, token or password, and do not add an `Authorization` header. The user signs in to Docket in their own browser.
- Add the server for the user, not only for this project.
- Change nothing else in their settings. Keep the other servers already configured. If a server called `docket` exists with another address, ask before replacing it.
- If your app has no way to do this from here, give the user the steps for it below. Do not guess commands.

In the commands below, replace `ADDRESS` with the server address.

## Claude Code

```bash
claude mcp add --transport http --scope user docket ADDRESS
```

Then ask the user to run `/mcp`, choose **docket** and sign in.

## Codex

```bash
codex mcp add docket --url ADDRESS
codex mcp login docket
```

The second command opens the browser for the user to sign in.

## Grok Build

```bash
grok mcp add --transport http docket ADDRESS
```

Signing in starts in the browser the first time it is used. In a session, `/mcps` shows the server.

## OpenCode

```bash
opencode mcp add docket --url ADDRESS
opencode mcp auth docket
```

## Cursor

Add this under `mcpServers` in `~/.cursor/mcp.json`, then ask the user to sign in when Cursor asks:

```json
"docket": { "url": "ADDRESS" }
```

## VS Code

Ask the user to run **MCP: Open User Configuration**, then add this under `servers`:

```json
"docket": { "type": "http", "url": "ADDRESS" }
```

## T3 Code

T3 Code shows the servers of the agents it runs. Follow the steps for the agent in use, or ask the user to add the address under **Settings → Tools**.

## Apps the user sets up themselves

These cannot be set up from a chat. Give the user the steps and the address.

- **Claude** (web and desktop): **Customize → Connectors → Add custom connector**, paste the address, then **Connect**.
- **ChatGPT** (Business, Enterprise and Edu, on the web): **Plugins**, the plus button, then **Add custom MCP server**.
- **Gemini** (web, on a computer): **Connectors**, then **+ Custom**, paste the address and sign in.

## When you finish

Tell the user what you added and where, and what they still have to do. Then check by listing the server's tools: `search`, `fetch`, `list_links` and `list_tags_and_lists`. If it needs a restart or a new session first, say so.

## If it does not connect

- Claude and ChatGPT on the web need a Docket that is reachable from the internet over HTTPS.
- **Claude and ChatGPT** must be switched on in Docket under **Settings → Features**.
