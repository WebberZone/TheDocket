<?php

namespace App\Services\Ai;

use App\Services\Connections\Connection;

/**
 * An AI service the owner can choose.
 *
 * @since 0.22.0
 */
interface Provider extends Connection
{
    /**
     * Blank when the owner has to name the model.
     */
    public function defaultModel(): string;

    /**
     * The models that can write text, by ID, or null when the list cannot be
     * loaded.
     *
     * @return array<string, string>|null
     */
    public function models(): ?array;

    public function refreshModels(): void;

    /**
     * Whether the list is too long to pick from without searching.
     */
    public function searchable(): bool;

    /**
     * Who pays for a request.
     */
    public function billing(): string;

    /**
     * Anything else the owner should know about where text goes.
     */
    public function privacyNote(): ?string;

    /**
     * @throws AiException
     */
    public function ask(Question $question): Answer;
}
