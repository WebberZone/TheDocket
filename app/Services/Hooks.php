<?php

namespace App\Services;

use Illuminate\Container\Attributes\Singleton;

/**
 * A small WordPress-style registry of filters and actions, so an add-on
 * package can extend the interface without the app knowing about it.
 *
 * @since 0.23.0
 */
#[Singleton]
class Hooks
{
    /**
     * Callbacks by kind ('filter' or 'action'), hook name and priority.
     *
     * @var array<string, array<string, array<int, list<callable>>>>
     */
    private array $callbacks = ['filter' => [], 'action' => []];

    /**
     * Register a callback that receives a value and returns it, changed or not.
     *
     * @since 0.23.0
     */
    public function addFilter(string $name, callable $callback, int $priority = 10): void
    {
        $this->callbacks['filter'][$name][$priority][] = $callback;
    }

    /**
     * Pass a value through every callback on a filter, lowest priority first.
     * Without callbacks the value comes back unchanged.
     *
     * @since 0.23.0
     */
    public function filter(string $name, mixed $value, mixed ...$args): mixed
    {
        foreach ($this->sorted('filter', $name) as $callback) {
            $value = $callback($value, ...$args);
        }

        return $value;
    }

    /**
     * Register a callback that runs when an action fires.
     *
     * @since 0.23.0
     */
    public function addAction(string $name, callable $callback, int $priority = 10): void
    {
        $this->callbacks['action'][$name][$priority][] = $callback;
    }

    /**
     * Run every callback on an action, lowest priority first. Return values are ignored.
     *
     * @since 0.23.0
     */
    public function action(string $name, mixed ...$args): void
    {
        foreach ($this->sorted('action', $name) as $callback) {
            $callback(...$args);
        }
    }

    /**
     * The callbacks for a hook in run order: by priority, then by when they were added.
     *
     * @since 0.23.0
     *
     * @return list<callable>
     */
    private function sorted(string $kind, string $name): array
    {
        $byPriority = $this->callbacks[$kind][$name] ?? [];
        ksort($byPriority);

        return array_merge(...array_values($byPriority));
    }
}
