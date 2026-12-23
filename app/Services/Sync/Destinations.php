<?php

namespace App\Services\Sync;

use App\Enums\SettingsSection;
use App\Services\Connections\Registry;

/**
 * The places highlights can go.
 *
 * @since 0.23.0
 *
 * @extends Registry<HighlightDestination>
 */
class Destinations extends Registry
{
    public function section(): SettingsSection
    {
        return SettingsSection::Sync;
    }

    /**
     * Those the server sends to and the owner has connected.
     *
     * @since 0.23.0
     *
     * @return array<string, HighlightDestination>
     */
    public function sending(): array
    {
        return array_filter($this->all(), fn (HighlightDestination $destination): bool => $destination->sends() && $destination->connected());
    }

    protected function hook(): string
    {
        return 'docket.highlight.destinations';
    }

    protected function modules(): array
    {
        return [ReadwiseSync::class, NotionSync::class, ObsidianSync::class];
    }
}
