<?php

namespace App\Services\Import;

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

    /**
     * @since 0.22.0
     *
     * @param  resource  $handle
     * @return Generator<int, array<array-key, mixed>>
     *
     * @throws RuntimeException when the JSON is broken or has no array
     */
    public function objects($handle): Generator
    {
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
                    $object .= $depth > 0 ? $buffer[$at] : '';
                    $escaped = false;
                    $at++;

                    continue;
                }

                $plain = strcspn($buffer, $inString ? '"\\' : '"{}[]', $at);

                if ($depth > 0) {
                    $object .= substr($buffer, $at, $plain);

                    if (strlen($object) > self::MAX_OBJECT_BYTES) {
                        throw new RuntimeException('One entry in that JSON file is too large to import.');
                    }
                }

                $at += $plain;

                if ($at >= $length) {
                    break;
                }

                $char = $buffer[$at++];
                $object .= $depth > 0 ? $char : '';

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

    /**
     * The objects of the array held under one top-level key, wherever it comes
     * in the document; nothing when there is no such key.
     *
     * @since 0.23.0
     *
     * @param  resource  $handle  seekable, at the start of the document
     * @return Generator<int, array<array-key, mixed>>
     *
     * @throws RuntimeException when the JSON is broken
     */
    public function section($handle, string $key): Generator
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

                        yield from $this->objects($handle);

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
