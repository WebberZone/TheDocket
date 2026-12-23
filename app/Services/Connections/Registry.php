<?php

namespace App\Services\Connections;

use App\Enums\SettingsSection;
use App\Services\Hooks;

/**
 * The services of one kind. An add-on adds or removes one through the
 * registry's hook: the list is keyed by ID.
 *
 * @since 0.23.0
 *
 * @template T of Connection
 */
abstract class Registry
{
    public function __construct(private readonly Hooks $hooks) {}

    /**
     * The Settings tab the cards are on.
     */
    abstract public function section(): SettingsSection;

    abstract protected function hook(): string;

    /**
     * @return list<class-string<T>>
     */
    abstract protected function modules(): array;

    /**
     * @since 0.23.0
     *
     * @return array<string, T>
     */
    public function all(): array
    {
        $services = [];

        foreach ($this->modules() as $module) {
            $service = app($module);
            $services[$service->id()] = $service;
        }

        return array_filter($this->hooks->filter($this->hook(), $services), fn (Connection $service): bool => $service->available());
    }

    /**
     * @since 0.23.0
     *
     * @return ?T
     */
    public function find(string $id): ?Connection
    {
        return $this->all()[$id] ?? null;
    }
}
