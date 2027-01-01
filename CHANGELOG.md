# Changelog

All notable changes to this project are documented in this file, in the
Keep a Changelog format. This file is the single source for release
notes: the release workflow extracts a version's section from it
(`tools/release-notes.sh`). It never ships in the release zip.

## [0.32.0] - 2027-01-01

### Added

- A `docket.brand.copyright` filter, so add-ons can set the copyright line on the sign-in pages.
- A search that finds nothing tries close spellings of the words it did not know.
- “Select all matching” in lists applies a bulk action to up to 900 links across pages.
- Line width and line spacing controls in the reader.
- Charts and diagrams drawn as self-contained inline SVG are kept in the reading copy. Where a chart cannot be shown, a note links to the original page.

### Fixed

- Pictures that a page loads late are now saved with the article.
- A link that finishes fetching after a few minutes now updates in the list, picture included, without a reload.
- Screenshot thumbnails show the top of the page.
- New thumbnails of pictures show the whole picture.
- Delete sits apart from the other actions.
- The screenshot preview in the reader is closed above an article, so the text starts on the first screen.

## [0.31.1] - 2026-12-31

### Changed

- Settings → Reading says that articles kept for offline reading use data, and links to the guide.

### Fixed

- A new service worker now reaches the browser after an update, even behind Cloudflare or another proxy that keeps the old file.

## [0.31.0] - 2026-12-31

### Added

- An article starts loading when the pointer rests on its link or a finger touches it, so it opens sooner. It counts as read only once you open it.
- Saved images carry their size, so the reader returns to your place more accurately. Articles saved earlier gain it when next opened.
- Archive, favorite and delete in the lists happen at once, without reloading the page, with Undo for archive and delete.
- Archiving a single link now offers Undo.
- Press `u` to undo an archive or delete.
- A command palette, opened with Cmd+K or Ctrl+K, goes to any page and runs the actions of the current screen. Add-ons change it with the `docket.commands` filter.
- Buttons show when they are pressed, a form cannot be sent twice, and a thin bar appears when a page is slow to load.

## [0.30.1] - 2026-12-31

### Fixed

- With **Save pictures with articles** off, articles no longer show broken image boxes where pictures would be.

## [0.30.0] - 2026-12-31

### Added

- Settings → Security shows a sign-in history: sign-ins and wrong passwords or codes from the past 30 days.

## [0.29.1] - 2026-12-30

### Security

- Updated four bundled libraries with published security advisories: masterminds/html5, egulias/email-validator, league/commonmark and nette/utils.

## [0.29.0] - 2026-12-30

### Added

- Settings → Reading has a **Save pictures with articles** switch. Turning it off keeps the pictures already saved.
- The reader’s More menu can remove all of an article’s images.
- The Media library can be emptied of images, after you enter your password.

### Removed

- The browser add-on’s source is no longer part of Docket. It is coming to the browser stores for Chrome, Edge and Firefox.

### Fixed

- Removing an article’s last image no longer removes its caption.
- Long articles with many headings and links, such as many on Wikipedia, are no longer saved without their text.

## [0.28.1] - 2026-12-30

### Fixed

- The scheduler no longer logs a failure every hour when there is no daily email to send.

## [0.28.0] - 2026-12-30

### Added

- Light, sepia and dark themes for the whole app. By default Docket follows your device; choose one in the reader or under **Settings → Reading**. This replaces the reader’s separate theme.
- A **Time zone** setting under **Settings → Reading**.
- Install folder add-ons from ZIP files, check for their updates in Tools, and turn on automatic updates for each one. Docket updates keep installed add-ons.
- Rename lists, and add several links to a list at once.
- Undo a bulk archive, search the Trash, and restore or delete several trashed links at once.
- Search results show the passage that matched.
- **Views** in the menu, tag sorting with an unused-only filter, **Retry all** on the dashboard and a “page not found” screen.
- Edit and delete from the reader’s **More** menu, and act on a highlight where it is in the text.

### Changed

- Times are now stored in UTC. Updating converts your existing times once, from the `APP_TIMEZONE` value in `.env`, so leave that value alone until the update is done.
- Dates, reminders, the daily email, backups and spreadsheet exports follow your chosen time zone, and imported dates with no time zone are read in it.
- AI assistant connections have their own write permission and a choice of expiry, with short-lived credentials that renew securely. Existing connections keep reading, but must reconnect to gain write permission. You can ask for an email when a connection expires.
- AI assistants connect through Laravel MCP, which supports the current protocol and older clients, and shows your install’s name and icon.
- Merging tags and deleting a rule ask first, and confirmation buttons say what they do.
- The System health card counts problems, and add-on switches save as soon as you change them.
- Lists and the reader update by themselves when a fetch or PDF text finishes.
- The Browser and phone page shows your address to copy, puts phone instructions first on a phone and no longer lists unreleased extensions.
- Settings and usage limit checks use fewer database queries.

### Fixed

- Muted and error text is darker in the light theme and now meets WCAG AA contrast.
- Settings and public lists no longer scroll sideways on a phone.
- The “forbidden”, “page expired”, “too many requests” and “server error” screens are now styled like the rest of the app.
- Saving a link no longer treats a bare search term as a web address.
- Wikipedia page furniture and repeated titles are left out of saved articles, and footnote links stay in the reader. Use **Refresh article** on one you saved earlier to apply this.
- Fetch failures are explained in plain words, a saved page with no article text is no longer reported as not fetched, and save messages match what happened.
- Every page has its own browser tab title, and going past the end of a list returns to its last page.
- Layout problems with floating buttons, the skip link, phone toolbars and file pickers, lost selections and filters, the tag keyboard shortcut and unclear empty or filtered views.

## [0.27.1] - 2026-12-27

### Fixed

- A rebranded install shows its own name on the **Browser and phone** page, on the downloaded iPhone Shortcut and in the Shortcut's prompts.

## [0.27.0] - 2026-12-27

### Changed

- The AI assistant setup instructions are served by your own install, with its name and address, instead of from thedocket.uk.

## [0.26.0] - 2026-12-27

### Changed

- **Let assistants save and organize** under **Settings → AI assistants** is now the only control. It applies to every connected assistant, and the tick box on the sign-in page is gone.

## [0.25.5] - 2026-12-27

### Changed

- **Open the original** sits in the reader's row of buttons, beside Listen.

## [0.25.4] - 2026-12-27

### Added

- The reader shows an **Open the original** button under the title.

## [0.25.3] - 2026-12-27

### Fixed

- An action taken in the reader, such as capturing a screenshot preview, could show a page of raw data instead of returning to the article.

## [0.25.2] - 2026-12-27

### Fixed

- The messages about a waiting screenshot no longer say it takes about a minute.

## [0.25.1] - 2026-12-27

### Changed

- A screenshot capture that Cloudflare refuses because of its limits now waits and tries again, after the wait it asks for or after midnight UTC, instead of being skipped. Other failures are still skipped.
- Hosted installs take screenshots with the service's Cloudflare account and interval, set in its config, and do not show the Screenshots settings.

## [0.25.0] - 2026-12-27

### Added

- AI assistants can save and organize, if you switch on **Let assistants save and organize** under **Settings → AI assistants** and allow it when you connect: save links, add and remove tags, add to lists, archive, favorite, add to notes and move links to the Trash. They never delete for good, and apart from rules you set up, publish nothing.
- Screenshot previews have their own queue, so they no longer hold up article fetches, and are spaced 10 seconds apart to suit Cloudflare's free plan. Change this under **Settings → Screenshots**. If you run your own queue worker, add one for `--queue=screenshots`.

### Fixed

- A screenshot preview that cannot be captured, for example when Cloudflare says to slow down, is skipped instead of filling the failed jobs list.
- A connected coding app, such as Claude Code or Codex, is listed by its own name under Settings → Security instead of as "A coding app".

## [0.24.0] - 2026-12-27

### Added

- **AI assistants** (Settings → Features, off to begin with): connect an AI app so it can search and read your library. It cannot change anything, and what it reads is sent to its maker. Copy the setup prompt into Claude Code, Codex or another coding app and it connects itself, or add the server address in Claude, ChatGPT or Gemini. No API key is needed. It is in beta; Claude Code has been connected and Codex sign-in has been tested.
- Search finds links by their tags. Type `#recipes` to see only links with that tag, `#recipes #quick` for links with both, and `-#work` to leave a tag out. Put a tag of several words in quotes: `#"slow reads"`.
- A **Find a tag** box on the Tags page.
- **Copy every new page**, under Admin settings → Fetching & images. Turn it off to keep only the page copies you ask for from an article's More menu.
- A **Storage** page in the menu shows what takes up space and lists your largest links, with buttons to empty the Trash and delete all page copies.
- A browser add-on can connect from Microsoft Edge under its own name.

## [0.23.6] - 2026-12-26

### Security

- Update two bundled libraries with published security notices: Carbon (dates, 3.17.0) and PKI Framework (used by passkeys, 1.7.0). In both, specially made input could keep the server busy.

## [0.23.5] - 2026-12-26

### Fixed

- **View the update** on the update notice opens the new version with its **Install update** button, instead of a Tools page that only repeated the notice.
- While an update is being installed, other open pages say so and link to its progress, and **Check for updates** opens that progress instead of offering the same version again.
- Pages opened in the middle of an update show a "being updated" page that tries again by itself, instead of a bare error. That page no longer depends on the files being replaced.

## [0.23.4] - 2026-12-26

### Changed

- The **Save a link** window labels each field, so you can still tell them apart once they are filled in.

### Fixed

- On a phone, the round add button no longer covers **Highlight with note** when you select text.
- The save form above your links no longer cuts off its link field on tablets and small laptops, and the prompt for adding tags fits on a phone.

## [0.23.3] - 2026-12-24

### Fixed

- **Suggest tags** no longer suggests tags the article already has.
- **Add chosen tags** says so when no tag is ticked, instead of doing nothing.

## [0.23.2] - 2026-12-24

### Changed

- Choose an AI service or model, or turn off a public list or feed, without confirming your password. Connecting a service, changing a key, turning sharing on and exporting still ask for it.

## [0.23.1] - 2026-12-24

### Fixed

- Say on the AI service's card when a model still has to be chosen. The card said **Connected** while the buttons were missing from articles, which happened with a ChatGPT account and OpenRouter.

## [0.23.0] - 2026-12-24

### Added

- Add **Notes**: your own note on any saved link, written in the reader or as you save, and found by search. Saving a link again adds to its note and never replaces it. It can be switched off under **Settings → Features**.
- Search the notes on highlights too.
- Add a **Search** box to the menu, to search every saved link from any page.
- Include link notes in the full library export and restore, the Markdown download, Readwise, Notion and Obsidian, and imports from Karakeep, Linkwarden and CSV. A token that can read highlights also reads link notes.
- Take an optional `note` on `POST /api/items`, and add a **Save note** box to the browser add-on after it saves a page.
- Add filters and actions (`App\Services\Hooks`) so an add-on package can add menu items, notices above the page, sections on the Profile page and a footer on shared lists. Nothing changes without one.
- Add the `docket.brand.*` filters, so an add-on can replace Docket's name, logo, icons, colors and help links with its own.
- Add **Settings → Features**: turn off the parts of Docket you do not use. Nothing is deleted.
- Add icons and colors to the main menu entries, page headings and Dashboard, and a due-reminders card on the Dashboard.
- Add a **Remind me** bell to every link and to the reader, with Tomorrow, This weekend, Next week and Pick a date.
- Add a grid view to Inbox, Archive, Favorites, tags, lists, saved views and search. Each browser remembers its choice.
- Add a **Views** menu beside search, with **Save this view**. A view can now hold Favorites or a list.
- Add a **Guide** link to the heading of each screen and Settings tab.
- Add connection cards for outside services, each showing whether it is connected. A key or token is checked with the service before it is stored.
- Add limits for feeds: new articles a day, articles saved from feeds that are kept, and feeds followed (**Admin settings → Fetching & images**). The **Feeds** page shows how much of each is used.
- Choose how many existing entries to save when you follow a feed (none unless you say).
- Add a **Full library** export: a zip with your links and settings, article text, highlights and AI summaries. It holds no files.
- Add **Download PDFs** to the Media library: one zip of every PDF kept.
- Restore either export on **Import & export** or with `php artisan docket:import`. A restore only adds; nothing is overwritten. Article pictures are downloaded again from where they came from; for articles saved earlier, use **Refresh article**. PDFs saved from links are downloaded again too, and a link whose PDF cannot be brought back says why. An uploaded PDF comes back with its text and says its file is missing; upload the same file again to attach it. A hosted Docket names what it does not offer and leaves it out. An entry too large to read is left out and counted, and an export too big to restore says so.
- Add `php artisan docket:export`.
- Add one daily email for due reminders (**Email me when reminders are due**, off by default) and the digest links, at an hour you choose.
- Add tag suggestions to every tag field, and a **Tags** field to the **+** save dialog.
- Add **Choose your features** to the browser installer, and **Turn all on** and **Turn all off** to **Settings → Features**.
- Import Linkwarden and Karakeep JSON and Readwise Reader CSV exports, with steps for each app on **Import & export**.
- Add **Set up Send to Kindle** where the send button would be until an address is saved.
- Offer the browser’s online voices under **Listen**, marked and with a note of what is sent. Device voices stay the default. Add help for getting more voices.
- Add a limit of 100 rules.
- Add named permissions and the `docket.permissions` filter for add-ons.
- Add **Admin settings**: Fetching & images, Email, Backups and Server move there, and a new **Admin** menu group holds it with Tools and System status.
- Choose when off-site backups run: every day or one day of the week, and the hour (**Admin settings → Backups**).
- Add Zoho Mail and Zoho CPaaS (formerly ZeptoMail) to the SMTP services, each with what to sign in with.

### Changed

- Give **Recently opened** on the Dashboard its own icon and remove its **View archive** link, since those links can be in your Inbox or Archive.
- Rewrite the documentation: a guide for every screen and Settings tab, grouped by task, with set-up steps for each connection and a comparison with other apps.
- Group the menu into **Library**, **Add to Docket** and **Manage**, each with an icon. The pages inside an open group sit on a line under it, and rows have more space. Saved views leave the menu for the **Views** menu on each list.
- Group **Settings** into General, Saving, Connections and Account. Rules, email capture setup and the Kindle address move there.
- Show only waiting messages on the **Email capture** page.
- Put Docket updates first on the **Tools** page.
- Use switches, not checkboxes, for the digest email and keyboard shortcuts.
- Rename highlight sync to **Send highlights to other apps**, with a card each for Readwise, Notion and Obsidian, marked Beta.
- The `docket.highlight.destinations` filter lets an add-on add or remove a highlight destination.
- Redo the **AI** screen: a card for each service, a model list loaded from the chosen one, a **Test** button and a short **What gets sent?** note. An AI service that is not connected is never swapped for another.
- Add **ChatGPT account** (beta): sign in with ChatGPT and use the plan you already pay for, on a Docket you host yourself.
- The `docket.ai.providers` filter lets an add-on add or remove an AI service.
- Redo **Admin settings → Email** as a card for each way of sending: SMTP with presets, server mail, Amazon SES, Brevo, Cloudflare, Mailgun, Postmark and Resend. A test email can go to any address, and the last successful one is shown.
- The `docket.mail.providers` filter lets an add-on add or remove a way of sending email.
- Split **Follow-ups** into **Reminders** and **Broken links**.
- Switch link checks, page copies, screenshots, AI and email capture on and off under **Settings → Features** instead of on their own pages. While link checks or page copies are off, **Check again** and **Keep a copy** are hidden too.
- The `docket.navigation` filter now receives grouped items, and `icon` is the name of a bundled icon.
- Show a grid card's actions as one row of icons, and move the reader's less used actions into a **More** menu.
- Set out email capture as four numbered steps.
- Ask for your password before a connection key is typed, not after, and no longer for **Settings → Features**.
- On a phone, save links with the round **+** button instead of the form above the list.
- Use American English throughout and write dates as December 23, 2026. The Favorites list is now at `/favorites`.
- Make **Sign out everywhere**, **Empty Trash** and other destructive buttons match the other buttons.
- Ask for your password before the Kindle address or backup settings are typed, not after.
- Redo **Import & export**: your own Docket first, then a picker for other apps and the other formats.
- Replace the JSON export with **Links only**, a zip of your links and settings without article text. It also carries reminders, rules, saved views, feeds, empty lists and tags, and preferences. Neither export holds pictures, screenshots, page copies or PDFs (off-site backups do), and passwords, keys, tokens, backup and mail settings and share links are never exported.
- Offer feeds on self-hosted Docket only. A hosted Docket offers only the features its operator lists.
- Start the daily digest switched off.
- Tidy the Dashboard into two even columns.
- Group **Admin settings → Email** into SMTP and API key.
- Convert saved images to WebP by default; a hosted Docket always does.
- Show the largest file the server really accepts on **Import & export**, and say so when a file is too big.
- Sort **Settings → Features** by name, and describe page copies and screenshot previews so they are not confused.
- On a hosted Docket, hide **System status**, **Tools** and **Fetching & images** unless an add-on grants them.
- Show the site's own name (`APP_NAME`) on the sign-in page and in the menus.
- Index the stored size of page copies and PDFs, so adding up a large library's storage no longer reads every article.
- Open the Dashboard faster, and do much less work each hour, in a large library: counts, recently read links, link checks and the Trash no longer read past every article.

### Fixed

- Open a link to a highlight in the reader at that highlight, not at your last reading position.
- Put the previous version back when an in-app update cannot record that it is ready to finish, instead of leaving Docket in maintenance mode.
- Stop an update before any file changes when Docket cannot enter maintenance mode.
- Show the arrows on dropdowns and the marks in ticked boxes, which the content security policy had blocked.
- Color ticked boxes teal, not the browser's blue.
- Install and update when saved image folders already exist but the database is new or older than 0.22.0.
- Keep a chosen file on **Import & export** while an import is running: the page now updates its progress instead of reloading.
- Ask you to try again, instead of showing an error page, when a feed is added while Docket is busy saving from your feeds.
- Show feed usage bars as empty when nothing is used, and ask to submit a form again only once on the password page.
- The spreadsheet CSV shows accents correctly in Excel and has readable dates.
- The feed address box is no longer squeezed on a phone.
- Log out straight away in Chrome, which could take 20 seconds to clear its whole cache. Offline copies are still cleared.

## [0.22.1] - 2026-12-22

### Fixed

- Show the notes for every version since yours in **View update details**, instead of a "Check for updates again" notice above only the latest.

## [0.22.0] - 2026-12-22

### Added

- Follow RSS and Atom feeds: new entries are saved to your Inbox, checked about once an hour. Import and export subscriptions as OPML.
- Add **Rules** that give links a tag or a list by domain, title or address, as they are saved, or on demand for links already saved.
- Keep a copy of the original page, with its styles and images in one file, for any link or (in **Settings → Fetching & images**) for every newly fetched one. It counts towards storage.
- Connect the browser add-on with **Connect to Docket**: approve it on your own site instead of copying an API token. See and end website sessions and connected add-ons in **Settings → Security**, one at a time, several at once or everywhere.
- Sign in with a passkey (fingerprint, face, device PIN or security key). Add and remove them in **Settings → Security**. They need Docket to be served over HTTPS at a domain name.
- Keep PDFs: upload one from **Save to Docket**, or save a link to one, and open it in the browser. It counts towards storage. Uploaded files have no web address, so the CSV export leaves them out and a JSON import does not bring them back. A linked PDF is kept up to 20 MB when its address ends `.pdf`, and otherwise up to the page size limit. Where the server has `pdftotext` or PHP's GD extension, the text of a PDF can be searched, highlighted and listened to. Scans have no text, and Arabic may come out in the wrong order.
- Download an article, a list or a tag as an EPUB book, or email it to your Kindle.
- Share a list with a public link showing its titles and original links, never your saved copies. Turn it off at any time.
- Give a list or tag a private RSS feed address for other apps, and turn it off at any time.
- Set a date to be reminded to read something, and optionally have saved links checked so ones that stop answering are listed under **Follow-ups**.
- A daily digest of unread links on the Dashboard (oldest, shortest or from a tag), and optionally by email.
- Optional AI summaries and tag suggestions for an article, using your own API key for Anthropic, OpenAI, OpenRouter or xAI (Grok). Off by default; nothing is sent unless you ask.
- Send highlights and notes to Readwise or Notion with your own token, or into an Obsidian vault with `clients/obsidian-sync.mjs`. Off by default.
- Highlight passages in the reader and add notes to them. They stay through a fresh fetch of the article; one that can no longer be placed with certainty stays in the list without marking anything.
- Download highlights and notes as Markdown, for one article from the reader or for the whole library from **Import & export**.
- Email capture: email a link or forward a newsletter through your own mail route, such as a Cloudflare Email Worker, then choose what to save. Off until you turn it on, and only mail from addresses you have verified is accepted. Articles saved from email are restored when a Docket JSON export is imported.
- Add keyboard shortcuts to the lists and the reader: `j` and `k` to move, `o` to open, `e` to archive, `f` to favourite, `t` to tag, `#` to delete, `/` to search and `?` for help. The help dialog can turn them off in that browser.
- Add a Trash. Restore deleted links, or remove them for good, from the new **Trash** screen; links left there for 30 days are removed automatically.
- Add **Listen** to the reader, which reads the article aloud with the voices installed on your device, with play, pause, stop, speed and voice choice. It remembers your place in each article in that browser.
- Import Docket's own JSON export, keeping tags, lists, highlights and notes, favourites, Inbox or archived status, reading position and saved dates, from the Import page or `php artisan docket:import`. The JSON export now includes each link's lists and highlights.
- Import a bookmarks HTML file from a browser, Raindrop, Linkwarden or Karakeep, with folders as lists, or any CSV after choosing which columns hold the link, title, tags, folder, date, archived state and favourites.
- Import wallabag's JSON export and Omnivore's export zip, keeping tags, archived state and saved dates, and Omnivore's highlights and notes. Instapaper and Raindrop exports fill in the CSV columns for you, with Archive and Starred folders setting that state.
- A CSV upload nobody finishes choosing columns for is deleted when the next file arrives, or after a day, and uploads are rate limited.
- Hosted mode (`DOCKET_HOSTED`, off by default), for running Docket as a service. It hides the installer, the updater, the Email, Backups and Server settings, the server maintenance tools, the installation reset, the web cron URL and System status. Those routes return 404. The "behind Cloudflare" setting is ignored. Self-hosted installs see no change.
- A hook for running one codebase for several separate libraries: bind `App\Contracts\LibraryResolver` to choose each request's, command's and queued job's SQLite database, storage folder and cache. Binding one also turns hosted mode on, and, as hardening, gives each library its own file cache and file session folder (the file cache store would otherwise share values between libraries); cookie sessions and cache drivers that cannot be kept apart per library are refused at start-up. Nothing changes without it.
- Usage limits for hosted mode: saved links, image storage, new links an hour and fetches running at once. All are unlimited until a hosted add-on sets them, for every library or for each one. Thumbnails count towards image storage, which is measured once for each fetch rather than for each image. Saves are checked and counted one at a time for each library, so simultaneous saves cannot pass the item or hourly limit, and the hourly refusal carries a `Retry-After` header on the API and the bookmarklet (the paste form and share sheet redirect without one), as does the "busy with other saves" refusal, which says to retry after 5 seconds. A fetch limit below 1 is refused rather than read as 1. A reached limit refuses the save with a message and never deletes anything; export keeps working.
- Copy a new API token with one click.

### Changed

- Deleting a link, or a selection of links, now moves it to the Trash and offers **Undo** instead of asking for confirmation and deleting it for good. Saving a trashed link again restores it.
- New API tokens can only save links. Tick **Can read highlights** when creating one for the Obsidian script.

### Fixed

- Report an oversized page as too large, not as a failed connection, when it arrives compressed or without a declared length.
- Keep the database intact when an update run with `php artisan docket:update` fails and is rolled back. The updater's lock could write to the restored file and corrupt it, or block another try for up to 15 minutes.

### Security

- Update dependencies, including Laravel, Guzzle and the Symfony components, for published security fixes.

## [0.21.2] - 2026-12-16

### Changed

- Let Tags, Lists, Saved views, the library lists, Import and export, Save to Docket, System status and the update screen use the full content width, in line with their headings and the Settings pages.

## [0.21.1] - 2026-12-16

### Added

- Check for new releases once a day. When a newer stable release exists, the Dashboard, Tools and System status pages show a notice linking to the update. The check runs from the scheduler at 06:15 and asks GitHub for the latest release only. Set `DOCKET_UPDATE_CHECK=false` to turn it off. **Check for updates** on Tools still checks straight away.

### Fixed

- Fix in-app updates failing with "First element must contain a non-empty program name" or "php: not found" on hosts where the web server cannot find a PHP binary. The Tools update screen now runs the update as two requests: the first swaps the files, and the second, running the new code, migrates and checks it without starting a PHP process. Set `DOCKET_PHP_BINARY` to the PHP command-line binary if you use `docket:update` on a host where it cannot be detected. A failed update now logs its full trace, and `docket:update --finish` completes an update left waiting in maintenance mode.

## [0.21.0] - 2026-12-15

### Added

- Add tags from the Tags page, one or several at once, separated by commas.
- Select several tags or lists and delete them in one go, with a confirmation.

### Changed

- Use the full width of each Settings card for its text and fields, instead of stopping at about half of it.
- Create a list from an inline field on the Lists page instead of a dialog, and stay on the page afterwards.
- Move "Save to Docket" in the sidebar to sit directly above "Import & export".
- Use toggle switches instead of checkboxes for on/off settings: converting saved images to WebP, screenshot previews, "Docket is behind Cloudflare" (in Settings and in the installer) and Remember me at sign-in. Checkboxes remain where you select items or tick a one-off action.

## [0.20.2] - 2026-12-15

### Changed

- Watch an update happen. **Install update** now opens a screen that lists each step, from downloading and verifying to updating the database, and ticks them off as they finish. The update runs in the background, so the page no longer freezes and carries on if you close the tab. On a server that cannot run background processes it runs inside the request as before; set `DOCKET_UPDATE_BACKGROUND=false` to force that. A failed update shows the step that failed and whether the previous version was restored.
- Show the update result once, at the top of **Tools**, instead of at the top and the bottom.
- Split **Settings** into seven tabs: Reading, Fetching & images, Screenshots, Email, Backups, Security and Server. Each tab has its own address, such as `/settings/email`, and saving returns to the same tab. The Cloudflare proxy setting and its warning now sit on the Server tab.

## [0.20.1] - 2026-12-15

### Added

- Review every stable release since the installed version from **Tools → Docket updates**, instead of only the latest release notes.

### Fixed

- Prevent updates from failing the route health check when Laravel's cached package list predates Fortify. Refresh package discovery before running migrations on future updates.

## [0.20.0] - 2026-12-15

### Added

- Save named views of your library by reading state, reading time, search terms, tags and source. Refine the results without changing the saved view.
- Choose **Keep as link** after a failed fetch. You can try fetching the article again later from the reader.
- Choose **Open in Docket** in the browser add-on after saving a new link or one already in your library.

### Security

- Turn on optional authenticator app verification in **Settings → Security**. New setups use 160-bit secrets. Existing authenticator codes continue to work without re-enrolment. Save the one-time recovery codes in case you lose access to your app. If you lose both, run `php artisan docket:reset-two-factor` on the server to restore access.

### Fixed

- Keep your saved article when a refresh returns a landing page.
- Prevent long URLs, tags and list names from making the Dashboard scroll sideways on mobile.

## [0.19.0] - 2026-12-13

### Added

- Browse saved images across articles in the **Media library**. Switch between grid and list views, search by article title, filter by role, sort by size and remove selected images together.
- Open **Manage images** in the reader to see storage use and remove individual images or all images from an article. Docket removes the associated thumbnails, empty links and captions while keeping the article text and your reading position.
- Optimise one, several or all eligible JPEG and PNG images in the background. Docket replaces originals only when WebP saves space. Check progress, review storage savings and retry failed conversions in the **Media library**.
- Build a Safari web extension from the same source as the Chrome and Firefox add-ons. The build produces a folder for local testing and a ZIP for packaging in an Apple app.

### Changed

- Use small private WebP thumbnails for featured images and screenshots in reading lists when the server supports them. Run `php artisan docket:generate-thumbnails` to generate previews for existing images. The reader keeps full-size images.
- Serve private images using only the article ID, avoiding a database read of the full article text and HTML for every image.
- Download up to four missing images at a time when saving articles for offline reading.
- Run PHP checks alongside the frontend and site builds in CI. Share the built frontend assets with the PHP tests and remove redundant and obsolete test cases.

### Fixed

- Read the offline article list from the same cache that stores the articles and clear that cache on logout.
- Align **Profile** and **Log out** in the desktop sidebar.

## [0.18.0] - 2026-12-09

### Changed

- Import Pocket uploads in the background in short slices that each save a checkpoint, so an import whose process is stopped carries on from where it was. Progress and the result show on the **Import & export** page, which keeps the import moving while it is open on servers without a working scheduler.
- Accept Pocket's export ZIP as it downloaded, on the Import page and in `docket:import-pocket`, importing every CSV inside it in order. The upload only checks the ZIP (declared sizes first, then a bounded read of each CSV's header line); its CSV files are unpacked one at a time in the background.
- On `QUEUE_CONNECTION=sync`, a browser import puts its article fetches on the database queue instead of fetching during the import, and the Import page says they wait for a queue worker.
- Queue bulk **Fetch again** with the import spacing instead of fetching every link in the request. On `QUEUE_CONNECTION=sync` the fetches wait on the database queue, and the confirmation says so.
- Use SQLite's write-ahead log, a busy timeout and immediate transactions by default, so the queue worker and web requests no longer trip over database locks.
- Generate the docs site sitemap at build time so it lists every docs page, and add a `robots.txt`.
- Pin GitHub Actions to commit SHAs and let Dependabot keep them current.

### Security

- Ask for the password again (at most every three hours) before exporting the library, creating an API token, changing or removing backup or mail settings, or resetting data, and rate-limit the confirmation form. Changing the account email now needs the current password.
- Add a **Docket is behind Cloudflare** setting so sign-in limits see each visitor's real address. The installer has the same tick box, pre-ticked when it is reached through Cloudflare, and Settings points it out when Docket notices Cloudflare. Other reverse proxies are set with `DOCKET_TRUSTED_PROXIES`.
- Write production settings before the web installer migrates, so a failed install no longer leaves debug mode on, and log unexpected installer errors instead of showing them.

### Fixed

- Restore the database correctly when an update rolls back while newer rows sit in the write-ahead log.
- Time out the browser add-on's save request after 15 seconds, including reading Docket's reply, instead of leaving the popup waiting.

## [0.17.2] - 2026-12-08

### Changed

- Distinguish link-heavy landing pages from genuine fetch failures and reduce fetch-error prominence on the dashboard.

## [0.17.1] - 2026-12-08

### Changed

- Render in-app updater release notes as formatted, safe Markdown.
- Replace the generic Android app initials with a Docket-branded share-sheet illustration.

## [0.17.0] - 2026-12-08

### Added

- Add a **Save to Docket** page with a draggable bookmarklet, the confirmation-first iPhone/iPad Shortcut, Android PWA sharing instructions and clear browser add-on availability.

### Changed

- Let iPhone and iPad users preview shared links in Docket before explicitly saving them, with first-run address setup and recovery instructions.
- Expand the saving guides with setup steps for the Apple Shortcut and Android share target.

## [0.16.0] - 2026-12-07

### Added

- Add a "Server mail" option to Settings → Email that uses the server's own mail program when one is available, with no SMTP details needed. It is hidden as unavailable and rejected on servers without one.

### Changed

- Expand the email documentation with provider-by-provider SMTP pointers, guidance on choosing between SMTP and server mail, and troubleshooting for failed test emails.

## [0.15.0] - 2026-12-07

### Added

- Configure outgoing email (SMTP host, port, encryption, login and From address) in Settings, with an encrypted password and a "Send a test email" button. Existing `MAIL_*` environment settings keep working until settings are saved.

## [0.14.0] - 2026-12-07

### Added

- Configure S3-compatible off-site backup credentials in Settings, encrypted with the installation key.

## [0.13.0] - 2026-12-07

### Added

- Chrome and Firefox add-ons for saving the current page to a self-hosted Docket site.
- Add light and dark Docket icons, and use the D mark in the app and PWA.
- Keep only the AWS SDK's S3 API model in the app release archive.

### Changed

- Refresh the marketing site wordmarks, favicons and social sharing image.

## [0.12.4] - 2026-12-06

### Fixed

- Reconnect to SQLite before taking the database backup during an in-app update.

## [0.12.3] - 2026-12-06

### Changed

- Allow up to ten in-app update attempts per minute while the updater lock prevents overlapping installations.

## [0.12.2] - 2026-12-06

### Fixed

- Allow the release ZIP's root `.env.example` through the in-app updater while continuing to reject environment secrets.

## [0.12.1] - 2026-12-06

### Changed

- Install verified in-app updates with one click while signed in.

## [0.12.0] - 2026-12-06

### Added

- Cloudflare Browser Run screenshot previews configured from Settings; API tokens are encrypted with the installation key.
- Detect link-heavy landing pages and avoid saving the entire page as article text.
- Allow release ZIP installations to check for and install stable updates from GitHub with checksum verification, backups and rollback.

### Changed

- Rename the unread queue to Inbox; links stay there after reading until archived.
- Remove the separately installed Chromium screenshot renderer and publish only the Docket application archive.
- Clear a previously saved copy when a refresh confirms the page is a link-heavy landing page.
- Clear a misleading lead image from a link-heavy landing page when it is refreshed.

## [0.11.0] - 2026-12-06

### Added

- Optional, self-hosted browser screenshot previews, isolated behind a DNS-validating egress proxy.
- A separate renderer release archive; Chromium and renderer code stay out of the Docket app ZIP.

### Changed

- Library and reader previews now prefer browser screenshots, then featured images, then a placeholder.
- Remove a replaced screenshot from private storage after a successful refresh.

## [0.10.2] - 2026-12-06

### Changed

- Open the quick-add form in an accessible modal dialog with automatic focus and focus return.

## [0.10.1] - 2026-12-06

### Changed

- Show a bundled preview placeholder for saved links without a locally stored featured image.

## [0.10.0] - 2026-12-06

### Added

- Add an optional WebP conversion setting for saved article images, with bounded dimensions and original-format fallback.
- Add an accessible scroll-to-top control and a dashboard with queue, recent activity, tags and lists.
- Add a private system status page with redacted database, search, storage, scheduler and backup checks.
- Named reading lists with many-to-many item membership, list-aware saving and a global quick-add button.
- Explanations for the Unread, Archive, Favourites, Tags and Lists views.
- Astro user documentation sourced from Markdown in `docs/` and published with the Cloudflare Worker site.
- A guide to the article reader, appearance controls, reading position and offline use.
- Separate, password- and phrase-protected content and installation resets in Tools.
- Documentation for the two reset modes and their retained data.

### Changed

- Reader and unread-list archive actions now say **Archive this**; list action buttons use a hand cursor.
- Links in extracted article content open in a new tab with safe `rel` attributes.
- Replaced the Pocket-focused homepage feature with a description of Docket's searchable library.
- Installation documentation explains why the optional `intl` extension is recommended.

## [0.9.0] - 2026-12-05

### Security

- Composer dependencies are updated to patched releases.
- Fetched pages and images are now capped at their decompressed size as
  they download, so a compressed response that inflates past the limit
  is stopped mid-transfer instead of exhausting memory.
- Fresh installs write production settings to `.env` automatically:
  debug mode off, warning-level logs and a Secure session cookie over
  HTTPS. Localhost and `--dev` installs keep the developer defaults.
  The Secure cookie default now follows the site's `APP_URL` scheme
  rather than `APP_ENV`.
- Cross-site bookmarklet and share navigations now require an explicit
  CSRF-protected confirmation before saving.
- Article fetches bypass ambient HTTP proxies so DNS pinning applies to the
  socket connection; remote images that cannot be stored locally are
  removed from the saved HTML.

### Changed

- Offline reader prefetches no longer mark articles as read or trigger
  repeated cache refreshes.
- The web-cron scheduler runs outside the queue-drain lock, and backup
  tasks are registered only when off-site backup credentials are present.
- App and marketing fonts are bundled locally, and the marketing site is
  included in CI builds.

### Fixed

- Release builds now verify the tag, version constant, changelog section
  and archive contents before publishing the release and updating `dist`.
- Query normalisation preserves the order of repeated values for each key.
- The rebuild-caches tool locates a CLI PHP binary instead of relying on
  the PHP-FPM executable.

## [0.9.1] - 2026-12-05

### Changed

- Removed the server-side setup code from the browser installer. The first
  visitor to a fresh deployment can now create its single owner account.
