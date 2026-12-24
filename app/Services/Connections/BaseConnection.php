<?php

namespace App\Services\Connections;

use App\Models\Setting;
use App\Services\EncryptedSetting;

/**
 * Storage and status for a connection, from the fields it declares.
 *
 * @since 0.23.0
 */
abstract class BaseConnection implements Connection
{
    /**
     * The first part of this kind's setting keys.
     */
    abstract protected function prefix(): string;

    public function icon(): string
    {
        return 'arrow-top-right-on-square';
    }

    public function guide(): ?string
    {
        return null;
    }

    public function beta(): bool
    {
        return false;
    }

    public function available(): bool
    {
        return true;
    }

    public function fields(): array
    {
        return [];
    }

    public function settingKey(Field $field): string
    {
        return $field->key ?? $this->prefix().'.'.$this->id().'.'.$field->name;
    }

    public function value(string $name): ?string
    {
        foreach ($this->fields() as $field) {
            if ($field->name !== $name) {
                continue;
            }

            if ($field->secret) {
                return app(EncryptedSetting::class)->get($this->settingKey($field));
            }

            $value = Setting::query()->where('key', $this->settingKey($field))->value('value');

            return is_scalar($value) && $value !== '' ? (string) $value : null;
        }

        return null;
    }

    public function connected(): bool
    {
        $required = array_filter($this->fields(), fn (Field $field): bool => $field->required);

        foreach ($required as $field) {
            if ($this->value($field->name) === null) {
                return false;
            }
        }

        return $required !== [];
    }

    public function problem(): ?string
    {
        return null;
    }

    public function status(): ConnectionStatus
    {
        if (! $this->connected()) {
            return ConnectionStatus::NotConnected;
        }

        return $this->problem() === null ? ConnectionStatus::Connected : ConnectionStatus::NeedsAttention;
    }

    public function check(array $values): array
    {
        return $values;
    }

    public function save(array $values): void
    {
        foreach ($this->fields() as $field) {
            if (! array_key_exists($field->name, $values)) {
                continue;
            }

            $key = $this->settingKey($field);
            $value = $values[$field->name];

            if ($field->secret) {
                app(EncryptedSetting::class)->set($key, $value);
            } elseif (blank($value)) {
                Setting::query()->where('key', $key)->get()->each->delete();
            } else {
                Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
            }
        }
    }

    public function disconnect(): void
    {
        $this->save(array_fill_keys(array_map(fn (Field $field): string => $field->name, $this->fields()), null));
    }
}
