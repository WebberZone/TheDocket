---
title: Rules
description: Add tags and lists to new links automatically, like filters in your email.
section: Saving
order: 6
---

## Add a rule

1. Open **Settings → Rules**.
2. Choose what to look at: **domain is**, **title contains** or **address contains**.
3. Enter the **Text to match**.
4. Enter a tag, choose a list, or both.
5. Choose **Add rule**.

![The Rules settings tab with two rules](images/rules-list.png)

While you have no rules, the page offers examples you can start from.

## How rules match

- **domain is** matches that domain and its subdomains. `youtube.com` also matches `www.youtube.com`.
- **title contains** and **address contains** match any part, in any letter case.
- Rules run when a link is saved. A title rule runs once the title is known.

You can have up to 100 rules; the page shows how many are used. A server's owner can change the number in `config/docket.php` (`rules.max`, `0` for no limit).

**Apply to saved links** runs a rule over the links you already have. **Delete** removes the rule; tags and lists it added stay.
