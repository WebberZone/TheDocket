<?php

namespace App\Services;

final class ImportResult
{
    public int $created = 0;

    public int $existing = 0;

    public int $invalid = 0;

    public int $queued = 0;

    /** New links left out because a usage limit was reached. */
    public int $limited = 0;

    /**
     * @param  array{created?: int, existing?: int, invalid?: int, queued?: int, limited?: int}  $counts
     */
    public static function fromArray(array $counts): self
    {
        $result = new self();
        $result->created = (int) ($counts['created'] ?? 0);
        $result->existing = (int) ($counts['existing'] ?? 0);
        $result->invalid = (int) ($counts['invalid'] ?? 0);
        $result->queued = (int) ($counts['queued'] ?? 0);
        $result->limited = (int) ($counts['limited'] ?? 0);

        return $result;
    }

    /**
     * @return array{created: int, existing: int, invalid: int, queued: int, limited?: int}
     */
    public function toArray(): array
    {
        return [
            'created' => $this->created,
            'existing' => $this->existing,
            'invalid' => $this->invalid,
            'queued' => $this->queued,
        ] + ($this->limited > 0 ? ['limited' => $this->limited] : []);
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

        $summary .= sprintf(' %d queued for extraction.', $this->queued);

        if ($this->limited > 0) {
            $summary .= sprintf(' %d not imported: this library has reached its limit.', $this->limited);
        }

        return $summary;
    }
}
