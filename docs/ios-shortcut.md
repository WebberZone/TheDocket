---
title: Share from your phone
description: Save from the share sheet on iPhone, iPad and Android, with a preview before anything is saved.
section: Saving
order: 3
---

## Before you start

Your Docket site must use HTTPS and be reachable from your iPhone or iPad. The Shortcut uses Apple’s Shortcuts Storage actions, available on iOS 27 or iPadOS 27 and later. It opens Docket in your browser and uses your normal sign-in session. It does not need an API token and is separate from installing Docket as a Home Screen web app.

## Install the Shortcut

1. In Docket on your iPhone or iPad, open **Browser and phone**.
2. Tap **Share to Docket** and choose **Shortcuts** in the share sheet. If Shortcuts is not offered, [download Share to Docket](https://thedocket.uk/downloads/Share%20to%20Docket.shortcut) and open the file in Shortcuts.
3. Add the Shortcut. The first time you run it, enter your Docket site’s HTTPS address, such as `https://read.example.com`. Include any subdirectory your Docket uses, but do not add `/share`, a query string or a fragment.
4. In the Shortcuts app, open the Shortcut’s details and make sure **Show in Share Sheet** is enabled.

The shared file contains no personal Docket address or credentials. The first-run prompt stores the address as `docket_url` in the Shortcut’s Storage. With Shortcuts iCloud sync enabled, stored values can sync across your Apple devices. If you share several links at once, the first link is opened for review.

![The iPhone and iPad section of Browser and phone, on a phone](images/ios-shortcut-install.png)

## Save a page

In Safari, tap **Share**, choose **Share to Docket**, then review the confirmation page. **Save link** adds the link to your Inbox; **Cancel** returns to Docket without saving. Opening the preview by itself never saves anything. If you need to sign in, Docket returns you to the same preview after login.

If the shared input contains no valid HTTP or HTTPS link, the Shortcut explains the problem and stops without opening a preview. The preview displays the URL Docket will save, including its query string.

## Correct a saved address

If the Shortcut remembers a valid but incorrect address, change only its saved value:

1. In the Shortcuts app, open the **Share Sheet** collection. On iPad it is in the sidebar; on iPhone it is on the Shortcuts screen.
2. Tap **…** beside **Share to Docket**, then choose **Details**.
3. In the **Details** sheet (the one with **Show in Share Sheet**), tap **Storage**, then **docket_url**.
4. Replace the URL value with your correct HTTPS Docket address, for example `https://read.example.com`. Leave the stored name `docket_url` unchanged. Do not change the blue `docket_url` key in the **Get Stored Content** action; edit or delete the saved value in **Storage** instead. To reset it, open that entry and tap its red **Delete** button; the next run asks for the address again.
5. Return to Safari, tap **Share**, and choose **Share to Docket**. This Safari share sheet runs the Shortcut; the Shortcuts **Share Sheet** collection above is where you edit its saved address.

You do not need to reinstall the Shortcut. If the address is invalid, the Shortcut clears it and asks again on the next run. Apple describes the [Share Sheet collection](https://support.apple.com/guide/shortcuts/intro-to-shortcuts-apdf22b0444c/10.0/ios/27) and demonstrates editing stored values in its [Shortcuts Storage session](https://developer.apple.com/videos/play/wwdc2026/310/). **Show in Share Sheet** is a landmark in **Details**; you do not need to change that toggle for address recovery.

## Android

On Android, install your Docket site as a PWA from Chrome using **Install app** or **Add to Home screen**. From another app, share a page and choose **Docket**. Docket opens the same confirmation page; choose **Save link** or **Cancel**. This uses your signed-in session and needs no API token or separate Shortcut.
