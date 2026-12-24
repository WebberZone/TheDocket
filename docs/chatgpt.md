---
title: Use your ChatGPT account
description: Run Docket's AI buttons on the ChatGPT plan you already pay for. Beta, for self-hosted installs.
section: Connections
order: 2
---

Instead of an API key, you can sign in with ChatGPT so that summaries and tag suggestions use your own plan.

- It is in **beta**: a preview that may change.
- It is for **self-hosted** installs only.
- It is for **your own requests only**, and uses your plan's limits.
- Docket is independent of OpenAI.

## Sign in

1. Open **Settings → AI** and open the **ChatGPT account** card. Confirm your password if asked.
2. Choose **Sign in with ChatGPT**.
3. Choose **Open ChatGPT sign-in**, which opens in a new tab, and approve access. Keep the Docket tab open.
4. Your browser then shows "This site can't be reached". This is expected. The address it tried to open carries the sign-in result.
5. Copy the whole address from the address bar. It starts with `http://127.0.0.1`.
6. Paste it into **Address starting with http://127.0.0.1** and choose **Finish signing in**, within 15 minutes.
7. Choose **Use this service** if another one is in use.
8. Under **Model**, pick a model and choose **Save**. The card says **Needs attention**, and the buttons stay off your articles, until you do.

![The ChatGPT card waiting for the pasted address](images/chatgpt-finish.png)

**Switch workspace** signs in again with another workspace. **Manage access in ChatGPT** opens your account's access page. **Disconnect** removes the stored sign-in.

What is sent, the daily limit and the messages are the same as for [API keys](/docs/ai/#what-is-sent-and-limits). Treat the pasted address as private.

[Report a problem](https://github.com/WebberZone/TheDocket/issues).
