<?php

namespace Tests\Support;

use App\Contracts\LibraryResolver;
use App\Support\Library;

class FakeLibraryResolver implements LibraryResolver
{
    /** @var array<string, Library> */
    public array $libraries = [];

    public function __construct(public ?Library $first, Library ...$others)
    {
        foreach (array_filter([$first, ...$others]) as $library) {
            $this->libraries[$library->key] = $library;
        }
    }

    public function current(): ?Library
    {
        return $this->first;
    }

    public function find(string $key): ?Library
    {
        return $this->libraries[$key] ?? null;
    }
}
