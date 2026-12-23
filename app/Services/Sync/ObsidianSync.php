<?php

namespace App\Services\Sync;

/**
 * Obsidian keeps its notes on the owner's computer, which the server cannot
 * reach: a script there fetches them, so the card only explains that.
 *
 * @since 0.23.0
 */
class ObsidianSync extends BaseDestination
{
    public function id(): string
    {
        return 'obsidian';
    }

    public function name(): string
    {
        return 'Obsidian';
    }

    public function icon(): string
    {
        return 'bookmark-square';
    }

    public function description(): string
    {
        return 'For notes kept on your own computer.';
    }

    public function beta(): bool
    {
        return true;
    }

    public function guide(): ?string
    {
        return 'obsidian';
    }

    public function sends(): bool
    {
        return false;
    }

    public function connected(): bool
    {
        return false;
    }

    public function run(int $deadline): array
    {
        return [0, 0];
    }
}
