<?php

use App\Support\Cloudflare;

/*
|--------------------------------------------------------------------------
| Trusted proxies
|--------------------------------------------------------------------------
|
| Behind Cloudflare, nothing needs setting here: tick "Docket is behind
| Cloudflare" in Settings (the web installer does it for you when it runs
| through Cloudflare). This file is for other proxies.
|
| When Docket sits behind a reverse proxy or CDN, every request arrives
| from the proxy's address. Unless that proxy is trusted, the login
| throttle and the API rate limit see one shared IP for every visitor,
| and HTTPS terminated at the proxy looks like plain HTTP.
|
| DOCKET_TRUSTED_PROXIES takes:
|   (unset)      trust nobody, for a server that faces the internet directly
|   cloudflare   Cloudflare's published edge ranges (App\Support\Cloudflare)
|   *            whichever address connects, only when nothing but the
|                proxy can reach the server
|   a list       comma-separated IPs or CIDR ranges, e.g. 10.0.0.1,10.0.1.0/24
|
| "cloudflare" can be combined with a list: cloudflare,10.0.0.1.
|
| Only X-Forwarded-For and X-Forwarded-Proto are read from a trusted proxy
| (see bootstrap/app.php). The host comes from the Host header and
| APP_URL, never from X-Forwarded-Host, which some CDNs pass through from
| the visitor unchanged.
|
*/

$cloudflare = Cloudflare::IP_RANGES;

$configured = trim((string) env('DOCKET_TRUSTED_PROXIES', ''));

if ($configured === '' || $configured === '*' || $configured === '**') {
    $proxies = $configured === '' ? null : $configured;
} else {
    $proxies = [];

    foreach (array_filter(array_map('trim', explode(',', $configured))) as $entry) {
        $proxies = strtolower($entry) === 'cloudflare'
            ? array_merge($proxies, $cloudflare)
            : [...$proxies, $entry];
    }

    $proxies = array_values(array_unique($proxies));
}

return [
    'proxies' => $proxies,
];
