---
title: Save links
description: Add a link from Docket, your browser or your phone, and see what happens to it.
section: Saving
order: 1
---

## Save from inside Docket

1. Choose the **+** button on any page.
2. Paste the address into **Link URL**.
3. Add **Tags** and choose a list under **Add to list** if you want them. On a tag's page, that tag is already filled in. With [Notes](/docs/highlights/#add-a-note-to-a-link) on, you can type a note too.
4. Choose **Save link**.

![The Save a link dialog with an address pasted in](images/saving-links-quick-add.png)

The link appears in your **Inbox**. Docket then fetches the page and keeps a readable copy of the article with its images.

## Save from your browser or phone

Open **Browser and phone** in the menu. It has:

- **Desktop: bookmarklet**: drag **Save to Docket** to your bookmarks bar. On any page, select it to open a preview, then choose **Save link**.
- **Upload a PDF**: see [PDFs](/docs/pdfs/).
- **Browser extensions**: see [Browser add-ons](/docs/browser-add-ons/).
- **iPhone and iPad: Shortcut** and **Android: installed Docket app**: see [Share from your phone](/docs/ios-shortcut/).

![The Browser and phone page with the bookmarklet button](images/saving-links-capture.png)

Scripts can save links through the [API](/docs/api/). You can also [email a link to Docket](/docs/email-capture/) or [follow a feed](/docs/feeds/).

## What happens to a saved link

- Docket accepts `http` and `https` addresses. It refuses addresses on private networks.
- Saving a link you already have moves it back to the top of the Inbox. Its article, favorite mark and tags stay. A new note is added after the old one.
- Saving a link that is in the Trash restores it.
- [Rules](/docs/rules/) can add tags and lists as it is saved.

## If the article does not appear

- **Docket is fetching this article**: the fetch is queued. Check the scheduler under [Server settings](/docs/server-settings/).
- **Your link is saved**, with an error: choose **Keep as link** to keep the address alone, or **Try again** under **More**.
- **Link only**: the page looked like a front page, or you chose to keep it as a link. Use **Open the original**.

To fetch a page again later, open the article and choose **Refresh article**. A failed refresh keeps the copy you have.
