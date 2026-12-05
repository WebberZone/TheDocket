# Changelog

All notable changes to this project are documented in this file, in the
Keep a Changelog format. This file is the single source for release
notes: the release workflow extracts a version's section from it
(`tools/release-notes.sh`). It never ships in the release zip.

## [0.10.0]

### Added

- Named reading lists with many-to-many item membership, list-aware saving and a global quick-add button.
- Explanations for the Unread, Archive, Favourites, Tags and Lists views.
- Astro user documentation sourced from Markdown in `docs/` and published with the Cloudflare Worker site.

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
