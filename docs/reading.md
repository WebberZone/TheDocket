---
title: Read and manage saved articles
description: Use Docket's reader, adjust its appearance, save your place, and manage a link without leaving the article.
order: 3
---

## Open the reader

Choose a link in Inbox, Archive, Favourites, a tag or a list to open its saved article. Docket keeps the original address available near the article title. Use **Open the original** when you need the live page or when an article could not be fetched.

## Reader controls

- **Back** returns to the list you came from.
- **Archive this** moves a link out of the Inbox. On an archived article, **Move to Inbox** puts it back in the queue.
- **Favourite** marks a link you want to find again. A favourite can be in the Inbox or Archive.
- **Appearance** changes text size, typeface and reading theme. The light, sepia and dark themes affect the article reader only; they do not change the library pages. Docket remembers these choices in that browser.
- **Refresh article** fetches the article and its images again. The current saved copy remains available while it works; reload the reader after about a minute to check for the result.
- **Edit title, tags and lists** lets you organise the current link. A link can have several tags and belong to several lists.

## Browse the media library

Choose **Media library** in the sidebar to see images across the whole library, including archived articles. Switch between the grid and list, search by article title, filter by image type or sort by size to find the largest files.

Choose **Optimise** on one image or select several and choose **Optimise selected**. **Optimise all** covers the entire library, even when filters are active. You can leave the page and return to check progress, bytes saved and any failures.

Docket uses the WebP quality in Settings even when automatic conversion is off. It replaces eligible JPEG and PNG files only when the result is smaller. Screenshots, animations and unused files are skipped.

An image used in several places in one article appears once, with each of its roles. The storage total includes thumbnails. **Unused** files are still on disk but no longer appear in the article or its previews.

Select the images you want to remove on the current page and confirm the removal. This removes the selected files and their thumbnails from the articles shown. Other articles keep their own copies.

## Manage images

Open **Manage images** in the reader to see the images saved for this article and how much space they take up. The total includes list thumbnails. A file used in more than one place counts once.

Remove an individual image or choose **Remove all images** and confirm. Removing a file removes every use of it in this article, including its thumbnail. Your article text, reading position, tags and lists stay in place. Other articles keep their own copies.

Each device drops deleted images the next time it synchronises. Refreshing the article or capturing another screenshot can save images again.

## Reading position

Docket saves your position in the article and restores it when you return, including on another signed-in device. Progress is sent while you read and when you leave the page. If you are offline, the browser queues the latest position and sends it when the connection returns.

## Offline reading

Docket keeps the newest readable Inbox articles and their saved images on each device. See [Offline reading](/docs/offline-reading/) for setup and limits.

Links inside an extracted article open in a new browser tab. Docket adds `noopener noreferrer nofollow` to those links for safety and privacy.

## Highlights and notes

Select text in the saved article and choose **Highlight**, or **Highlight with note**. With a keyboard, select with your browser's caret browsing and press `h`. Highlights are listed below the article, where you can add or edit a note, jump to the passage or delete it.

Each highlight remembers its words and a little of the text around them, so it stays after **Refresh article**. If the passage has gone, or Docket cannot tell which of several matches it was, the highlight stays in the list and nothing is marked.

Adding and editing highlights needs a connection. An offline copy shows the highlights it had when it was last synced. Highlights go to the Trash with their article and are removed when it is deleted for good. The JSON export includes them.

To take them to a notes app, choose **Download as Markdown** below an article, or **Download highlights as Markdown** on **Import & export** for one file with every article.

## Reading PDFs

Docket reads the text of a PDF after saving it. You can then search, highlight and listen to the text, and **Open the PDF** shows the file itself. If there is no text, the page says why.

These are limits of reading PDFs:

- Scanned pages without a text layer have no searchable text.
- Arabic text may come out in the wrong order, so search and highlighting may not work for it.
- Text quality depends on the program that made the PDF.
- Text needs either `pdftotext` or PHP's GD extension. Without them PDFs still save and open.
- Very large or password-protected files are not read, and only the first million characters of a long one are kept.

`pdftotext` is found automatically. Set `DOCKET_PDFTOTEXT` in `.env` to its path if it is somewhere unusual.

## Listen to an article

Choose **Listen** above an article to have it read aloud. You can pause, stop, and change the speed or voice. Docket remembers your place in each article in that browser.

Only voices installed on your device are offered, so the article is not sent to a speech service. If **Listen** says there are no voices, add one in your device's speech settings.
