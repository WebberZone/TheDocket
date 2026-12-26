---
title: Install Docket
description: Requirements and steps for installing Docket from an official release ZIP.
section: Getting started
order: 1
---

Docket runs on your own PHP server and stores its library in SQLite. The easiest installation is the official release ZIP; you do not need Composer or Node for that route. If you would rather not run a server, [ISentThis](https://isentthis.com) is the hosted version, opening soon.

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

![The installer's requirements check with every item passing](images/installation-requirements.png)

6. Add the cron line shown by the installer, or set up the web-cron URL if your host has no cron. See [Backups and the scheduler](/docs/backups-and-scheduler/).

Docket's release ZIP includes the public front controller and the required image route. Its image URLs end in `/view` so hosts that treat `.webp`, `.png` and similar paths as static files still pass private article images through Laravel authentication. You should not need to add a host-specific Nginx rule for images.

The browser installer creates the database and runs the migrations on a fresh installation. **Tools → Run migrations** is only needed when updating an existing installation; it is not part of the first-install steps.

The setup form also has **Choose your features**: switch off what you will not use. You can change these later under **Settings → Features**.

The first person to finish setup on a fresh, public installation becomes its sole owner. Do not leave a new installation publicly reachable before you are ready to claim it.

## Updating

Open **Tools → Docket updates**. The [Tools guide](/docs/tools/#update-docket) covers the in-app updater and the manual steps.

## Source installation

For development, clone the repository, install PHP dependencies with Composer and JavaScript dependencies with pnpm, copy `.env.example` to `.env`, generate an app key, and build the assets with `pnpm run build`. See the repository README for development commands.

## What to do next

- [Save your first link](/docs/saving-links/).
- [Turn off the features you do not use](/docs/features/).
- [Set up email](/docs/email/), so Docket can send a password reset.
- [Bring your library from another app](/docs/import-and-export/).
