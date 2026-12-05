<?php

namespace App\Services;

interface WebpEncoder
{
    public function available(): bool;

    public function encode(string $bytes, int $quality): ?string;
}
