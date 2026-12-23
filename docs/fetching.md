---
title: Fetching and images
description: Control how pages are downloaded and how many images are kept with each article.
section: Saving
order: 7
---

Open **Admin settings → Fetching & images**. The defaults suit most servers. Hosted Docket does not show this tab.

| Setting | Default | What it does |
| --- | --- | --- |
| **Fetch timeout (seconds)** | 20 | How long to wait for a page. 2 to 120. |
| **Largest page fetched (KB)** | 5120 | Larger downloads are abandoned. |
| **Fetch attempts** | 3 | Tries before a queued fetch records a failure. |
| **Fetch backoff (seconds)** | 30, 300 | Waits between tries. |
| **Images saved per article** | 40 | Includes the lead image. `0` saves none. |
| **Convert saved images to WebP** | on | Smaller files. Needs PHP's GD with WebP support. |
| **WebP quality** | 80 | 40 to 95. |
| **Import spacing (seconds)** | 10 | Gap between fetches after a large import. |

Hosted Docket always converts images to WebP.

The same tab holds the [feed limits](/docs/feeds/).

## Images

Docket downloads an article's images to private storage, so the article survives if the site changes. Each image may be up to 5 MB and an article up to 25 MB in total. SVG images are not kept. An image that cannot be kept is left out of the saved article, which never loads pictures from another site.

To shrink images you already have, use the [Media library](/docs/media-library/).
