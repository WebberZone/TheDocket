<?php

namespace App\Services\Ai;

use App\Services\Connections\BaseConnection;
use Illuminate\Support\Facades\Cache;

/**
 * The model list, kept for a day, and what every provider shares.
 *
 * @since 0.23.0
 */
abstract class BaseProvider extends BaseConnection implements Provider
{
    private const MODEL_NAME = '/^[A-Za-z0-9][A-Za-z0-9._:\/-]*$/';

    /** Names that plainly cannot write text. */
    private const NOT_TEXT = '/embed|image|dall-e|sora|video|audio|tts|whisper|transcribe|realtime|moderation|rerank/i';

    protected function prefix(): string
    {
        return 'ai';
    }

    public function icon(): string
    {
        return 'sparkles';
    }

    public function defaultModel(): string
    {
        return (string) config('docket.ai.models.'.$this->id());
    }

    public function searchable(): bool
    {
        return false;
    }

    public function billing(): string
    {
        return $this->name().' charges your account for each request.';
    }

    public function privacyNote(): ?string
    {
        return null;
    }

    /**
     * Without a model the buttons on articles stay hidden.
     *
     * @since 0.23.1
     */
    public function problem(): ?string
    {
        return $this->connected() && app(AiSettings::class)->model($this) === '' ? 'Choose a model to finish setting this up.' : null;
    }

    public function models(): ?array
    {
        $cached = Cache::get($this->cacheKey());

        if (is_array($cached)) {
            return $cached['models'];
        }

        try {
            $models = $this->textModels($this->fetchModels());
        } catch (AiException) {
            $models = null;
        }

        // A failure is kept briefly, so the settings page does not wait on it every time.
        Cache::put($this->cacheKey(), ['models' => $models], $models === null ? now()->addMinutes(5) : now()->addDay());

        return $models;
    }

    public function refreshModels(): void
    {
        Cache::forget($this->cacheKey());
    }

    public function save(array $values): void
    {
        parent::save($values);
        $this->refreshModels();
        app(AiSettings::class)->connected($this->id());
    }

    public function disconnect(): void
    {
        parent::disconnect();
        $this->refreshModels();
    }

    /**
     * @return iterable<array{0: mixed, 1: mixed}> each model's ID and name, as the service gave them
     *
     * @throws AiException
     */
    abstract protected function fetchModels(): iterable;

    /**
     * An ID goes back into requests, so only an ordinary one is kept.
     *
     * @param  iterable<array{0: mixed, 1: mixed}>  $models
     * @return array<string, string>
     */
    private function textModels(iterable $models): array
    {
        $kept = [];

        foreach ($models as [$id, $name]) {
            if (! is_string($id) || strlen($id) > 128 || preg_match(self::MODEL_NAME, $id) !== 1 || preg_match(self::NOT_TEXT, $id) === 1) {
                continue;
            }

            $kept[$id] = is_string($name) && $name !== '' ? mb_substr($name, 0, 128) : $id;
        }

        ksort($kept);

        return $kept === [] ? throw new AiException('The AI service listed no models.') : $kept;
    }

    private function cacheKey(): string
    {
        return 'docket:ai-models:'.$this->id();
    }
}
