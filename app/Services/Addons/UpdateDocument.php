<?php

namespace App\Services\Addons;

use RuntimeException;

final class UpdateDocument
{
    public const MAX_BYTES = 131_072;

    public function __construct(
        public readonly string $version,
        public readonly string $download,
        public readonly string $sha256,
        public readonly Requirements $requires,
        public readonly string $changelog,
    ) {}

    public static function read(string $json): self
    {
        $data = json_decode($json, true);
        if (! is_array($data) || ! Requirements::version($data['version'] ?? null)
            || ! Manifest::https($data['download'] ?? null)
            || ! is_string($data['sha256'] ?? null) || ! preg_match('/^[0-9a-f]{64}$/iD', $data['sha256'])
            || ! is_string($data['changelog'] ?? null)) {
            throw new RuntimeException('The add-on update document is invalid.');
        }

        return new self($data['version'], $data['download'], strtolower($data['sha256']), Requirements::read($data['requires'] ?? null), $data['changelog']);
    }
}
