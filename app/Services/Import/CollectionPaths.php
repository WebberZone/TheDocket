<?php

namespace App\Services\Import;

/**
 * Nested collections as flat list names, "Parent/Child". Safe with missing
 * parents, parents listed later and collections that contain each other.
 *
 * @since 0.23.0
 */
class CollectionPaths
{
    private const MAX_LEVELS = 20;

    private const MAX_COLLECTIONS = 10000;

    /** @var array<array-key, array{0: string, 1: int|string|null}> */
    private array $collections = [];

    /**
     * @since 0.23.0
     */
    public function add(mixed $id, mixed $name, mixed $parent): void
    {
        $name = is_scalar($name) ? trim((string) $name) : '';

        if ((is_int($id) || is_string($id)) && $name !== '' && count($this->collections) < self::MAX_COLLECTIONS) {
            $this->collections[$id] = [mb_substr($name, 0, 100), is_int($parent) || is_string($parent) ? $parent : null];
        }
    }

    /**
     * The list name, or null for a collection that is not there.
     *
     * @since 0.23.0
     */
    public function name(mixed $id): ?string
    {
        $names = [];
        $seen = [];

        while ((is_int($id) || is_string($id)) && isset($this->collections[$id]) && ! isset($seen[$id]) && count($seen) < self::MAX_LEVELS) {
            $seen[$id] = true;
            [$name, $id] = $this->collections[$id];
            array_unshift($names, $name);
        }

        return $names === [] ? null : mb_substr(implode('/', $names), 0, 100);
    }
}
