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

    /** Highlight files that matched no link. */
    public int $highlightsUnmatched = 0;

    /** Highlight files too large to read. */
    public int $highlightsUnreadable = 0;

    /** Highlight files of links deleted in the other service. */
    public int $highlightsDeleted = 0;

    /** Highlight files with no quoted passage in them. */
    public int $highlightsEmpty = 0;

    /** Highlights of links left out because of a usage limit. */
    public int $highlightsLimited = 0;

    /** Highlights of links with no valid address. */
    public int $highlightsInvalid = 0;

    /** Highlights beyond what one article holds. */
    public int $highlightsCapped = 0;

    /** Files of a backup that were damaged, unexpected or over the limit. */
    public int $filesLeft = 0;

    /** Feeds of a backup left out because of a limit. */
    public int $feedsSkipped = 0;

    /** Entries of a Docket export too large to read. */
    public int $oversized = 0;

    /** Feeds of a backup left out because this Docket does not offer them. */
    public int $feedsUnavailable = 0;

    /** Restored links whose pictures are queued for download. */
    public int $imagesQueued = 0;

    /** Each way something is left behind, and how the summary words it. */
    private const LEFT_BEHIND = [
        'highlightsUnmatched' => 'Highlight files that matched no link: %d.',
        'highlightsUnreadable' => 'Highlight files too large to read: %d.',
        'highlightsDeleted' => 'Highlight files of deleted links, not imported: %d.',
        'highlightsEmpty' => 'Highlight files with no quoted passage: %d.',
        'highlightsLimited' => 'Highlights not imported because of this library\'s limit: %d.',
        'highlightsInvalid' => 'Highlights not imported because their link was invalid: %d.',
        'highlightsCapped' => 'Highlights not imported because an article holds at most 1,000: %d.',
        'filesLeft' => 'Saved files not restored (damaged, unexpected or over the limit): %d.',
        'feedsSkipped' => 'Feeds not added because of a limit: %d.',
        'oversized' => 'Entries too large to restore, left out: %d.',
        'feedsUnavailable' => 'Feeds not restored: %d. Feeds need a self-hosted Docket.',
        'imagesQueued' => 'Links with pictures or PDFs queued for download: %d.',
    ];

    /**
     * @param  array<string, int>  $counts
     */
    public static function fromArray(array $counts): self
    {
        $result = new self();

        foreach (['created', 'existing', 'invalid', 'queued', 'limited', ...array_keys(self::LEFT_BEHIND)] as $count) {
            $result->{$count} = (int) ($counts[$count] ?? 0);
        }

        return $result;
    }

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        $counts = [
            'created' => $this->created,
            'existing' => $this->existing,
            'invalid' => $this->invalid,
            'queued' => $this->queued,
        ];

        foreach (['limited', ...array_keys(self::LEFT_BEHIND)] as $count) {
            if ($this->{$count} > 0) {
                $counts[$count] = $this->{$count};
            }
        }

        return $counts;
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

        foreach (self::LEFT_BEHIND as $count => $wording) {
            if ($this->{$count} > 0) {
                $summary .= ' '.sprintf($wording, $this->{$count});
            }
        }

        return $summary;
    }
}
