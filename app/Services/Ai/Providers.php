<?php

namespace App\Services\Ai;

use App\Enums\SettingsSection;
use App\Services\Connections\Registry;

/**
 * The AI services the owner can choose from.
 *
 * @since 0.23.0
 *
 * @extends Registry<Provider>
 */
class Providers extends Registry
{
    public function section(): SettingsSection
    {
        return SettingsSection::Ai;
    }

    protected function hook(): string
    {
        return 'docket.ai.providers';
    }

    protected function modules(): array
    {
        return [ChatGptAccount::class, Anthropic::class, OpenAi::class, OpenRouter::class, Xai::class];
    }
}
