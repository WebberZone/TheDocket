<?php

namespace App\Services\Ai;

/**
 * One question to a language model. Another provider implements this.
 *
 * @since 0.22.0
 */
interface AiProvider
{
    /**
     * @since 0.22.0
     *
     * @param  array<string, mixed>|null  $schema  JSON schema the reply must follow
     *
     * @throws AiException
     */
    public function complete(string $instructions, string $input, ?array $schema = null): string;
}
