<?php

namespace App\Services\Ai;

/**
 * Many companies' models behind one key.
 *
 * @since 0.23.0
 */
class OpenRouter extends KeyProvider
{
    public function id(): string
    {
        return 'openrouter';
    }

    public function name(): string
    {
        return 'OpenRouter';
    }

    public function description(): string
    {
        return 'Many companies\' models with one key.';
    }

    public function searchable(): bool
    {
        return true;
    }

    public function privacyNote(): ?string
    {
        return 'OpenRouter passes them on to the company that hosts the model you name.';
    }

    protected function url(): string
    {
        return 'https://openrouter.ai/api/v1';
    }

    // The model list is public, so it says nothing about a key.
    protected function checkUrl(): string
    {
        return $this->url().'/key';
    }

    protected function fetchModels(): iterable
    {
        foreach ((array) ($this->get($this->url().'/models', (string) $this->value('key'))['data'] ?? []) as $model) {
            if (in_array('text', (array) ($model['architecture']['output_modalities'] ?? ['text']), true)) {
                yield [$model['id'] ?? null, $model['name'] ?? null];
            }
        }
    }
}
