<?php

namespace App\Services;

use App\Exceptions\ScreenshotRateLimited;
use App\Services\Fetching\SafeHttpClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CloudflareBrowserRun
{
    private const API = 'https://api.cloudflare.com/client/v4/accounts/';

    private const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

    public function __construct(private readonly SafeHttpClient $http) {}

    public function configured(): bool
    {
        return preg_match('/^[a-f0-9]{32}$/i', (string) settings('screenshots.cloudflare_account_id')) === 1
            && is_string(settings('screenshots.cloudflare_api_token'))
            && trim((string) settings('screenshots.cloudflare_api_token')) !== '';
    }

    public function capture(string $url): string
    {
        if (! $this->configured()) {
            throw new RuntimeException('Cloudflare Browser Run is not configured.');
        }

        $this->http->vet($url);

        $account = (string) settings('screenshots.cloudflare_account_id');
        $token = (string) settings('screenshots.cloudflare_api_token');
        $response = Http::withToken($token)
            ->accept('*/*')
            ->asJson()
            ->timeout((int) config('docket.screenshots.timeout', 40))
            ->connectTimeout(10)
            ->withOptions(['allow_redirects' => false, 'proxy' => ''])
            ->post(self::API.$account.'/browser-run/screenshot?cacheTTL=0', [
                'url' => $url,
                'actionTimeout' => 20000,
                'gotoOptions' => [
                    'waitUntil' => 'domcontentloaded',
                    'timeout' => 20000,
                ],
                'viewport' => [
                    'width' => 1280,
                    'height' => 1600,
                    'deviceScaleFactor' => 1,
                ],
                'screenshotOptions' => [
                    'type' => 'jpeg',
                    'quality' => 80,
                    'fullPage' => false,
                ],
            ]);

        if ($response->status() === 429) {
            $wait = $response->header('Retry-After');

            throw new ScreenshotRateLimited(ctype_digit($wait) ? (int) $wait : null);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Cloudflare Browser Run could not capture this page.');
        }

        $bytes = $response->body();
        if (strlen($bytes) > self::MAX_IMAGE_BYTES
            || strlen($bytes) < 4
            || ! str_starts_with($bytes, "\xFF\xD8\xFF")
            || ! str_ends_with($bytes, "\xFF\xD9")
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== 'image/jpeg') {
            throw new RuntimeException('Cloudflare Browser Run returned an invalid or oversized image.');
        }

        return $bytes;
    }
}
