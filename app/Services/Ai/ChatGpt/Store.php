<?php

namespace App\Services\Ai\ChatGpt;

/**
 * Where the sign-in keeps what it must remember. Everything given to it may be
 * a credential, so an implementation encrypts it.
 *
 * @since 0.23.0
 */
interface Store
{
    /**
     * @return array<string, mixed>|null
     */
    public function read(string $name): ?array;

    /**
     * @param  array<string, mixed>|null  $value  null deletes
     */
    public function write(string $name, #[\SensitiveParameter] ?array $value): void;
}
