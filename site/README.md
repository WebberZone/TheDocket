# TheDocket website

The website is a pre-rendered Astro site deployed as Cloudflare Workers Static Assets.

```sh
pnpm install
pnpm run build
pnpm run deploy
```

The deploy script rebuilds `dist/` and publishes the `docket-site` Worker. Wrangler uses `wrangler.jsonc` to attach the `thedocket.uk` custom domain. Authenticate Wrangler with `wrangler login` before deploying from a new machine.
