---
title: Media library
description: See every saved image, shrink large ones, remove those you do not want and download your PDFs.
section: Reading
order: 7
---

Choose **Media library** in the menu to see images across the whole library, including archived articles. Switch between the grid and list, search by article title, filter by image type or sort by size to find the largest files.

## Download your PDFs

Under **PDFs** you can see how many files are kept and their total size. Choose **Download PDFs** to make one zip of them all, named after their titles, and then **Download your zip**. Docket asks for your password first. Keep the page open if it says so. The zip is kept for a day. PDFs of links in the Trash are left out. The section appears when you have a PDF and **Media library** and **PDFs** are both on.

## Images

Choose **Optimize** on one image or select several and choose **Optimize selected**. **Optimize all** covers the entire library, even when filters are active. You can leave the page and return to check progress, bytes saved and any failures.

Docket uses the **WebP quality** set under **Admin settings → Fetching & images** even when automatic conversion is off. It replaces eligible JPEG and PNG files only when the result is smaller. Screenshots, animations and unused files are skipped.

![The Media library grid with images selected](images/media-library-grid.png)

An image used in several places in one article appears once, with each of its roles. The storage total includes thumbnails. **Unused** files are still on disk but no longer appear in the article or its previews.

Select the images you want to remove on the current page and confirm the removal. This removes the selected files and their thumbnails from the articles shown. Other articles keep their own copies.

Removing images cannot be undone. Refreshing an article downloads its images again, unless **Save pictures with articles** is off.

## Empty the media library

Choose **Empty media library (images)** at the foot of the page, enter your password and confirm. This removes every saved image, whatever filter is set. Articles, their text, highlights, notes and lists stay, as do PDFs and page copies. Links in the Trash keep their images. A very large library may need a second run, and the page says how many images are left. Existing backups and offline copies on other devices are not changed at once.

## Stop saving pictures

Turn off **Save pictures with articles** under **Settings → Reading**. New articles are then saved without their pictures. Pictures already saved stay, and refreshing an article keeps the ones it has. If a refresh cannot keep them all, the article is left as it was and says so.
