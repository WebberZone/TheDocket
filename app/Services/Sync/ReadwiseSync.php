<?php

namespace App\Services\Sync;

use App\Models\Highlight;
use Illuminate\Support\Facades\DB;

/**
 * Send highlights to Readwise. Readwise ignores a highlight it already has,
 * and highlight_url lets it update one that changed.
 *
 * @since 0.22.0
 */
class ReadwiseSync
{
    private const URL = 'https://readwise.io/api/v2/highlights/';

    public function __construct(private readonly ApiClient $api, private readonly SyncSettings $settings) {}

    /**
     * @since 0.22.0
     *
     * @return int how many were sent
     *
     * @throws SyncException
     */
    public function run(int $deadline): int
    {
        $token = (string) $this->settings->token('readwise');
        $sent = 0;

        Highlight::query()->whereHas('item')->with('item')->chunkById(100, function ($highlights) use ($token, $deadline, &$sent): bool {
            $batch = [];
            $hashes = [];

            foreach ($highlights as $highlight) {
                $payload = $this->payload($highlight);
                $hash = hash('sha256', (string) json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE));

                if ($hash !== $highlight->getAttribute('readwise_hash')) {
                    $batch[] = $payload;
                    $hashes[$highlight->id] = $hash;
                }
            }

            if ($batch !== []) {
                $this->api->send('Readwise', 'POST', self::URL, ['Authorization' => 'Token '.$token], ['highlights' => $batch]);

                foreach ($hashes as $id => $hash) {
                    DB::table('highlights')->where('id', $id)->update(['readwise_hash' => $hash]);
                }

                $sent += count($batch);
            }

            return time() < $deadline;
        });

        return $sent;
    }

    /**
     * @return array<string, string>
     */
    private function payload(Highlight $highlight): array
    {
        $item = $highlight->item;
        $url = $item->originalUrl();

        return array_filter([
            'text' => mb_substr($highlight->quote, 0, 8191),
            'title' => mb_substr($item->displayTitle(), 0, 511),
            'source_url' => $url !== null && mb_strlen($url) <= 2047 ? $url : '',
            'source_type' => 'docket',
            'category' => 'articles',
            'note' => mb_substr((string) $highlight->note, 0, 8191),
            'highlighted_at' => (string) $highlight->created_at?->toIso8601String(),
            'highlight_url' => route('items.show', $item->getKey()).'#highlight-'.$highlight->id,
        ], fn (string $value): bool => $value !== '');
    }
}
