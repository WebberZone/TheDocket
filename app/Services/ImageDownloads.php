<?php

namespace App\Services;

use App\Models\Item;
use App\Support\MediaBudget;
use Illuminate\Support\Facades\Storage;

/**
 * One article's image-download budget, shared by its inline images and its
 * lead image. Every limit counts attempts, not just successes: a page of
 * broken or oversized images uses the budget up as fast as a page of good
 * ones, so it can't keep a worker busy until the job times out.
 *
 *  - images.max_per_item:  download attempts (0 turns downloads off)
 *  - images.max_total_kb:  bytes downloaded across all attempts
 *  - images.time_budget:   seconds spent downloading
 *  - images.enabled:       master switch, lead image included
 *  - images.save:          the owner's switch; off keeps what is already saved
 *
 * Each URL is tried once; a lead image that also appears inline reuses the
 * inline copy.
 */
class ImageDownloads
{
    protected int $attemptsLeft;

    protected int $bytesLeft;

    protected float $deadline;

    /**
     * URL => stored filename, or null when it wasn't stored.
     *
     * @var array<string, string|null>
     */
    protected array $results = [];

    private bool $saving;

    private ?string $keptLead = null;

    public function __construct(
        protected ImageLocaliser $localiser,
        protected Item $item,
        protected MediaBudget $budget,
    ) {
        $this->saving = (bool) settings('images.save');
        $this->attemptsLeft = $this->saving && config('docket.images.enabled') ? max(0, (int) settings('images.max_per_item')) : 0;
        $this->bytesLeft = max(0, (int) config('docket.images.max_total_kb')) * 1024;
        $this->deadline = microtime(true) + max(0, (int) config('docket.images.time_budget'));

        if (! $this->saving) {
            $this->keepStored();
        }
    }

    public function localise(string $html): string
    {
        return $this->localiser->rewrite($this->item, $html, fn (string $url): ?string => $this->download($url), ! $this->saving);
    }

    /**
     * @since 0.23.0
     */
    public function restore(string $html): string
    {
        return $this->localiser->restore($this->item, $html, fn (string $url): ?string => $this->download($url));
    }

    /**
     * The stored filename for the lead image, if it could be stored.
     */
    public function lead(?string $url): ?string
    {
        $stored = $url === null ? null : $this->download($url);

        return $this->saving ? $stored : ($stored ?? $this->keptLead);
    }

    /**
     * The job's room for media, to share with thumbnails made afterward.
     */
    public function budget(): MediaBudget
    {
        return $this->budget;
    }

    /**
     * How many download attempts are left (for tests and logging).
     */
    public function attemptsLeft(): int
    {
        return $this->attemptsLeft;
    }

    /**
     * Whether, with downloads off, this text would drop a picture the article has saved.
     * Older articles did not record an image's address, so not every one can be matched.
     *
     * @since 0.29.0
     */
    public function wouldLose(string $html): bool
    {
        return ! $this->saving && array_diff($this->storedIn((string) $this->item->getOriginal('content_html')), $this->storedIn($html)) !== [];
    }

    /**
     * Lets a refresh with downloads off keep the pictures the article already has.
     *
     * @since 0.29.0
     */
    private function keepStored(): void
    {
        $lead = $this->item->getOriginal('lead_image_path');
        $this->keptLead = $lead !== null && $this->exists($lead) ? $lead : null;
        $leadUrl = $this->item->getOriginal('lead_image_url');

        if ($this->keptLead !== null && $leadUrl !== null) {
            $this->results[$leadUrl] = $this->keptLead;
        }

        // Quoted values may hold ">".
        preg_match_all('#<img\b(?:[^>"]|"[^"]*")*>#i', (string) $this->item->getOriginal('content_html'), $images);

        foreach ($images[0] as $image) {
            $filename = $this->storedIn($image)[0] ?? null;

            if ($filename !== null && preg_match('#\s'.ImageLocaliser::ORIGINAL.'="([^"]*)"#', $image, $original)) {
                $this->results[html_entity_decode($original[1], ENT_QUOTES | ENT_HTML5)] = $filename;
            }
        }
    }

    /**
     * The article's saved pictures that this HTML shows and that are still on disk.
     *
     * @since 0.29.0
     *
     * @return list<string>
     */
    private function storedIn(string $html): array
    {
        preg_match_all('#\ssrc="/items/'.$this->item->getKey().'/images/('.ImageLocaliser::FILENAME_PATTERN.')/view"#', $html, $matches);

        return array_values(array_filter(array_unique($matches[1]), $this->exists(...)));
    }

    private function exists(string $filename): bool
    {
        return Storage::disk(Item::disk())->exists($this->item->storageDirectory().'/'.$filename);
    }

    protected function download(string $url): ?string
    {
        if (array_key_exists($url, $this->results)) {
            return $this->results[$url];
        }

        $secondsLeft = (int) floor($this->deadline - microtime(true));

        if ($this->attemptsLeft <= 0 || $this->bytesLeft <= 0 || $secondsLeft < 1) {
            return $this->results[$url] = null;
        }

        $this->attemptsLeft--;

        [$filename, $bytes] = $this->localiser->store(
            $this->item,
            $url,
            min((int) config('docket.images.max_kb') * 1024, $this->bytesLeft),
            min($secondsLeft, (int) settings('fetch.timeout')),
            $this->budget,
        );

        $this->bytesLeft -= $bytes;

        return $this->results[$url] = $filename;
    }
}
