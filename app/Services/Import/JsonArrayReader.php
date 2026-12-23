<?php

namespace App\Services\Import;

use Closure;
use Generator;
use RuntimeException;

/**
 * Reads the objects of the first array in a JSON file one at a time, so an
 * export far larger than memory can be imported.
 *
 * @since 0.22.0
 */
class JsonArrayReader
{
    private const CHUNK = 65536;

    /** Longest single object read, in bytes. */
    private const MAX_OBJECT_BYTES = 25 * 1024 * 1024;

    private const BROKEN = 'That JSON file is damaged or cut off. Export it again and upload the new file.';

    public function __construct(private readonly int $maxObjectBytes = self::MAX_OBJECT_BYTES) {}

    /**
     * @since 0.22.0
     *
     * @param  resource  $handle
     * @param  (Closure(): void)|null  $skipped  called for each object too large to read, which is then passed over; without it such an object is refused
     * @return Generator<int, array<array-key, mixed>>
     *
     * @throws RuntimeException when the JSON is broken or has no array
     */
    public function objects($handle, ?Closure $skipped = null): Generator
    {
        $tooLarge = false;
        $started = false;
        $inString = false;
        $escaped = false;
        $depth = 0;
        $object = '';

        while (($buffer = fread($handle, self::CHUNK)) !== false && $buffer !== '') {
            $length = strlen($buffer);
            $at = 0;

            while ($at < $length) {
                if ($escaped) {
                    $object .= $depth > 0 && ! $tooLarge ? $buffer[$at] : '';
                    $escaped = false;
                    $at++;

                    continue;
                }

                $plain = strcspn($buffer, $inString ? '"\\' : '"{}[]', $at);

                if ($depth > 0 && ! $tooLarge) {
                    $object .= substr($buffer, $at, $plain);

                    if (strlen($object) > $this->maxObjectBytes) {
                        if ($skipped === null) {
                            throw new RuntimeException('One entry in that JSON file is too large to import.');
                        }

                        $tooLarge = true;
                        $object = '';
                    }
                }

                $at += $plain;

                if ($at >= $length) {
                    break;
                }

                $char = $buffer[$at++];
                $object .= $depth > 0 && ! $tooLarge ? $char : '';

                if ($inString) {
                    $escaped = $char === '\\';
                    $inString = $escaped;
                } elseif ($char === '"') {
                    $inString = true;
                } elseif (! $started) {
                    $started = $char === '[';
                } elseif ($char === '{' || $char === '[') {
                    if ($depth === 0) {
                        $object = $char;
                    }
                    $depth++;
                } elseif ($depth === 0) {
                    return;
                } elseif (--$depth === 0) {
                    if ($tooLarge) {
                        $tooLarge = false;
                        $skipped();

                        continue;
                    }

                    $decoded = json_decode($object, true);

                    if (! is_array($decoded)) {
                        throw new RuntimeException(self::BROKEN);
                    }

                    $object = '';

                    yield $decoded;
                }
            }
        }

        throw new RuntimeException(self::BROKEN);
    }

    /** Deepest nesting walk() follows. */
    private const MAX_DEPTH = 64;

    /**
     * Every object found at a path of keys, "*" standing for an array
     * element, one at a time. Arrays and objects under an omitted key come
     * back empty, so a huge list inside an object is never held in memory.
     *
     * @since 0.23.0
     *
     * @param  resource  $handle  at the start of the document
     * @param  list<string>  $path  such as ['collections', '*', 'links', '*']
     * @param  list<string>  $omit
     * @return Generator<int, array<array-key, mixed>>
     *
     * @throws RuntimeException when the JSON is broken or one object is too large
     */
    public function walk($handle, array $path, array $omit = []): Generator
    {
        /** @var list<array{0: string, 1: string}> $stack the opening bracket and current key of each level */
        $stack = [];
        $inString = false;
        $escaped = false;
        $string = '';
        $object = '';
        $capture = null;
        $skip = null;
        $closed = false;

        while (($buffer = fread($handle, self::CHUNK)) !== false && $buffer !== '') {
            $length = strlen($buffer);

            for ($at = 0; $at < $length;) {
                $taken = $capture !== null && $skip === null;

                if ($escaped) {
                    $object .= $taken ? $buffer[$at] : '';
                    $escaped = false;
                    $at++;

                    continue;
                }

                $run = strcspn($buffer, $inString ? '"\\' : '"{}[]:,', $at);

                if ($run > 0) {
                    $plain = substr($buffer, $at, $run);
                    $object .= $taken ? $plain : '';

                    if ($inString && strlen($string) <= 100) {
                        $string .= substr($plain, 0, 101);
                    }

                    $at += $run;

                    if (strlen($object) > $this->maxObjectBytes) {
                        throw new RuntimeException('One entry in that JSON file is too large to import.');
                    }

                    continue;
                }

                $char = $buffer[$at++];
                $object .= $taken ? $char : '';
                $top = count($stack) - 1;

                if ($inString) {
                    $escaped = $char === '\\';
                    $inString = $escaped;
                } elseif ($char === '"') {
                    $inString = true;
                    $string = '';
                } elseif ($char === ':') {
                    if ($top >= 0 && $stack[$top][0] === '{') {
                        $stack[$top][1] = $string;
                    }
                } elseif ($char === '{' || $char === '[') {
                    if (count($stack) >= self::MAX_DEPTH) {
                        throw new RuntimeException(self::BROKEN);
                    }

                    if ($capture === null && $char === '{' && array_column($stack, 1) === $path) {
                        $capture = count($stack);
                        $object = $char;
                    } elseif ($taken && $top >= 0 && in_array($stack[$top][1], $omit, true)) {
                        $skip = count($stack);
                    }

                    $stack[] = [$char, $char === '[' ? '*' : ''];
                } elseif ($char === '}' || $char === ']') {
                    if (array_pop($stack) === null) {
                        throw new RuntimeException(self::BROKEN);
                    }

                    $closed = $stack === [];

                    if ($skip === count($stack)) {
                        $object .= $char === ']' ? ']' : '}';
                        $skip = null;
                    } elseif ($capture === count($stack) && $skip === null) {
                        $decoded = json_decode($object, true);

                        if (! is_array($decoded)) {
                            throw new RuntimeException(self::BROKEN);
                        }

                        $capture = null;
                        $object = '';

                        yield $decoded;
                    }
                }
            }
        }

        if (! $closed) {
            throw new RuntimeException(self::BROKEN);
        }
    }

    /**
     * The objects of the array held under one top-level key, wherever it comes
     * in the document; nothing when there is no such key.
     *
     * @since 0.23.0
     *
     * @param  resource  $handle  seekable, at the start of the document
     * @param  (Closure(): void)|null  $skipped  as for objects()
     * @return Generator<int, array<array-key, mixed>>
     *
     * @throws RuntimeException when the JSON is broken
     */
    public function section($handle, string $key, ?Closure $skipped = null): Generator
    {
        $depth = 0;
        $inString = false;
        $escaped = false;
        $string = '';
        $name = null;
        $at = (int) ftell($handle);

        while (($buffer = fread($handle, self::CHUNK)) !== false && $buffer !== '') {
            $length = strlen($buffer);

            for ($i = 0; $i < $length; $i++) {
                $char = $buffer[$i];

                if ($inString) {
                    if ($escaped) {
                        $escaped = false;
                    } elseif ($char === '\\') {
                        $escaped = true;
                    } elseif ($char === '"') {
                        $inString = false;

                        continue;
                    } else {
                        // Skip to the next quote or backslash; only top-level keys are kept.
                        $run = strcspn($buffer, '"\\', $i);

                        if ($depth === 1 && strlen($string) <= 100) {
                            $string .= substr($buffer, $i, min($run, 101));
                        }

                        $i += $run - 1;
                    }

                    continue;
                }

                if ($char === '"') {
                    $inString = true;
                    $string = '';
                } elseif ($char === ':' && $depth === 1) {
                    $name = $string;
                } elseif ($char === ',' && $depth === 1) {
                    $name = null;
                } elseif ($char === '{' || $char === '[') {
                    if ($char === '[' && $depth === 1 && $name === $key) {
                        fseek($handle, $at + $i);

                        yield from $this->objects($handle, $skipped);

                        return;
                    }

                    $depth++;
                } elseif (($char === '}' || $char === ']') && --$depth === 0) {
                    return;
                }
            }

            $at += $length;
        }

        throw new RuntimeException(self::BROKEN);
    }
}
