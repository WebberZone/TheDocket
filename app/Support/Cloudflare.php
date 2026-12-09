<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Cloudflare's published edge address ranges, used to recognise requests
 * that reach Docket through Cloudflare's proxy.
 */
final class Cloudflare
{
    /**
     * https://www.cloudflare.com/ips/ (checked December 2026).
     *
     * @var list<string>
     */
    public const IP_RANGES = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /**
     * Whether an address (normally REMOTE_ADDR) is a Cloudflare edge.
     */
    public static function isEdge(?string $address): bool
    {
        return is_string($address) && $address !== '' && IpUtils::checkIp($address, self::IP_RANGES);
    }
}
