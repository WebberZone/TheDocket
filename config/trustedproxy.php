<?php

/*
|--------------------------------------------------------------------------
| Trusted proxies
|--------------------------------------------------------------------------
|
| When Docket sits behind a reverse proxy or CDN, every request arrives
| from the proxy's address. Unless that proxy is trusted, the login
| throttle and the API rate limit see one shared IP for every visitor,
| and HTTPS terminated at the proxy looks like plain HTTP.
|
| DOCKET_TRUSTED_PROXIES takes:
|   (unset)      trust nobody, for a server that faces the internet directly
|   cloudflare   Cloudflare's published edge ranges (listed below)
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

// https://www.cloudflare.com/ips/ (checked December 2026).
$cloudflare = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
    '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
    '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
    '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
    '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
];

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
