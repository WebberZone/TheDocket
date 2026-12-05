---
title: Optional browser screenshot previews
description: Set up the separate, self-hosted renderer that captures page screenshots and stores them privately in Docket.
order: 11
---

Docket normally uses a page's featured image and then a bundled placeholder. Browser screenshots are optional and off by default. They need a separate Docker renderer because the page being captured is untrusted content; Chromium is not installed in Docket's application ZIP.

When enabled, Docket sends the saved page URL to your self-hosted renderer (on the same server by default). The renderer opens it in a new, temporary browser context with no Docket cookies, account data or saved browser state. Its browser can reach the public web only through Docket's DNS-checking egress proxy. The renderer returns a JPEG; Docket validates it, stores it on the private disk and serves it only to a signed-in user. A failed capture keeps the previous screenshot and featured-image fallback.

## Requirements

- Docker Engine and the Docker Compose plugin on the same host as Docket.
- About 1 GB of memory available to the browser container and 1 CPU core.
- A matching `docket-renderer-<version>.zip` from the Docket GitHub release.
- A working Docket queue/scheduler for automatic screenshots. Manual captures also work without a scheduler, after the browser response has been sent.

The renderer uses a pinned Playwright/Chromium version and runs as a non-root user with Chromium's sandbox, a Docker seccomp profile that permits the user namespaces Chromium needs, resource limits and a separate network. The worker container opts out of the host AppArmor profile because Ubuntu's default profile can prevent Chromium from creating its sandbox; its filesystem, capabilities, seccomp calls and network access remain restricted by Docker. The browser has no direct Internet network. Only the proxy has public egress, and it checks and pins each resolved IP before connecting. Its queue is a private Docker-managed volume mounted only into the API and worker containers. Do not expose the proxy or API port to the public Internet.

## Install the renderer

1. Download `docket-renderer-<version>.zip` from the same GitHub release as the Docket application ZIP. Extract it to a directory on the Docket host, for example `/opt/docket-renderer/`.
2. Create a random token and the renderer's environment file:

   ```sh
   cd /opt/docket-renderer
   umask 077
   printf 'DOCKET_SCREENSHOT_API_TOKEN=%s\n' "$(openssl rand -hex 32)" > .env
   ```

3. Start the renderer:

   ```sh
   docker compose config --quiet
   docker compose up --build -d
   docker compose ps
   ```

   The API listens on `127.0.0.1:8787` by default. The browser worker and proxy have no published ports.

4. Add these values to Docket's `.env`, using the exact same token:

   ```dotenv
   DOCKET_SCREENSHOT_RENDERER_URL=http://127.0.0.1:8787
   DOCKET_SCREENSHOT_API_TOKEN=your-64-character-token
   ```

   Keep the token secret. Then rebuild Laravel's cached configuration:

   ```sh
   php artisan config:clear
   php artisan config:cache
   ```

5. Sign in to Docket, open **Settings**, enable **Capture browser screenshot previews**, and save.

The renderer and Docket must share the host's loopback interface for the default HTTP address. If Docket runs inside another container, use a private, authenticated HTTPS endpoint reachable from that container; do not publish the renderer API on a public interface.

## Capture and refresh

Docket requests a screenshot after a successful article fetch. It runs as a separate queue job, so a browser or renderer failure does not change the article's fetch status. Open the saved link and choose **Capture screenshot preview** to request one manually. Docket limits repeat requests for the same link and keeps the previous preview until a new image has been validated and stored.

The preview is captured at 1280 × 1600 pixels and is not a full-page archive. The browser stops after a short timeout, limits the number of requests and total response bytes, and stores a JPEG of at most 5 MB. Some sites block automated browsers or do not finish loading; their existing featured image or the Docket placeholder remains available.

## Troubleshooting and removal

- Check `docker compose ps` and `docker compose logs api worker proxy` in the renderer directory. Logs do not include the saved page URL or API token.
- If capture jobs stay pending, check the Docket scheduler on **Settings → Background tasks** and verify the worker is healthy.
- If Docket cannot connect, confirm the renderer is listening on loopback and both `.env` files contain the same token. After changing Docket's `.env`, run `php artisan config:clear` and `php artisan config:cache` again.
- Turn the setting off to stop new captures. Docket continues to show the most recent screenshot, then the featured image, then the placeholder. Delete screenshot files from the private `storage/app/items/` directory only if you want to remove existing previews; take a backup first.
- To remove the renderer, turn the setting off, remove the two renderer values from Docket's `.env`, clear and rebuild the config cache, then run `docker compose down` in the renderer directory. The screenshots already saved by Docket remain private on its storage disk.
