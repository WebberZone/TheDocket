---
title: Server settings
description: Tell Docket how visitors reach it and see whether background tasks are running.
section: Running Docket
order: 1
---

Open **Admin settings → Server**. Hosted Docket has no **Server** tab.

## Network

Turn on **Docket is behind Cloudflare** if visitors reach Docket through Cloudflare's proxy (the orange cloud in Cloudflare DNS). Docket then sees each visitor's real address, so sign-in limits apply per visitor, and recognizes HTTPS that ends at Cloudflare. Docket tells you if it notices Cloudflare and the switch is off.

Behind another reverse proxy, set `DOCKET_TRUSTED_PROXIES` in `.env`: `*` if only the proxy can reach the server, or a list of IP addresses and ranges. Without either, every visitor appears to come from the proxy.

## Background tasks

**Status** shows whether the scheduler has run lately. The page gives you the cron line and the web cron URL. See [Backups and the scheduler](/docs/backups-and-scheduler/). **Regenerate the cron URL** replaces the secret; any service using the old URL stops working.

## Info

This lists values that live in `.env` or `config/docket.php` on the server, not in the app.
