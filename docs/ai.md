---
title: AI summaries and tag suggestions
description: Connect an AI service with your own key and use two buttons on every article.
section: Connections
order: 1
---

AI adds **Generate summary** and **Suggest tags** to each article. Nothing runs by itself. You pay the service you choose for what you use.

All AI connections are in beta. Those that use an API key have not been tested with real accounts. Please [report problems](https://github.com/WebberZone/TheDocket/issues).

## Set it up

1. Open **Settings → AI**. If the tab is missing, switch on **AI** under [**Settings → Features**](/docs/features/).
2. Under **Choose your AI service**, open a card. Confirm your password if asked.
3. Paste the **API key** and choose **Connect**. Docket checks the key before storing it, encrypted.
4. Choose **Use this service** if another one is in use.
5. Pick a model and choose **Save**. **Refresh** reloads the list. OpenRouter has no model to start with, so its card says **Needs attention** until you pick one.
6. Choose **Test**. It sends one tiny request, which the service may charge a trivial amount for.

![The AI settings tab with the service cards](images/ai-settings.png)

## Get a key

A key is a password for programs. Copy it when it is shown, as services show it only once.

### Anthropic (Claude)

1. Sign in to the [Claude Console](https://platform.claude.com/).
2. Open the [API keys page](https://platform.claude.com/keys/api-keys).
3. Choose **Create key**. If other ways to connect are offered first, choose **Somewhere else**.
4. Name it and copy it.

[Anthropic's instructions](https://platform.claude.com/docs/en/get-api-key).

### OpenAI (GPT)

1. Open the [API keys page](https://platform.openai.com/api-keys). OpenAI asks you to verify a phone number first.
2. Choose **Create an API Key** and copy it.

[OpenAI's instructions](https://developers.openai.com/api/docs/quickstart). This is separate from a ChatGPT subscription: for that, see [ChatGPT account](/docs/chatgpt/).

### OpenRouter

1. Open the [OpenRouter keys page](https://openrouter.ai/keys).
2. Create a key. Give it a name and set a credit limit, so a leaked key cannot spend your whole balance.

[OpenRouter's instructions](https://openrouter.ai/docs/api-reference/authentication). OpenRouter passes your text on to the company that hosts the model you choose.

### xAI (Grok)

1. Open the [xAI API keys page](https://console.x.ai/team/default/api-keys).
2. Create a key and copy it. Your account needs credits before requests work.

[xAI's instructions](https://docs.x.ai/docs/tutorial).

## Use it

Open an article and choose **Generate summary** or **Suggest tags**. Pick the tags you want and apply them. **Generate summary again** replaces the summary.

![An article with a summary and suggested tags](images/ai-article.png)

## What is sent, and limits

When you press a button, the article's title and saved text, up to 40,000 characters, go to the service you chose. For tags, the names of your tags go too. Nothing is sent at any other time.

Docket allows 50 AI requests a day.

## If something goes wrong

| Message | What to do |
| --- | --- |
| The AI service rejected the API key. | Paste a new key. |
| Your account with the AI service is out of credit. | Add credit with the service. |
| The AI service is busy. Try again later. | Wait and try again. |
| Today's limit for AI requests has been reached. | Try tomorrow. |

## Turning it off

Switch off **AI is on**, or **Disconnect** a card to delete its key. Summaries you made stay on their articles.
