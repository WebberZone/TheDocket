<?php

namespace App\Services\Addons;

use App\Services\Fetching\SafeHttpClient;
use App\Support\Docket;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class AddonUpdates
{
    public function __construct(
        private readonly AddonFiles $files,
        private readonly SafeHttpClient $http,
    ) {}

    public function available(Manifest $manifest): ?UpdateDocument
    {
        $json = Cache::get($this->key($manifest));

        return is_string($json) ? UpdateDocument::read($json) : null;
    }

    public function refresh(Manifest $manifest): ?UpdateDocument
    {
        $key = $this->key($manifest);
        $url = $manifest->github === null ? (string) $manifest->url : $this->githubDocument($manifest->github);
        if ($url === null) {
            Cache::forget($key);

            return null;
        }

        $json = $this->http->get($url, UpdateDocument::MAX_BYTES, 'application/json', 15, httpsOnly: true)->body;
        $update = UpdateDocument::read($json);
        if (! version_compare($update->version, $manifest->version, '>')) {
            Cache::forget($key);

            return null;
        }

        Cache::put($key, $json, now()->addDays(2));

        return $update;
    }

    /** @return array<string, array{name: string, update: UpdateDocument}> */
    public function notices(): array
    {
        $notices = [];
        foreach ($this->files->installed() as $id => $path) {
            try {
                $manifest = Manifest::read($path, $id);
                $update = $this->available($manifest);
                if ($update !== null) {
                    $notices[$id] = ['name' => $manifest->name, 'update' => $update];
                }
            } catch (RuntimeException) {
                continue;
            }
        }

        return $notices;
    }

    /** @return list<string> */
    public function checkAll(AddonManager $manager, bool $automatic = false): array
    {
        if (config('docket.hosted') || $this->files->disabled()) {
            return [];
        }

        $errors = [];
        foreach ($this->files->installed() as $id => $path) {
            try {
                $manifest = Manifest::read($path, $id);
                $update = $this->refresh($manifest);
                $state = $this->files->state($id);
                if ($automatic && ($state['automatic'] ?? false) && ($state['enabled'] ?? true) && $update?->requires->allows(Docket::VERSION)) {
                    $manager->update($id, $update->version, automatic: true);
                }
            } catch (Throwable $exception) {
                $errors[] = $id;
                Log::warning('Docket could not check or install an add-on update.', ['addon' => $id, 'exception' => $exception]);
            }
        }

        return $errors;
    }

    public function download(UpdateDocument $update, string $path): void
    {
        if (! $update->requires->allows(Docket::VERSION)) {
            throw new RuntimeException('The add-on update is incompatible with this version of Docket or PHP.');
        }

        $body = $this->http->get($update->download, AddonArchive::MAX_BYTES, 'application/zip', 60, httpsOnly: true)->body;
        if (! hash_equals($update->sha256, hash('sha256', $body))) {
            throw new RuntimeException('The add-on update failed its SHA-256 checksum.');
        }
        if (file_put_contents($path, $body) !== strlen($body)) {
            throw new RuntimeException('The add-on update could not be saved.');
        }
    }

    private function githubDocument(string $repo): ?string
    {
        $response = $this->http->api('GET', 'https://api.github.com/repos/'.$repo.'/releases/latest', maxBytes: 524_288, timeout: 15);
        if ($response->status === 404) {
            return null;
        }
        $release = json_decode($response->body, true);
        if ($response->status !== 200 || ! is_array($release) || ! is_array($release['assets'] ?? null)) {
            throw new RuntimeException('The GitHub add-on release could not be read.');
        }

        foreach ($release['assets'] as $asset) {
            if (is_array($asset) && ($asset['name'] ?? null) === 'update.json' && Manifest::https($asset['browser_download_url'] ?? null)) {
                return $asset['browser_download_url'];
            }
        }

        throw new RuntimeException('The latest GitHub add-on release is missing its update.json asset.');
    }

    private function key(Manifest $manifest): string
    {
        return 'docket.addon-update.'.hash('sha256', json_encode([$manifest->id, $manifest->version, $manifest->github, $manifest->url], JSON_THROW_ON_ERROR));
    }
}
