<?php

namespace App\Services\Sync;

use App\Services\Connections\BaseConnection;
use App\Services\Connections\ConnectionException;

/**
 * A destination is off until the owner connects it, whatever is stored.
 *
 * @since 0.23.0
 */
abstract class BaseDestination extends BaseConnection implements HighlightDestination
{
    public function __construct(protected readonly SyncSettings $settings, protected readonly ApiClient $api) {}

    protected function prefix(): string
    {
        return 'highlights';
    }

    public function sends(): bool
    {
        return true;
    }

    public function connected(): bool
    {
        return $this->settings->on($this->id()) && parent::connected();
    }

    public function problem(): ?string
    {
        return $this->settings->failed($this->id()) ? $this->lastResult() : null;
    }

    public function lastResult(): ?string
    {
        return $this->settings->lastResult($this->id());
    }

    public function save(array $values): void
    {
        parent::save($values);
        $this->settings->turn($this->id(), true);
    }

    public function disconnect(): void
    {
        parent::disconnect();
        $this->settings->turn($this->id(), false);
    }

    /**
     * A read-only request that the service accepts only with a good token.
     *
     * @since 0.23.0
     *
     * @param  array<string, string>  $headers
     *
     * @throws ConnectionException
     */
    protected function probe(string $url, #[\SensitiveParameter] array $headers): void
    {
        try {
            $this->api->send($this->name(), 'GET', $url, $headers);
        } catch (SyncException $e) {
            throw new ConnectionException($e->getMessage());
        }
    }
}
