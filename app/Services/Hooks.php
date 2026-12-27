<?php

namespace App\Services;

use App\Support\AddonApplication;
use Closure;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Container\Container;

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

    public function checkpoint(): Closure
    {
        $callbacks = $this->callbacks;

        return function () use ($callbacks): void {
            $this->callbacks = $callbacks;
        };
    }

    /**
     * Register a callback that receives a value and returns it, changed or not.
     *
     * @since 0.23.0
     */
    public function addFilter(string $name, callable $callback, int $priority = 10): void
    {
        $this->callbacks['filter'][$name][$priority][] = $this->guard($callback, true);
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
        $this->callbacks['action'][$name][$priority][] = $this->guard($callback, false);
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

    private function guard(callable $callback, bool $filter): callable
    {
        $app = Container::getInstance();

        return $app instanceof AddonApplication ? $app->guardAddonHook($callback, $filter) : $callback;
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
