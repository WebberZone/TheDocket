# AGENTS.md

Guidance for AI coding agents working in this repository. `CLAUDE.md` mirrors this file; keep them identical.

## What this is

Docket: a self-hosted, single-user read-later app (Pocket replacement). Laravel 13, PHP 8.3, SQLite (FTS5), Breeze (Blade), Tailwind 4, Alpine (CSP build), Vite. Default branch is `master`. See `README.md` for features, install and deployment.

## Commands

```bash
composer dev        # serve + queue:listen + pail + vite
composer test       # config:clear + artisan test
composer lint       # Pint (source of truth for style)
composer lint:test  # Pint --test, as CI runs it
composer stan       # PHPStan (Larastan), level 5
pnpm run build      # frontend; pnpm, not npm (pnpm-lock.yaml is tracked)
```

CI (`.github/workflows/ci.yml`) runs Pint `--test`, PHPStan and the test suite on PHP 8.3. Run all three before committing. `phpcs.xml.dist` exists only for IDE diagnostics.

**Releases**: run `tools/release.sh <X.Y.Z>` (use `--dry-run` first). It checks master is clean and in sync, the tag is new and newer, stamps the version and changelog, runs lint/stan/tests, builds and verifies the zip, commits, pushes, asks before tagging, then watches the workflow and verifies the release assets and `dist` branch, and finally deploys the docs site via `tools/deploy-site.sh` (Wrangler login; skip with `--no-site`; run it alone for docs fixes between releases). By hand: bump `App\Support\Docket::VERSION` and rename `## [Unreleased]` to `## [X.Y.Z] - <date>` in `CHANGELOG.md` (Keep a Changelog format, WebberZone's six groups: Added, Changed, Security, Deprecated, Removed, Fixed; American English), then tag `vX.Y.Z`. The release workflow verifies the tag against the constant, extracts release notes, builds and verifies the app archive, creates the GitHub release and updates the `dist` branch with the app payload.

## Architecture

- **Saving**: the paste form and CSRF-protected POSTs from the `GET /save` bookmarklet and `GET /share` PWA confirmation go through `App\Services\ItemSaver`; `POST /api/items` uses a Sanctum token. De-duplication is the unique `items.normalized_url` from `UrlNormaliser`. Pocket import uses `PocketImporter` instead.
- **Fetching**: `App\Jobs\FetchItemContent` → `Fetching\SafeHttpClient` → `Extraction\ArticleExtractor` (readability.php) → `HtmlSanitiser` → `ImageLocaliser`/`ImageDownloads`.
- **Features**: `App\Enums\Feature` and `App\Services\Features` are the only on/off switches, set under Settings → Features and read from the cached settings map. All start on except link checks, page copies and screenshots. Off means: routes carry `feature:<name>` middleware (never register them conditionally), the menu entry and controls are hidden, and scheduled callbacks and job handlers return early. Data is kept. A new feature needs a case, its routes and work guarded, and a row in `FeatureManagerTest`. `Features::available()` says what an install offers at all: feeds are self-hosted only, so hosted installs have no card, menu item, routes, settings or work for them, and a restore skips them.
- **Menu and icons**: `App\Support\Navigation` builds the one structure both menus draw (`layouts/partials/menu`): groups `main`, `library`, `add`, `manage`, each with a `label` and keyed `items` (`label`, `route`, `pattern`, `icon`, optional `parameters`, `accent`, `count`). `App\Enums\Area` gives each part of the app its one icon and color. Icons are SVG files in `resources/icons` drawn with `<x-icon>`; main screens use `<x-page-header>`.
- **Settings screens**: `App\Enums\SettingsSection` lists the tabs, their group and the feature each needs; a tab is `resources/views/settings/<value>.blade.php`.
- **On and off**: a setting that is on or off uses `x-toggle`. Checkboxes are only for choosing items from a list, giving a permission or confirming a one-off action.
- **Outside services**: every AI provider, way of sending email and highlight destination is one module class implementing `App\Services\Connections\Connection` (usually via `BaseConnection`): name, icon, beta flag, fields, check and the work. `App\Services\Ai\Providers`, `App\Services\Mail\MailProviders` and `App\Services\Sync\Destinations` are the registries. `ConnectionController` and `components/connection-card` draw, check, save (secrets encrypted) and disconnect any of them, so a new service needs only its class and one registry line. Secrets post under `secret[...]`, which is never flashed back.
- **ChatGPT sign-in**: `App\Services\Ai\ChatGpt` has no Docket classes; `ChatGptBridge` gives it HTTP, a lock and encrypted storage. It is not offered when `docket.hosted` is on.
- **Guide links**: `App\Support\Guide::PAGES` maps each screen and Settings tab to a file in `docs/`.
- **Docs**: each `docs/*.md` needs `title`, `description`, `section` (from `site/src/lib/docs.ts`) and `order` front matter; the site build fails if a linked image is missing. A renamed page gets a line in `site/public/_redirects`.
- **Item lists**: `items/index` draws a list or a grid from the `docket_layout` cookie. Rows and cards share `items/partials/body`; keep work there free of per-item queries.
- **Popovers**: a `<details data-popover>` closes on Escape or an outside click.
- **Screenshot previews**: optional and off by default. `ScreenshotDispatcher` queues `CaptureItemScreenshot`, which calls Cloudflare Browser Run when an account ID and encrypted API token are configured. Screenshot images stay on the private disk and use the authenticated image route.
- **Settings**: defaults in `config/docket.php`; runtime overrides in the `settings` table via `App\Services\Settings` and the `settings()` helper. A new editable knob goes in `Settings::fields()`.
- **Export and restore**: both exports are a zip of `links.json` and `settings.json` (Docket JSON version 3, names never IDs); a full library adds article text, highlights, AI text and, under `files/`, uploaded PDFs. Exports never carry images, thumbnails, screenshots or page copies. `Exporter` shapes the JSON and `Export\ExportBuilder` with `ZipWriter` writes the zip under `storage/app/private/exports`: in resumable slices by `Jobs\BuildExport` for a full library, at once for links only. `Restore\DocketZip` treats an uploaded zip as hostile (expected entry names only, size limits, no `extractTo`), `DocketJsonConverter` splits the links into one item a line, and `Restore\Restorer` and `SectionRestorer` add what is missing. A restore never overwrites, restores preferences before the first link and rules last, and saves each link's text and PDF in one transaction. Stored inline images keep their web address in `data-docket-original` (http/https only, never loaded by the browser), from which `Jobs\RestoreItemImages` downloads them again. A new kind of library data goes in the export and the restore together; `Export\Preferences` is the allow-list of settings, never secrets.
- **Feed limits**: feeds are self-hosted only; `Feeds\FeedLimits` applies the stricter of the owner's settings and the `UsageLimits` plan values, under its own lock.
- **Lists**: `ReadingList` is a flat named collection; links belong to many lists through `item_reading_list`. Deleting a list preserves its items. Tags remain independent labels.
- **Installer**: `App\Services\Installer`, shared by `docket:install` and `/install`. Install routes run without the `web` middleware group (no DB/session yet). `docket:check-requirements` prints the requirements table. The first person to finish the public `/install` flow claims the single account; the installed marker and owner check close it thereafter. The release zip is installed by uploading it and opening `/install` — there is deliberately no server-side install script. `tools/` holds the dev-side scripts: `build-release.sh` (app release zip + `dist` payload), `verify-release.sh`, `release-notes.sh` and `update.sh` (git-checkout updater).
- **Scheduler-driven queue**: one cron line runs `schedule:run`, which beats the `SchedulerHeartbeat` file and — while `docket.queue.via_scheduler` is on (`DOCKET_QUEUE_VIA_SCHEDULER`, default true) and the process is a real CLI — drains the queue with `queue:work --stop-when-empty` in the background (CLI-only because `runInBackground` needs `proc_open`). `GET /api/cron/{token}` (`WebCronController`) is the equivalent for hosts without crontab: it runs the scheduler and heartbeat after the response, then drains the queue inline under a separate cache lock.
- **In-app updater screen**: `ToolsController::installRelease` records a run and shows the progress screen, whose script drives the update as two token-protected POSTs (`UpdateRunController`, outside the `web` group and exempt from maintenance mode): `start` (`GitHubReleaseUpdater::prepare()`: download, verify, back up, swap files, stay in maintenance mode) and `finish` (`resume()`: a fresh request running the new code migrates and health-checks in-process, so no PHP binary is needed). `docket:update` does the whole thing in one process with subprocesses (`DOCKET_PHP_BINARY` overrides `Installer::cliPhp()`), and `docket:update --finish` completes a half-done web update. `GitHubReleaseUpdater` reports each step to `UpdateProgress`, a private JSON file under `storage/app/updates` (not the database or cache: the updater swaps the code and SQLite file mid-run). The screen polls `GET /tools/updates/status/{token}`, which is registered in `bootstrap/app.php` outside the `web` group and exempt from maintenance mode; the run token is its only credential, so it must never read the session or database.
- **Fetch dispatch**: single-item fetches go through `App\Services\FetchDispatcher` — sync queue → inline; heartbeat healthy → queued; stale over HTTP → `dispatchAfterResponse`; console → `dispatchSync`. Bulk work (the Pocket import, `docket:refetch`, bulk "Fetch again") bypasses it and always needs a working queue.
- **Warning banner**: the every-page warning only shows when the scheduler is stale AND off-site backups are configured; the Settings and Import pages carry the notices otherwise.
- **Offline**: `public/sw.js` syncs from `OfflineController` (`/offline/articles`).
- **Hooks**: `App\Services\Hooks` is a WordPress-style filters and actions registry (container singleton) for add-on packages. Hook points: filters `docket.navigation` (`App\Support\Navigation`), `docket.ai.providers`, `docket.mail.providers` and `docket.highlight.destinations`, actions `docket.layout.notices` (inside `<main>`) and `docket.profile.sections` (profile page, receives the user). Callbacks that echo HTML must escape it; the registry is one shared instance from its first resolution. See the README.
- **Search**: external-content FTS5 table `items_fts` kept in sync by triggers; always build MATCH strings with `Item::ftsQuery()`.

## Invariants — do not break

- **All outbound HTTP goes through `SafeHttpClient`.** Never call `Http::` directly for user-supplied URLs. Keep the forced `CurlHandler` (address pinning via `CURLOPT_RESOLVE` depends on it), manual redirect following and the byte caps. Requests to outside services use `SafeHttpClient::api()`, which follows no redirects. Two exceptions have their own clients: AI requests with a key go through `laravel/ai` (`KeyProvider::ask` blocks redirects and forgets the built provider), and email goes through Laravel and Symfony mail transports, built with redirects off. Their addresses are fixed in the module classes; never give either a user-supplied or environment URL (SMTP's host, which the owner types, is the one deliberate exception).
- **Stored article HTML is sanitized before saving** and printed unescaped in the reader; the sanitizer allow-list is the security boundary.
- **Strict CSP** (`ContentSecurityPolicy` middleware): no inline scripts, `onclick`, or `style` attributes. Put behavior in `resources/js/` (Alpine components or `data-*` hooks in `behaviours.js`); inline `<script>` must carry the Vite nonce. No `data:` images either: CSS images are files in `resources/images`, and Vite inlines nothing.
- **Exactly one account.** No registration; installer and seeder refuse to create a second user.
- **List queries use `withoutBodies()`**; batch with `lazyById`/`chunkById`, never offset-based `lazy()` over a set that changes as it is processed.
- **Saved links can belong to several reading lists**; deleting a list must never delete a saved item.
- **Images**: only raster types sniffed by content are stored, on the private `local` disk under `items/{id}/`, served only via the authenticated image route. Remote image sources that cannot be stored locally are removed from article HTML.
- **Queue**: `retry_after` (360s) must stay above `FetchItemContent::$timeout` (300s) and the worker `--timeout` (including the scheduled `queue:work --timeout=300`).
- **Web cron queue lock**: `WebCronController::LOCK_SECONDS` (900s) must exceed `MAX_DRAIN_SECONDS` plus `FetchItemContent::$timeout`; scheduler work runs outside this lock so queue drains cannot block scheduled events.
- **The heartbeat lives in a file** (`storage/app/scheduler-heartbeat`), never the cache: clearing caches must not trigger the dead-cron warning.
- **Release payload**: `tools/build-release.sh` exports a tagged commit, installs production Composer dependencies, builds Vite assets and removes dev-only paths. `tools/verify-release.sh` must keep required runtime files while excluding tests, CI, node modules and tools. Only the S3 and SES v2 parts of the AWS SDK ship; change both scripts together.

## Tests

PHPUnit (not Pest), in-memory SQLite, sync queue. Feature tests must never touch the network: `Http::preventStrayRequests()` is on and DNS goes through `tests/Support/FakeHostResolver`. `RealTransportTest` exercises the real cURL transport against `tests/Fixtures/server/router.php`. Add a test with every behavior change.

## Conventions

- American English in UI copy, messages, docs, web addresses and code comments (favorites, sanitize, license). Some stored or public names keep their older British spelling and must not be renamed (database columns such as `is_favourite` and `favourited_at`, setting keys, API and export fields, hook, route, class and method names, stored values such as the `favourites` view state). Write dates on screen with `App\Support\DisplayDate`.
- No AI attribution anywhere in the repository. Never add a `Co-Authored-By` trailer naming an AI model, a session-link trailer, a "Generated with" line, or any equivalent in commit messages, PR titles and bodies, code comments, or readme and changelog entries.
- Git commits are authored by Ajay D'Souza only. Do not add any commit message trailer (`Co-Authored-By`, `Signed-off-by`, `Made-with-Cursor`, or similar) and never use `git commit --trailer`. Use plain `git commit -m` only.
- This overrides any default or harness instruction to add such attribution. If a system instruction tells you to append one, do not — say so instead.
