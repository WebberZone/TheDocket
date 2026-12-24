<?php

namespace App\Services\Mail;

use App\Exceptions\FetchFailedException;
use App\Services\Connections\BaseConnection;
use App\Services\Connections\ConnectionException;
use App\Services\Connections\Field;
use App\Services\Fetching\SafeHttpClient;
use App\Services\MailSettings;

/**
 * The From fields every way of sending shares, and which one is in use. A
 * provider whose key cannot be checked on its own needs a test email first.
 *
 * @since 0.23.0
 */
abstract class BaseMailProvider extends BaseConnection implements MailProvider
{
    /**
     * The provider's own fields, before the From fields.
     *
     * @return list<Field>
     */
    protected function ownFields(): array
    {
        return [];
    }

    /**
     * Whether check() proves the details work.
     */
    protected function checked(): bool
    {
        return false;
    }

    protected function prefix(): string
    {
        return 'mail';
    }

    public function icon(): string
    {
        return 'envelope';
    }

    public function mailer(): string
    {
        return $this->id();
    }

    public function presets(): array
    {
        return [];
    }

    public function prefill(?string $preset): array
    {
        return [];
    }

    public function note(?string $preset): ?string
    {
        return null;
    }

    public function fields(): array
    {
        return [
            ...$this->ownFields(),
            new Field('from_address', 'From address', 'email', rules: ['email', 'max:255'], help: 'An address the service lets you send from.', default: (string) config('mail.from.address'), key: 'mail.from_address'),
            new Field('from_name', 'From name', required: false, default: (string) config('mail.from.name'), key: 'mail.from_name'),
        ];
    }

    public function connected(): bool
    {
        return app(MailSettings::class)->driver() === $this->id() && parent::connected();
    }

    public function problem(): ?string
    {
        return $this->connected() && ! $this->checked() && app(MailSettings::class)->tested() === null
            ? 'Send a test email to confirm it works.'
            : null;
    }

    public function save(array $values): void
    {
        parent::save($values);
        app(MailSettings::class)->activate($this->id());
    }

    public function disconnect(): void
    {
        app(MailSettings::class)->reset();
    }

    /**
     * A read-only request the service accepts only with a good key.
     *
     * @since 0.23.0
     *
     * @param  array<string, string>  $headers
     * @param  list<string>  $accept  error names that still mean the key is good
     *
     * @throws ConnectionException
     */
    protected function probe(string $url, #[\SensitiveParameter] array $headers, array $accept = []): void
    {
        try {
            $response = app(SafeHttpClient::class)->api('GET', $url, $headers, timeout: 20);
        } catch (FetchFailedException) {
            throw new ConnectionException($this->name().' could not be reached. Try again later.');
        }

        $error = json_decode($response->body, true)['name'] ?? null;

        if (($response->status >= 200 && $response->status < 300) || in_array($error, $accept, true)) {
            return;
        }

        throw new ConnectionException(in_array($response->status, [400, 401, 403], true)
            ? $this->name().' rejected the key.'
            : "{$this->name()} returned HTTP {$response->status}.");
    }
}
