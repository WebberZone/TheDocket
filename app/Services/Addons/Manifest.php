<?php

namespace App\Services\Addons;

use RuntimeException;

final class Manifest
{
    private const MAX_BYTES = 32_768;

    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $version,
        public readonly string $author,
        public readonly Requirements $requires,
        public readonly string $provider,
        public readonly string $namespace,
        public readonly ?string $github,
        public readonly ?string $url,
    ) {}

    public static function validId(string $id): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $id) === 1;
    }

    public static function https(mixed $url): bool
    {
        if (! is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($url);

        return ($parts['scheme'] ?? '') === 'https' && ! isset($parts['user']) && ! isset($parts['pass']);
    }

    public static function read(string $directory, string $id): self
    {
        $path = $directory.'/addon.json';
        $raw = ! is_link($path) && is_file($path) ? @file_get_contents($path, length: self::MAX_BYTES + 1) : false;
        $data = is_string($raw) && strlen($raw) <= self::MAX_BYTES ? json_decode($raw, true) : null;

        if (! self::validId($id) || ! is_array($data) || ($data['id'] ?? null) !== $id
            || ! self::text($data['name'] ?? null) || ! self::text($data['author'] ?? null)
            || ! Requirements::version($data['version'] ?? null)
            || ! self::className($data['provider'] ?? null) || ! is_string($data['namespace'] ?? null)
            || ! str_ends_with($data['namespace'], '\\') || ! self::className(substr($data['namespace'], 0, -1))
            || ! str_starts_with($data['provider'], $data['namespace'])) {
            throw new RuntimeException('The add-on manifest is missing or invalid.');
        }

        $updates = $data['updates'] ?? null;
        $github = is_array($updates) ? ($updates['github'] ?? null) : null;
        $url = is_array($updates) ? ($updates['url'] ?? null) : null;
        $validGithub = is_string($github) && preg_match('#^[a-zA-Z0-9-]+/[a-zA-Z0-9_.-]+$#D', $github) === 1
            && ! in_array(basename($github), ['.', '..'], true);
        if (! (($validGithub && $url === null) || ($github === null && self::https($url)))) {
            throw new RuntimeException('The add-on manifest needs one GitHub repository or HTTPS update URL.');
        }

        return new self(
            $id, $data['name'], $data['version'], $data['author'], Requirements::read($data['requires'] ?? null),
            $data['provider'], $data['namespace'], $github, $url,
        );
    }

    private static function text(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '' && strlen($value) <= 200;
    }

    private static function className(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= 250
            && preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D', $value) === 1;
    }
}
