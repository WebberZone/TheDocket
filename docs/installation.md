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
- `intl` is recommended.

## Install from a release ZIP

1. Download `docket-<version>.zip` from **Assets** in the [latest GitHub release](https://github.com/WebberZone/TheDocket/releases/latest).
2. Extract the ZIP and upload its contents to a directory outside the public web root where possible.
3. Set the site's document root to the app's `public/` directory. Do not point the domain at the app root.
4. Open `https://your-domain.example/install` in a browser.
5. Follow the requirements and setup screens. Set the site URL and timezone, then create the owner account.
6. Add the cron line shown by the installer, or configure the web-cron URL if your host does not provide cron.

The first person to finish setup on a fresh, public installation becomes its sole owner. Do not leave a new installation publicly reachable before you are ready to claim it.

## Updating

For a release ZIP installation:

1. Read the release notes and make a backup before changing files.
2. Download and extract the new release ZIP, then upload its files over the existing application.
3. Keep your existing `.env`, `database/database.sqlite` (or your configured database file), and `storage/` directory. They contain configuration, your saved links, and stored article images.
4. Sign in, open **Tools**, run **Run migrations**, then **Clear cache**.
5. Check that you can sign in and open a saved article.

Git checkouts can use `tools/update.sh`; that script is not included in the release ZIP. Docket does not yet have an in-app updater for ZIP installations.

## Source installation

For development, clone the repository, install PHP dependencies with Composer and JavaScript dependencies with npm, copy `.env.example` to `.env`, generate an app key, and build the assets with `npm run build`. See the repository README for development commands.
