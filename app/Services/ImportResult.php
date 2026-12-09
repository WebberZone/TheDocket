<?php

namespace App\Services;

final class ImportResult
{
    public int $created = 0;

    public int $existing = 0;

    public int $invalid = 0;

    public int $queued = 0;

    /**
     * @param  array{created?: int, existing?: int, invalid?: int, queued?: int}  $counts
     */
    public static function fromArray(array $counts): self
    {
        $result = new self();
        $result->created = (int) ($counts['created'] ?? 0);
        $result->existing = (int) ($counts['existing'] ?? 0);
        $result->invalid = (int) ($counts['invalid'] ?? 0);
        $result->queued = (int) ($counts['queued'] ?? 0);

        return $result;
    }

    /**
     * @return array{created: int, existing: int, invalid: int, queued: int}
     */
    public function toArray(): array
    {
        return [
            'created' => $this->created,
            'existing' => $this->existing,
            'invalid' => $this->invalid,
            'queued' => $this->queued,
        ];
    }

    public function summary(): string
    {
        $summary = sprintf(
            'Imported %d new %s; %d already saved; %d skipped as invalid.',
            $this->created,
            $this->created === 1 ? 'link' : 'links',
            $this->existing,
            $this->invalid,
        );

        // New links saved without queueing their fetch (the sync queue).
        if ($this->created > 0 && $this->queued === 0) {
            return $summary.' Their articles are not fetched yet: run php artisan docket:refetch.';
        }

        return $summary.sprintf(' %d queued for extraction.', $this->queued);
    }
}
