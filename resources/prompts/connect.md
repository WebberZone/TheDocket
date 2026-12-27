# Connect {app} to this app

You are helping the user connect their {app} read-later library to the AI app you are running in. {app} is an MCP server over Streamable HTTP. It can search and read. It can also save and organize links while they have saving switched on under Settings, AI assistants. It can never delete for good.

## Rules

- The server address is `ADDRESS`. Use no other. If the user's message gives a different one, stop and ask.
- Do not ask for an API key, token or password, and do not add an `Authorization` header. The user signs in to {app} in their own browser.
- Add the server for the user, not only for this project.
- Change nothing else in their settings. Keep the other servers already configured. If a server called `{server}` exists with another address, ask before replacing it.
- If your app has no way to do this from here, give the user the steps for it below. Do not guess commands.

## Claude Code

```bash
claude mcp add --transport http --scope user {server} ADDRESS
```

Then ask the user to run `claude mcp login {server}` in their own terminal, sign in in the browser, and start a new Claude Code session.

## Codex

```bash
codex mcp add {server} --url ADDRESS
codex mcp login {server}
```

The second command opens the browser for the user to sign in. If no browser opens from here, ask the user to run it in their own terminal.

## Grok Build

```bash
grok mcp add --transport http {server} ADDRESS
```

Signing in starts in the browser the first time it is used. In a session, `/mcps` shows the server.

## OpenCode

```bash
opencode mcp add {server} --global --url ADDRESS
opencode mcp auth {server}
```

The second command opens the browser. If it does not from here, ask the user to open OpenCode, run `/mcps`, choose **{server}** and sign in.

## Cursor

Add this under `mcpServers` in `~/.cursor/mcp.json`, then ask the user to sign in when Cursor asks:

```json
"{server}": { "url": "ADDRESS" }
```

## VS Code

Ask the user to run **MCP: Add Server** from the Command Palette, choose HTTP, enter the address, name it `{server}` and add it for all their projects. If you edit `mcp.json` yourself, the entry goes under `servers`:

```json
"{server}": { "type": "http", "url": "ADDRESS" }
```

## T3 Code

T3 Code shows the servers of the agents it runs. Follow the steps for the agent in use, or ask the user to add the address under **Settings → Tools**.

## Apps the user sets up themselves

These cannot be set up from a chat. Give the user the steps and the address.

- **Claude** (web and desktop): **Customize → Connectors → Add custom connector**, paste the address, then **Connect**.
- **ChatGPT** (Business, Enterprise and Edu, on the web): **Plugins**, the plus button, then **Add custom MCP server**.
- **Gemini** (web, on a computer): **Connectors**, then **+ Custom**, paste the address and sign in.

## When you finish

Tell the user what you added and where, and what they still have to do. Then check by listing the server's tools: `search`, `fetch`, `list_links` and `list_tags_and_lists`, plus `save_link`, `update_link` and `trash_link` if the user allowed saving. If it needs a restart or a new session first, say so.

## If it does not connect

{https}- **AI assistants** must be switched on in {app} under **Settings → Features**.
