<?php

namespace App\Services\Email;

/**
 * A reader for the Authentication-Results header (RFC 8601). Quoted strings
 * and comments can hold anything the sender chose, so the header is
 * tokenised rather than split on its punctuation.
 *
 * @since 0.22.0
 */
final class AuthenticationResults
{
    /**
     * @param  list<array{method: string, result: string, properties: array<string, string>}>  $results
     */
    private function __construct(public readonly string $authserv, public readonly array $results) {}

    /**
     * @since 0.22.0
     *
     * @return self|null null when any part of the header cannot be read
     */
    public static function parse(string $header): ?self
    {
        $segments = self::segments($header);

        if ($segments === null) {
            return null;
        }

        $first = array_shift($segments);

        if ($first === null || $first === [] || $first[0] === '=' || count($first) > 2) {
            return null;
        }

        $results = [];

        foreach ($segments as $tokens) {
            if ($tokens === [] || $tokens === ['none']) {
                continue;
            }

            // Every result is a run of name=value, the first being method=result.
            if (count($tokens) % 3 !== 0) {
                return null;
            }

            $pairs = [];

            foreach (array_chunk($tokens, 3) as [$name, $equals, $value]) {
                $name = strtolower($name);

                if ($equals !== '=' || $value === '=' || preg_match('~^[a-z0-9_.\-]+(?:/\d+)?$~', $name) !== 1 || isset($pairs[$name])) {
                    return null;
                }

                $pairs[$name] = $value;
            }

            $method = (string) array_key_first($pairs);
            $result = strtolower((string) array_shift($pairs));
            $results[] = ['method' => explode('/', $method)[0], 'result' => $result, 'properties' => $pairs];
        }

        return new self(strtolower($first[0]), $results);
    }

    /**
     * The domain of a property value: a bare domain or an address, whose
     * local part may be quoted. The domain itself may not be.
     *
     * @since 0.22.0
     */
    public static function domain(string $value): ?string
    {
        return preg_match('/^(?:(?:[^"@]|"(?:[^"\\\\]|\\\\.)*+")*+@)?([A-Za-z0-9.\-]+)$/', $value, $match) === 1
            ? strtolower($match[1])
            : null;
    }

    /**
     * The header as words and "=", grouped at each top-level ";". Comments
     * are dropped; a quoted string stays part of its word, quotes and all.
     *
     * @return list<list<string>>|null null when a quote or comment is left open
     */
    private static function segments(string $header): ?array
    {
        $segments = [];
        $tokens = [];
        $word = '';
        $depth = 0;
        $quoted = false;
        // After "=" a further "=" belongs to the value, as in base64.
        $value = false;

        for ($i = 0, $length = strlen($header); $i < $length; $i++) {
            $char = $header[$i];

            if (($quoted || $depth > 0) && $char === '\\') {
                if ($i + 1 >= $length) {
                    return null;
                }

                $word .= $quoted ? $char.$header[$i + 1] : '';
                $i++;
            } elseif ($quoted) {
                $word .= $char;
                $quoted = $char !== '"';
            } elseif ($char === '(') {
                self::endWord($tokens, $word, $value);
                $depth++;
            } elseif ($depth > 0) {
                $depth -= $char === ')' ? 1 : 0;
            } elseif ($char === ')') {
                return null;
            } elseif ($char === '"') {
                $word .= $char;
                $quoted = true;
            } elseif ($char === ';') {
                self::endWord($tokens, $word, $value);
                $segments[] = $tokens;
                $tokens = [];
                $value = false;
            } elseif ($char === '=' && ! $value) {
                self::endWord($tokens, $word, $value);
                $tokens[] = '=';
                $value = true;
            } elseif (ctype_space($char)) {
                self::endWord($tokens, $word, $value);
            } else {
                $word .= $char;
            }
        }

        if ($quoted || $depth > 0) {
            return null;
        }

        self::endWord($tokens, $word, $value);
        $segments[] = $tokens;

        return $segments;
    }

    /**
     * @param  list<string>  $tokens
     */
    private static function endWord(array &$tokens, string &$word, bool &$value): void
    {
        if ($word !== '') {
            $tokens[] = $word;
            $word = '';
            $value = false;
        }
    }
}
