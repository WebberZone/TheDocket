---
title: Install Docket
description: Requirements and steps for installing Docket from an official release ZIP.
order: 1
---

Docket runs on your own PHP server and stores its library in SQLite. The easiest installation is the official release ZIP; you do not need Composer or Node for that route.

## Requirements

- PHP 8.3 or later with `pdo_sqlite` and SQLite FTS5, `mbstring`, `fileinfo`, `dom`, `xml`, `curl`, and `zip`.
- A web server such as Nginx or Apache, configured to serve the app's `public/` directory.
- A writable `storage/` directory and a cron facility, or a host that supports Docket's web-cron URL.
- `pdftotext` or PHP's `gd` extension is optional and lets Docket read the text of PDFs. Without either, PDFs still save and open.
- `intl` is recommended for consistent international-domain handling. It converts non-ASCII domain names to their standard IDN form when Docket compares URLs; without it, visually identical Unicode and punycode hostnames may not de-duplicate as the same link. It is not required to install Docket.

## Install from a release ZIP

1. Download `docket-<version>.zip` from **Assets** in the [latest GitHub release](https://github.com/WebberZone/TheDocket/releases/latest).
2. Extract the ZIP and upload its contents to a directory outside the public web root where possible.
3. Set the site's document root to the app's `public/` directory. Do not point the domain at the app root.
4. Open `https://your-domain.example/install` in a browser.
5. Follow the requirements and setup screens. Set the site URL and timezone, then create the owner account.
6. Add the cron line shown by the installer, or configure the web-cron URL if your host does not provide cron.

Docket's release ZIP includes the public front controller and the required image route. Its image URLs end in `/view` so hosts that treat `.webp`, `.png` and similar paths as static files still pass private article images through Laravel authentication. You should not need to add a host-specific Nginx rule for images.

The browser installer creates the database and runs the migrations on a fresh installation. **Tools → Run migrations** is only needed when updating an existing installation; it is not part of the first-install steps.

The first person to finish setup on a fresh, public installation becomes its sole owner. Do not leave a new installation publicly reachable before you are ready to claim it.

## Updating

For a release ZIP installation, open **Tools → Docket updates** and check for a stable release. The card shows the installed version, the latest version and the download size. Choose **View update details** to read what changed in each stable release since the version you have installed. **Install update** is on the card and in that window, and both run the same update. A progress screen lists each step as it happens: checking the release, downloading, verifying, unpacking, backing up, installing, updating the database and checking the new version. Keep the page open; Docket is briefly unavailable in the middle of the update and returns by itself. If a step fails, the screen names it and says whether the previous version was restored. Docket verifies the published SHA-256 checksum, backs up the application and SQLite database, applies the update and runs database migrations. Your configuration file, links and private images are kept. If the full history cannot be loaded, Docket shows the latest release notes instead and the update can still be installed.

Keep a separate backup before updating. The in-app updater requires a writable application directory, SQLite and enough free disk space for the staged release and rollback copy. It is not available for Git checkouts, read-only hosts or non-SQLite databases.

If the updater is unavailable, or you prefer to update manually:

1. Read the release notes and make a backup before changing files.
2. Download and extract the new release ZIP, then upload its files over the existing application.
3. Keep your existing `.env`, `database/database.sqlite` (or your configured database file), and `storage/` directory. They contain configuration, your saved links, and stored article images.
4. Sign in, open **Tools**, run **Run migrations**, then **Clear cache**.
5. Check that you can sign in and open a saved article.

Git checkouts can use the tools/update.sh script; it is not included in the release ZIP.

## Source installation

For development, clone the repository, install PHP dependencies with Composer and JavaScript dependencies with pnpm, copy `.env.example` to `.env`, generate an app key, and build the assets with `pnpm run build`. See the repository README for development commands.
