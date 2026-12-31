# Docket

A single-user read-later app you can self-host: a replacement for Pocket,
which Mozilla shut down in July 2025. Save a link from the browser, the
Android share sheet, an iOS Shortcut or the API; Docket fetches the
article, strips it down to the text and images, and keeps its own copy so
it survives link rot. Open source under the [MIT license](LICENSE).

Laravel 13 · PHP 8.3 · SQLite · Breeze (Blade) · Tailwind · Alpine.

## What it does

- **Saving links** from the bookmarklet, Android PWA share target, iPhone/iPad
  Shortcut, API (`POST /api/items`) or by pasting a URL into the app. The
  bookmarklet and share sheet ask for confirmation. A [browser add-on](docs/browser-add-ons.md)
  is coming to the browser stores.
- **Saved views** keep a search, its filters and sort order under a name. Open
  or save one from **Views** beside the search box.
- **List or grid**: every list of links can be shown either way.
- **Devices and sessions**: connect the browser add-on by approving it on your
  own site, and end any sign-in or connection from Settings, which also shows
  the last 30 days of sign-ins and wrong passwords.
- **Passkeys** (optional): sign in with your fingerprint, face, device PIN or
  security key. Needs HTTPS at a domain name.
- **Optional two-factor authentication** protects sign-ins with an
  authenticator app. Keep the [recovery codes](docs/security-and-privacy.md) somewhere safe.
- **Extraction**: a queued job fetches the page and runs it through
  [readability.php](https://github.com/fivefilters/readability.php). It
  stores the title, author, site name, excerpt, lead image, clean HTML,
  plain text, word count, reading time, language and published date.
  Inline images are downloaded to private storage and the article's `src`
  attributes are rewritten to point at them. The HTML is sanitized against
  an allow-list before it is stored. Failures are recorded on the item
  with a readable reason. Retry the fetch or choose **Keep as link** to
  save just the URL. If a refresh returns a landing page, Docket keeps
  your existing article.
- **Organizing**: Inbox is the working queue; links stay there until
  archived, even after you have read them. Favorites, tags (many-to-many,
  case-insensitive), and named lists help organize links without changing
  their Inbox or Archive status. A link can belong to several lists;
  deleting a list keeps its links. Lists sort by newest, oldest or longest,
  and every item list has bulk actions.
- **Search**: SQLite FTS5 over title, site name, notes and article text, ranked
  with title hits first. Triggers keep the index in step with every write.
- **Reader**: serif or sans, adjustable size, light, sepia or dark themes for the whole app, or follow the device;
  remembered per browser. Your scroll position is saved as you read and
  restored when you come back, on any device.
- **Trash**: deleted links can be undone straight away or restored from the
  Trash. They are removed for good after 30 days, or when you empty it.
- **Quick actions**: archive, favorite and delete in a list happen without
  reloading the page, and archive and delete can be undone.
- **Keyboard shortcuts**: `j`/`k` to move through a list, `o` to open, `e`
  to archive, `f` to favorite, `t` to tag, `#` to delete, `u` to undo, `/` to
  search. Press `?` for the full list, or to turn them off.
- **Command palette**: `Cmd+K` or `Ctrl+K` goes to any page, list, tag, saved
  view or settings tab, and runs what you can do on the current screen.
- **Dashboard**: your Inbox, recently opened links, tags, lists, and links that
  could not be fetched, with a system status page for the installation.
- **Listen**: the reader reads an article aloud with the voices installed on
  your device. Online voices are offered too, clearly marked, and send the
  text to your browser's maker if you choose one.
- **Highlights and notes**: keep passages from the reader, with a note on each, and write your own note on any link.
- **Email capture**: email a link or forward a newsletter, then choose what to
  save. Needs a mail route such as a Cloudflare Email Worker; see
  [docs/email-capture.md](docs/email-capture.md).
- **Offline reading**: the installed app keeps the newest Inbox articles
  (30 by default), with their stored images, on each device, and refreshes
  them whenever it is opened online.
- **Optional screenshot previews**: Cloudflare Browser Run can capture page
  previews. It is off by default; no browser software is installed on your
  server. Turn it on under **Settings → Features**, then add an account ID and encrypted
  API token under **Settings → Screenshots**. See
  the [screenshot setup guide](https://thedocket.uk/docs/screenshot-previews/).
- **Feeds**: follow RSS and Atom feeds and have new entries saved to your
  Inbox, for reading later rather than as a full feed reader. Docket checks
  each about once an hour (20 new entries per check), and imports and exports
  OPML. By default you can follow 100 feeds, which save up to 25 articles a day
  and keep up to 1,000; change these in Settings. It needs the scheduler and a
  self-hosted Docket.
- **Rules** (under **Settings → Rules**): tag or file links automatically by
  domain, title or address.
- **Page copies** (optional): keep the original page as one file, with its
  styles and images, shown sandboxed so nothing in it can run.
- **PDFs**: upload one (up to 20 MB, subject to PHP's upload limit) or save a
  link to one, and open it in your browser. A link is kept up to 20 MB when its
  address ends `.pdf`, and otherwise up to the page size limit in Settings
  (5 MB by default). Where the server can read their text, you can search,
  highlight and listen to it. Scans have no text, and Arabic may come out in the
  wrong order.
- **E-books**: download an article, list or tag as EPUB (up to 100 articles),
  or email it to your `@kindle.com` address. Sending needs outgoing email.
- **Public lists**: give a list an unlisted read-only page of titles and
  original links. Lists and tags can also have an unlisted RSS feed. Turn
  either off at any time.
- **Reminders**: the bell on any link brings it back tomorrow, at the weekend,
  next week or on a chosen date.
- **Broken links** (optional): check saved links now and then and list the ones
  that stop answering.
- **Features**: turn off any part you do not use under **Settings → Features**.
  Nothing is deleted. The daily digest, link checks, page copies and screenshots start off.
- **Daily digest**: a few unread links on the Dashboard, and optionally one
  email a day. Off by default.
- **AI (optional)**: summaries and suggested tags on request, with your own
  API key for Anthropic, OpenAI, OpenRouter or xAI (Grok). Off by default;
  suggested tags wait for your approval. On a Docket you host yourself you can
  use your ChatGPT plan instead (beta).
- **AI assistants (optional, beta)**: connect Claude, ChatGPT or a coding app
  over MCP to search and read your library, and to save and organize links if
  you allow it. Off by default; see [docs/assistants.md](docs/assistants.md).
- **Add-ons**: a self-hosted Docket can be extended with add-on packages; see
  [docs/addons.md](docs/addons.md).
- **Send highlights to other apps (optional, beta)**: Readwise and Notion from
  the server, with your own tokens. For Obsidian, create an API token with "Can read highlights and notes", then
  run `clients/obsidian-sync.mjs` on the computer that holds your vault. It writes
  one note per article and rewrites those notes on each run.
- **Pocket import**: upload Pocket's export ZIP (or a CSV from it), or use
  `php artisan docket:import-pocket`. Dates, tags and Inbox/archive status
  are kept; extraction is queued at a gentle rate. Re-running it is safe.
- **Restore**: upload either Docket export to move or restore a library, or run
  `php artisan docket:import`. A restore only adds: nothing is overwritten or
  deleted, and restoring twice changes nothing.
- **Other imports**: Linkwarden and Karakeep JSON, Readwise Reader CSV,
  bookmarks HTML files (folders become lists), and any CSV
  with a step to choose its columns. wallabag, Omnivore, Instapaper and
  Raindrop exports keep tags, folders and read state where the file has them,
  and Omnivore's highlights and notes come too. Karakeep notes, Linkwarden descriptions and a
  CSV note column become notes on links.
- **Export**: **Links only** is a zip of your links and settings (tags, lists,
  reminders, rules, saved views, feeds and preferences). **Full library** adds
  article text (PDF text included), highlights and notes and AI text; it is
  built in the background and kept for a day. Neither holds files (pictures,
  screenshots, page copies or PDFs; off-site backups do), passwords, keys,
  tokens or share links. A restore downloads article pictures and linked PDFs
  again. The Media library downloads every PDF kept as one zip. `php artisan docket:export [--links] <path>`
  does the same from the command line. CSV, Markdown highlights and OPML are
  there too.

Saving a link that is already there works the way Pocket did: no
duplicate, the item moves back to the top of the Inbox, and any new
tags are added. Links are de-duplicated on a normalized form of the URL
(lowercased host, no fragment, no `utm_*`/`fbclid`-style tracking
parameters, sorted query keys (repeated values keep their original order).

## Saving links

The full user guide is published at [thedocket.uk/docs](https://thedocket.uk/docs/); its Markdown source lives in `docs/`.

### Bookmarklet

**Settings → Bookmarklet**: drag the button to your bookmarks bar. On any
page, click it; a small window asks you to confirm before saving. If your
session has expired it asks you to log in first, then returns to the
confirmation.

### Android: Share → Docket

Open Docket in Chrome on the phone and choose **Install app** (or **Add to
Home screen**). Docket then shows up in the share sheet of every app.
Sharing works out where the link is: most apps put it in the shared text,
some in the URL field. HTTPS is required for the install.

### iPhone and iPad Shortcut

On iPhone or iPad, open **Save to Docket** in Docket and tap **Share to Docket**. Choose **Shortcuts** from the share sheet if it is offered; otherwise use **Download Share to Docket**. The first time you run it on iOS 27 or iPadOS 27 and later, enter your Docket HTTPS address. It is stored as `site_url` and reused on later runs. The Shortcut uses your normal Docket sign-in session and no API token. Safari opens a preview; nothing reaches Inbox until you choose **Save link**.

If it saved the wrong address, open Shortcuts → **Share Sheet** → **…** beside **Share to Docket** → **Details** → **Storage** → **site_url**. Replace only the URL value with your correct HTTPS address, such as `https://read.example.com`, or delete that value to be asked again. Keep the stored name `site_url` unchanged; do not edit the blue key in **Get Stored Content**. Then return to Safari and use **Share** → **Share to Docket** to try again. Reinstalling is not needed. See the [iPhone and iPad guide](https://thedocket.uk/docs/ios-shortcut/).

### API

```sh
curl -X POST https://your-domain/api/items \
    -H "Authorization: Bearer $DOCKET_TOKEN" \
    -H "Accept: application/json" \
    -H "Content-Type: application/json" \
    -d '{"url": "https://example.com/article", "title": "Optional", "tags": ["later", "long reads"]}'
```

`tags` may be an array or a comma-separated string. The response is `201`
for a new item and `200` when the link was already saved, with the item
(including `web_url`, the reader link) in `data`. Invalid input returns
`422` with Laravel's usual `errors` object. The API is limited to 60
requests a minute. Tokens are Laravel Sanctum personal access tokens; only
a hash is stored, and revoking one on the Settings page stops it at once.

## Article images

Use **Media library** to browse images across all articles and remove files
in bulk. Docket indexes existing files during migration and updates each
article’s entries when its images change. If you restore or change files
outside Docket, run `php artisan docket:index-media` to rebuild the index.

Use **Optimize selected** or **Optimize all** to convert saved JPEG and PNG images to WebP in the background. Docket keeps the smaller file.

Open **Manage images** in the reader to check storage use or remove images
without deleting the article. A refresh can download the images again.

On servers with GD and WebP support, Docket creates private 224 × 160
thumbnails for new featured images and screenshots. Lists use the original
when a smaller thumbnail is unavailable. To generate previews for an
existing library, run the following command from the application directory.

```sh
php artisan docket:generate-thumbnails
```

## Reading offline

Install Docket on the device (**Add to Home screen** on Android or iOS, or
the install button in a desktop browser) and open it while online. Every
time a logged-in page opens with a connection, the service worker updates
its copies of the newest Inbox articles (**Settings → Reading → Articles kept for
offline reading**, 30 by default; 0 keeps none) and their stored images.

Offline, those articles open as normal from the list on the offline page or
from any link to them. Your place in an article is remembered and sent when
the connection comes back. Archiving, favorites, tags and search need a
connection. Images that cannot be stored on the server (including SVG and
images over the per-article limits) have their source removed, so they do
not load in the reader or offline.

An article leaves the device at the next sync once it is archived or
deleted, or drops out of the newest Inbox items. Logging out deletes every
offline copy in that browser.

## Coming from Pocket

Pocket's export is a ZIP with one or more CSV files (`part_000000.csv`,
…) with the columns `title, url, time_added, tags, status`. Upload the
ZIP as it downloaded on **Import & export** (every CSV in it is imported,
in order), or:

```sh
php artisan docket:import-pocket /path/to/pocket.zip
```

A single CSV from the ZIP works too.

Each link keeps its saved date, its tags (Pocket separates them with `|`)
and its status (`archive` becomes archived). Links Pocket never parsed
come through with the URL as the title; Docket leaves those blank for the
extractor to fill in. Rows that are not http(s) links are skipped and
counted.

The import is idempotent. Links already in Docket, from an earlier import
or saved since, are matched on their normalized URL and only gain any tags
they were missing; nothing is duplicated, re-dated or fetched again.

Extraction for new items is queued with a gap between each job (10 seconds
by default; **Admin settings → Fetching & images → Import spacing**), so a few thousand links take a
few hours to fill in rather than hammering every site at once. The
scheduler cron drains the queue; nothing else needs running. Anything that fails (dead
links are common in an old Pocket library) is marked on the item with the
reason. **Tools → Fetch failed and pending items** (or `php artisan
docket:refetch`) tries them all again.

## Installation

Docket aims to be as easy to self-host as a shared-hosting PHP app:
download, upload, open `/install` on your own domain, add one cron line.
There is no registration flow — the installer creates the single owner
account.

### Requirements

- A web server (nginx or Apache) serving the `public/` directory
- PHP 8.3+ (FPM or CGI) with `pdo_sqlite` built with FTS5 (standard on
  current Debian, Ubuntu and most shared hosts), `mbstring`, `fileinfo`,
  `dom`, `xml` and `curl`; `intl` and `zip` recommended. `intl` helps Docket
  compare international domain names consistently; without it, Unicode and
  punycode spellings of the same host may not de-duplicate as one URL.
- Composer and Node 20+ are **only** needed when installing from the
  source branch — the release zip and the `dist` branch come prebuilt

`php artisan docket:check-requirements` prints the full checklist and
exits non-zero when a required piece is missing.

### A) Shared hosting (release zip)

1. Download `docket-<version>.zip` from the
   [Releases page](https://github.com/WebberZone/TheDocket/releases)
   (releases appear from the first tagged release).
2. Unzip and upload the contents to your hosting, for example into
   `~/docket/`, with FTP or the control panel's File Manager.
3. Set the document root to the `public/` folder inside it. On cPanel
   this is the domain's *Document Root* setting; on Plesk it is
   *Document root* under Hosting Settings. Pointing the domain at the
   top-level folder will not work.
4. Open **`https://your-domain/install`** in your browser. The wizard
   checks the server, then asks for the site URL, timezone, your name,
   email and password.
5. The last screen shows **one cron line** — add it in your control
   panel's *Cron Jobs* section (run every minute; paste the command part
   if the panel asks for schedule and command separately).

### B) VPS — manual

Install PHP 8.3+ with the extensions Docket needs, nginx, and fetch the
code:

```sh
apt install nginx php8.3-fpm php8.3-cli php8.3-sqlite3 php8.3-mbstring \
    php8.3-xml php8.3-curl php8.3-intl php8.3-zip   # Ubuntu/Debian
git clone https://github.com/WebberZone/TheDocket.git /var/www/docket   # or --branch dist
cd /var/www/docket
composer install --no-dev --optimize-autoloader   # not needed on dist
pnpm install --frozen-lockfile && pnpm run build                           # not needed on dist
```

Point nginx at the site (root `public/`, `try_files` to `index.php`).
A complete vhost:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name your-domain;

    root /var/www/docket/public;
    index index.php;

    client_max_body_size 25M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
```

Apache works too (document root `public/`). Then either open
`https://your-domain/install` or run the console installer:

```sh
php artisan docket:install
# or fully scripted:
php artisan docket:install --url=https://docket.example.com \
    --name="Jane Doe" --email=jane@example.com \
    --timezone=Europe/London --no-interaction   # omits --password → generates one
```

### Development vs production settings

The installers treat an install whose URL is `localhost`, `127.0.0.1`
or a local-development domain (`*.test`, `*.local` — Laravel Herd,
Valet, mDNS) as development: `.env` keeps the developer defaults
(`APP_ENV=local`, `APP_DEBUG=true`). Any other URL is a production install and `.env` is
hardened on completion: `APP_ENV=production`, `APP_DEBUG=false`,
`LOG_LEVEL=warning`, and `SESSION_SECURE_COOKIE=true` when the site is
HTTPS — no debug pages or logging on a public server, ever. The console
installer's `--dev` flag forces the developer defaults
(`php artisan docket:install --dev`); the web installer decides from the
URL alone. Either way you can edit `.env` afterward.

### Background tasks (cron)

Docket works with no cron at all: articles you save are fetched there and
then, after the response. The scheduler only adds the background work —
backups, Pocket imports and bulk refetches — and there are two ways to
drive it.

**Option 1 (recommended): one cron line**

```
* * * * * cd /var/www/docket && php artisan schedule:run >> /dev/null 2>&1
```

(Adjust the path and PHP binary — the installer's completion page and
Admin settings → Server show the exact line for your server.) It runs
the scheduler every minute, which drains the queue and beats the heartbeat.
Backups are scheduled only when the off-site bucket and credentials are
configured. No systemd worker is needed. For instant fetches
you may additionally run `php artisan queue:work`, and
`php artisan queue:work --queue=screenshots --rest=10` for screenshot
previews, under systemd/supervisor and set `DOCKET_QUEUE_VIA_SCHEDULER=false` in `.env` —
entirely optional.

**Option 2: no cron on your host?**

Admin settings → Server shows a secret **cron URL**. Point a free
web-cron service (cron-job.org, UptimeRobot, or your host's "URL cron")
at it once a minute; each hit drains the queue and runs the scheduler.
Keep the URL secret — anyone who has it can trigger your tasks; the
Regenerate button invalidates it instantly. Caveat, as with FreeScout:
on hosts that disable `proc_open`/`exec`, the scheduler's own
sub-processes can't run — the queue still drains (it runs inside the web
request), but backups can fail there.

Both the no-cron fetches and the cron URL do their work after the
response, which needs PHP-FPM (Apache with `mod_php`, or other non-FPM
setups, cannot close the connection early). Without FPM, Docket still
works, but the browser — or the pinger — waits while the fetch or the
cron run finishes, and a pinger with a short timeout may report failures.

If off-site backups are configured and the scheduler stops running, a
warning banner appears at the top of every page until it runs again;
Admin settings → Server always shows the current status.

### First install

Docket's browser installer creates the single owner account without a
separate setup code. Complete it as soon as the fresh site is reachable:
the first person to finish setup claims the account. Once installation
finishes, a marker (`storage/app/install/installed`) permanently closes
`/install`. If the database can't be read, the installer answers 503
rather than treating the site as fresh. Neither installer nor `db:seed`
will create a second account.

## Updating

Release ZIP installations can check for and install stable GitHub releases from **Tools → Docket updates**. The updater verifies the release checksum, backs up the application and SQLite database, preserves the environment file and private storage, then runs migrations. Create a separate backup first. It requires writable application files, SQLite and sufficient free disk space; Git checkouts and read-only installations use the manual steps below.

On a git checkout of the `master` branch, `tools/update.sh` pulls the
newest code, snapshots the database first, rebuilds dependencies and
assets when not on `dist`, migrates, warms the caches and brings the
site back up. Add it to cron for nightly updates:

```
15 4 * * * /var/www/docket/tools/update.sh --yes >> /dev/null 2>&1
```

If the in-app updater is unavailable, upload the newest release zip over
the existing files (your configuration, database and saved images are not
in the zip, so they are kept), then open **Tools** and run **Run
migrations** followed by **Clear cache**.

## Email

Docket sends password resets and backup failure alerts. Configure SMTP, or the server's own mail program where available, in **Admin settings → Email** (no `.env` editing needed) and use **Send a test email** to confirm. Server `MAIL_*` values remain supported until settings are saved. See `docs/email.md`.

## Troubleshooting

- **Warning banner about backups not running** — off-site backups are
  configured but the scheduler cron has stopped. Add the cron line or set
  up the cron URL; the warning clears within a minute of it running.
- **Imports or refetches never start** — background tasks aren't running:
  Admin settings → Server has the cron line and the cron URL.
- **500 errors** — read `storage/logs/laravel.log`; wrong file ownership
  is the usual cause (`storage/`, `bootstrap/cache/` and `database/` must
  be writable by the web user).
- **"SQLite with FTS5" fails the requirements check** — the host's PHP
  SQLite was built without FTS5; a different PHP build is needed.
- **Blank page or 404 on every URL** — the document root is the app
  folder rather than `public/`; fix the vhost/panel setting.
- **Pages save but never get content** — check Settings → Background
  tasks and `php artisan docket:check-requirements`.

## Backups (spatie/laravel-backup)

Configure an S3-compatible off-site bucket in **Settings → Off-site backups**
(server `BACKUP_*` environment variables remain supported). Docket stores
credentials and the optional archive password encrypted with `APP_KEY`; keep
a secure copy of the key because the saved values cannot be decrypted without
it. When a bucket, access key and secret are configured, daily at
02:00 in your time zone the SQLite database is dumped, zipped with
`storage/app/private` (the saved article images), verified and shipped to
the `offsite` disk, an S3-compatible bucket with a different provider from
the server (Backblaze B2 or Cloudflare R2). `backup:monitor` emails
`BACKUP_NOTIFY_EMAIL` (or the owner's address) if the newest backup is
more than a day old. This requires the `sqlite3` command-line tool as well
as PHP's `zip` extension; the installer checks both before enabling backup
configuration.

Set an optional archive password in the same settings section to encrypt the
archive. Keep it separately so you can restore the backup later.

The database in the archive is an SQL dump (`db-dumps/*.sql`, written by
`sqlite3 .dump`), not a database file: it has to be imported into a new
database. Test a restore early, on a copy of the server if you can:

```sh
php artisan backup:run
# download the newest zip from the bucket, then:
unzip Docket/….zip -d /tmp/restore
ls /tmp/restore/db-dumps/                       # one .sql file

# Build a new database from the dump and check it.
sqlite3 /tmp/restore/restored.sqlite < /tmp/restore/db-dumps/*.sql
sqlite3 /tmp/restore/restored.sqlite "PRAGMA integrity_check;"      # expect: ok
sqlite3 /tmp/restore/restored.sqlite "SELECT count(*) FROM items;"
sqlite3 /tmp/restore/restored.sqlite "INSERT INTO items_fts(items_fts) VALUES('rebuild');"

# Swap it in with nothing writing: stop the worker and the site first.
php artisan down
sudo systemctl stop docket-worker        # whatever runs queue:work
mkdir -p /tmp/before-restore && cp database/database.sqlite* /tmp/before-restore/
mv /tmp/restore/restored.sqlite database/database.sqlite
rm -f database/database.sqlite-wal database/database.sqlite-shm
rsync -a /tmp/restore/…/storage/app/private/ storage/app/private/
chown -R www-data: database storage/app/private
php artisan migrate --force             # if the backup predates a release
php artisan up
sudo systemctl start docket-worker
```

Then open a saved article, check its images load, and search for a word
you know is in it. The originals stay in `/tmp/before-restore` until
you're satisfied.

## Security notes

Every saved link is someone else's input, so fetching is treated as
hostile:

- **SSRF**: Docket resolves each hostname itself and refuses to connect if
  any address is loopback, private, link-local (including cloud metadata
  at `169.254.169.254`), carrier-grade NAT, multicast or reserved,
  including IPv6 forms that embed one. The connection is then pinned to
  the address that was checked, so a second DNS answer cannot swap one in.
  Redirects are followed by hand and every hop is checked. Responses are
  capped (5 MB pages, 5 MB images by default), with connect and total
  timeouts and at most five redirects. Inline images go through the same
  client. If the server sends outbound traffic through an HTTP proxy, the
  Docket disables proxy use for these requests so the checked DNS pin is
  applied to the connection.
- **Stored HTML** is sanitized with an allow-list
  (symfony/html-sanitizer): no scripts, styles, frames, forms, embeds,
  inline SVG, event handlers or `javascript:` links. Downloaded images are
  checked by content, not by the server's `Content-Type`, and only raster
  formats are stored; SVG stays remote. Images are served only to the
  logged-in owner, with `nosniff`.
- **Content-Security-Policy** on every page, as a second lock behind the
  sanitizer: scripts only from this origin or carrying the per-request
  nonce, no `unsafe-inline` or `unsafe-eval`, no inline event handlers or
  style attributes, nothing framing the app, forms posting only here.
  Alpine is its CSP build, so components live in `resources/js` rather
  than inline in the markup; add behavior there (or as a `data-*` hook in
  `resources/js/behaviours.js`), never as an `onclick` attribute. Images
  use only the app's origin; failed or unsafe remote images are removed.
  `pnpm run dev` is allowed automatically while it runs.
- The bookmarklet and share target open a confirmation page with a
  CSRF-protected POST form. A cross-site link can open the confirmation,
  but cannot save a link without a user action.

## Development

```sh
composer test       # php artisan test
composer lint       # Pint
composer stan       # PHPStan (Larastan)
```

The feature tests never touch the network: `Http::preventStrayRequests()`
is on, and DNS goes through a fake resolver (`tests/Support`). The Pocket
importer test uses `tests/Fixtures/pocket_export.csv`; the extraction tests
use `tests/Fixtures/article.html`.

Config lives in `config/docket.php` (env vars use the `DOCKET_` prefix);
the knobs on the Settings page override it from the database.

### Filters and actions

An add-on package can extend the interface through `App\Services\Hooks`, a
WordPress-style registry that is one shared instance from its first use. A lower priority runs first
(default 10), callbacks with the same priority run in the order added, and a
hook with no callbacks leaves the page exactly as it was. A provider can
register callbacks in `register()` or `boot()`.

| Hook | Kind | Arguments | Where |
| --- | --- | --- | --- |
| `docket.navigation` | filter | the menu groups (below) | Sidebar and mobile menu, after hosted-mode and feature filtering. |
| `docket.commands` | filter | the command palette's entries, keyed by name, and the user | Each has a `group`, a `label` and a `url` or `action`. |
| `docket.brand.*` | filters | see [Your own branding](#your-own-branding) | Name, logo, icons and colors. |
| `docket.permissions` | filter | permission names, the `User` | [Permissions](#permissions). |
| `docket.ai.providers` | filter | AI providers keyed by ID | Settings → AI. Implement `App\Services\Ai\Provider` (extend `BaseProvider`). |
| `docket.mail.providers` | filter | ways of sending email keyed by ID | Admin settings → Email. Implement `App\Services\Mail\MailProvider` (extend `BaseMailProvider`). |
| `docket.highlight.destinations` | filter | destinations keyed by ID | Settings → Highlights to apps. Implement `App\Services\Sync\HighlightDestination` (extend `BaseDestination`). |
| `docket.layout.notices` | action | none | Top of `<main>`, above the status and error messages. Echo your own escaped HTML. |
| `docket.assistants.write` | filter | `true`, the `User` | Return `false` to stop AI assistants saving and organizing, for everyone or one account. |
| `docket.profile.sections` | action | the signed-in `User` | Profile page, after the password card. Echo your own escaped HTML. |
| `docket.public.footer` | action | the shared `ReadingList` | Public shared-list page, at the end of `<main>`. Echo your own escaped HTML. |

The menu is an array of groups keyed `main` (always shown, no label),
`library`, `add`, `manage` (Settings and Import & export) and `admin` (Admin
settings, Tools and System status, each only when permitted). Each group is `['label' => ..., 'icon' => ...,
'accent' => ..., 'items' => [...]]`, with items keyed by name. An item has a
`label`, a named `route` and a `pattern` (route names that mark it current),
and optionally `parameters` and `count`. `icon` is a file name in
`resources/icons` and `accent` a text color class that Docket already uses:
groups and the items in `main` show them, items inside a group do not. Add to
`main` for a top-level item, or to another group. A group with no items is not
drawn.

```php
use App\Models\User;
use App\Services\Hooks;

public function boot(Hooks $hooks): void
{
    $hooks->addFilter('docket.navigation', function (array $navigation): array {
        $navigation['manage']['items']['billing'] = ['label' => 'Billing', 'route' => 'billing.index',
            'pattern' => ['billing.*'], 'icon' => 'adjustments-horizontal'];

        return $navigation;
    });

    $hooks->addAction('docket.profile.sections', function (User $user): void {
        echo '<p>'.e($user->name).'</p>';
    });
}
```

### Permissions

Screens that belong to whoever runs the server are guarded by named
permissions. A self-hosted owner holds all of them; a hosted customer
(`DOCKET_HOSTED=true`) holds none.

| Permission | Covers |
| --- | --- |
| `view-status` | System status and its Dashboard card. |
| `run-tools` | The Tools page. |
| `install-updates` | Checking for and installing releases. |
| `manage-server` | Email, Backups and Server settings, the cron address and the installation reset. |
| `manage-fetching` | The whole Fetching & images tab, feed limits included. |

The `docket.permissions` filter receives the list of names and the `User`, and
returns the list to use, so an add-on can grant, remove or add names. An
unknown name, or no user, is denied. Console and queue code act as the
library's owner. Check them with `$user->can()` or `@can`, and guard routes
with `permission:<name>` (denied is a 404).

Decide by something the account cannot change, such as its library's key. Never
use the email address or name: people edit those themselves on their profile.

Permissions decide who sees what works. They do not reach what cannot work on
a shared server: the installer, updater, mail, backups, cron address and
installation reset stay off on hosted even when granted.

```php
use App\Services\Hooks;
use App\Services\Libraries;

public function boot(Hooks $hooks): void
{
    // The operator's own library sees System status, Tools and Fetching settings.
    $hooks->addFilter('docket.permissions', function (array $permissions): array {
        $library = app(Libraries::class)->current();

        return $library !== null && $library->key === config('services.operator.library')
            ? [...$permissions, 'view-status', 'run-tools', 'manage-fetching']
            : $permissions;
    });

    // A permission of the add-on's own: $user->can('view-billing').
    $hooks->addFilter('docket.permissions', fn (array $permissions): array => [...$permissions, 'view-billing']);
}
```

### Your own branding

An add-on can put another brand on Docket with these filters. Each receives
the current value and returns the new one; `App\Support\Branding` reads them.

| Filter | Value | Changes |
| --- | --- | --- |
| `docket.brand.name` | text | The product name in the menu, page titles, messages, emails, two-factor codes and the installed app. Starts as `APP_NAME`. |
| `docket.brand.tagline` | text or null | The line under the sign-in form. |
| `docket.brand.logo` | address or null | The square logo. Also receives the place: `menu` (dark background), `login` or `page` (light). In the dark theme, the login logo and wordmark sit on a light panel. |
| `docket.brand.wordmark` | address or null | A wide logo shown instead of the square one and the name. Also receives the place: `menu` or `login`. |
| `docket.brand.icons` | addresses keyed `icon`, `icon_dark`, `touch`, `app` (512 px) and `maskable` (512 px) | Browser tab and home screen icons. If `icon` changes, any other left alone uses it too. |
| `docket.brand.theme_color` | a color such as `#0f3d3e` | The browser's own bars and the installed app's window. |
| `docket.brand.stylesheets` | list of addresses | Stylesheets loaded after Docket's. Set `--docket-menu` for the menu background and `--color-teal-50` to `--color-teal-950` for buttons, links and highlights. The dark theme takes the hue of its links and focus rings from `--color-teal-600`. |
| `docket.brand.guide_url` | address or null | The **Guide** links. Also receives the page's slug. Null hides them. |
| `docket.brand.setup_prompt_url` | address or null | The instructions an AI app follows to connect itself, shown in the setup prompt. The default is this install's own `/connect/prompt.md`. Null hides the prompt. |
| `docket.brand.support_url` | address or null | **Report a problem**. Null hides it. |

Images and stylesheets must be served from the same site: the content
security policy blocks any other address, and inline styles.

```php
$hooks->addFilter('docket.brand.name', fn (): string => 'Reading Room');
$hooks->addFilter('docket.brand.logo', fn (?string $logo, string $place): string => $place === 'menu'
    ? '/vendor/reading-room/logo-light.svg'
    : '/vendor/reading-room/logo.svg');
$hooks->addFilter('docket.brand.stylesheets', fn (array $sheets): array => [...$sheets, '/vendor/reading-room/brand.css']);
```

In interface text, write `:app` inside `__()` for the product name. The name
stays Docket where it is the software itself: updates, the installer, commands
and logs, and the names of the browser add-ons and the iPhone Shortcut.

## Not in version 1

A wallabag-compatible API, RSS feeds, and multiple users.
The schema leaves room for them: multi-user means adding `user_id` and
widening the unique key to `(user_id, normalized_url)`.
