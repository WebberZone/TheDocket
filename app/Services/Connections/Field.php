<?php

namespace App\Services\Connections;

/**
 * One setting a service asks for. A secret is stored encrypted and never
 * shown again.
 *
 * @since 0.23.0
 */
final readonly class Field
{
    /**
     * @since 0.23.0
     *
     * @param  'text'|'password'|'email'|'number'|'url'|'select'  $type
     * @param  list<mixed>  $rules  beyond "string" and a length limit
     * @param  array<string, string>  $options  for a select, label by value
     * @param  ?string  $key  the setting to store it under, instead of the usual one
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $type = 'text',
        public bool $secret = false,
        public bool $required = true,
        public array $rules = [],
        public ?string $help = null,
        public array $options = [],
        public ?string $default = null,
        public ?string $key = null,
    ) {}

    /**
     * A key or token: printable, without spaces.
     *
     * @since 0.23.0
     */
    public static function secret(string $name, string $label, ?string $help = null, ?string $key = null, bool $required = true): self
    {
        return new self($name, $label, 'password', true, $required, ['regex:/^[\x21-\x7e]+$/'], $help, key: $key);
    }
}
