<?php

namespace App\Services\Connections;

/**
 * One outside service: an AI provider, a way to send email or a place for
 * highlights. Its card, saving, encryption and testing are drawn from what it
 * declares here.
 *
 * @since 0.23.0
 */
interface Connection
{
    public function id(): string;

    public function name(): string;

    public function icon(): string;

    /**
     * One line on what it is for.
     */
    public function description(): string;

    /**
     * The slug of its page in the documentation, if it has one.
     */
    public function guide(): ?string;

    public function beta(): bool;

    /**
     * False where this installation cannot offer it: the card is left out.
     */
    public function available(): bool;

    /**
     * @return list<Field>
     */
    public function fields(): array;

    /**
     * The setting a field is stored under.
     */
    public function settingKey(Field $field): string;

    /**
     * The stored value of a field.
     */
    public function value(string $name): ?string;

    public function connected(): bool;

    /**
     * Why a connected service needs attention, in plain words.
     */
    public function problem(): ?string;

    public function status(): ConnectionStatus;

    /**
     * Try the values with the service before they are stored.
     *
     * @param  array<string, ?string>  $values  by field name
     * @return array<string, ?string> the values to store
     *
     * @throws ConnectionException
     */
    public function check(array $values): array;

    /**
     * @param  array<string, ?string>  $values  by field name
     */
    public function save(array $values): void;

    /**
     * @throws ConnectionException when it cannot be done just now
     */
    public function disconnect(): void;
}
