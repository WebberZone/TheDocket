<?php

namespace App\Services\Addons;

use RuntimeException;

final class Requirements
{
    public function __construct(public readonly string $docket, public readonly string $php) {}

    public static function read(mixed $requires): self
    {
        if (! is_array($requires) || ! self::valid($requires['docket'] ?? null) || ! self::valid($requires['php'] ?? null)) {
            throw new RuntimeException('The add-on must specify valid Docket and PHP version requirements.');
        }

        return new self($requires['docket'], $requires['php']);
    }

    public static function version(mixed $version): bool
    {
        return is_string($version) && strlen($version) <= 100 && preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/D', $version) === 1;
    }

    public function allows(string $docket): bool
    {
        return $this->matches($docket, $this->docket) && $this->matches(PHP_VERSION, $this->php);
    }

    private static function valid(mixed $constraint): bool
    {
        return is_string($constraint) && strlen($constraint) <= 250
            && preg_match('/^(?:\*|(?:>=|<=|!=|>|<|=)?\s*\d+(?:\.\d+){0,2}(?:-[0-9A-Za-z.-]+)?)(?:[ ,]+(?:>=|<=|!=|>|<|=)?\s*\d+(?:\.\d+){0,2}(?:-[0-9A-Za-z.-]+)?)*$/D', $constraint) === 1;
    }

    private function matches(string $version, string $constraint): bool
    {
        preg_match_all('/(>=|<=|!=|>|<|=)?\s*(\d+(?:\.\d+){0,2}(?:-[0-9A-Za-z.-]+)?)/', $constraint, $matches, PREG_SET_ORDER);
        foreach ($matches as [, $operator, $target]) {
            [$numbers, $suffix] = array_pad(explode('-', $target, 2), 2, null);
            $target = $numbers.str_repeat('.0', 2 - substr_count($numbers, '.')).($suffix === null ? '' : '-'.$suffix);
            if (! version_compare($version, $target, $operator ?: '=')) {
                return false;
            }
        }

        return true;
    }
}
