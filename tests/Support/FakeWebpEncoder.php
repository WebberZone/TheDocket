<?php

namespace Tests\Support;

use App\Services\WebpEncoder;

class FakeWebpEncoder implements WebpEncoder
{
    public int $quality = 0;

    public function __construct(public bool $isAvailable = true, public ?string $encoded = null) {}

    public function available(): bool
    {
        return $this->isAvailable;
    }

    public function encode(string $bytes, int $quality): ?string
    {
        $this->quality = $quality;

        return $this->encoded;
    }
}
