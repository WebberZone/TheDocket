<?php

namespace App\Services\Sync;

use App\Models\Highlight;
use App\Services\Connections\Field;
use Illuminate\Support\Facades\DB;

/**
 * Send highlights to Readwise. Readwise ignores a highlight it already has.
 * Each carries a stable highlight_url; its API documents that new text sent
 * under the same one updates it, and says nothing about a changed note.
 *
 * @since 0.22.0
 */
class ReadwiseSync extends BaseDestination
{
    private const URL = 'https://readwise.io/api/v2/highlights/';

    private const CHECK_URL = 'https://readwise.io/api/v2/auth/';

    public function guide(): ?string
    {
        return 'readwise';
    }

    public function id(): string
    {
        return 'readwise';
    }

    public function name(): string
    {
        return 'Readwise';
    }

    public function icon(): string
    {
        return 'book-open';
    }

    public function description(): string
    {
        return 'For reviewing your highlights: Readwise brings them back to you.';
    }

    public function beta(): bool
    {
        return true;
    }

    public function fields(): array
    {
        return [Field::secret('token', 'Access token', 'From readwise.io/access_token. A different account gets every highlight again.', 'sync.readwise_token')];
    }

    public function check(array $values): array
    {
        $this->probe(self::CHECK_URL, ['Authorization' => 'Token '.$values['token']]);

        return $values;
    }

    /**
     * A different account has none of the highlights, so they are sent again.
     */
    public function save(array $values): void
    {
        if (filled($values['token'] ?? null)
            && $this->settings->changed('readwise_account', hash_hmac('sha256', (string) $values['token'], (string) config('app.key')))) {
            DB::table('highlights')->update(['readwise_hash' => null]);
        }

        parent::save($values);
    }

    /**
     * @since 0.22.0
     *
     * @return array{0: int, 1: int} highlights sent and refused
     *
     * @throws SyncException
     */
    public function run(int $deadline): array
    {
        $token = (string) $this->value('token');
        $sent = 0;
        $refused = 0;

        Highlight::query()->whereHas('item')->with(['item' => fn ($query) => $query->withoutBodies()])->chunkById(100, function ($highlights) use ($token, $deadline, &$sent, &$refused): bool {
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
                try {
                    $this->post($token, $batch, $hashes);
                    $sent += count($batch);
                } catch (SyncException $e) {
                    if ($e->status !== 400) {
                        throw $e;
                    }

                    // One bad highlight refuses the batch: send them singly.
                    foreach (array_keys($hashes) as $index => $id) {
                        try {
                            $this->post($token, [$batch[$index]], [$id => $hashes[$id]]);
                            $sent++;
                        } catch (SyncException $single) {
                            if ($single->status !== 400) {
                                throw $single;
                            }

                            $refused++;
                        }
                    }
                }
            }

            return time() < $deadline;
        });

        return [$sent, $refused];
    }

    /**
     * @param  list<array<string, string>>  $batch
     * @param  array<int, string>  $hashes  by highlight ID, in the batch's order
     */
    private function post(#[\SensitiveParameter] string $token, array $batch, array $hashes): void
    {
        $this->api->send('Readwise', 'POST', self::URL, ['Authorization' => 'Token '.$token], ['highlights' => $batch]);

        foreach ($hashes as $id => $hash) {
            DB::table('highlights')->where('id', $id)->update(['readwise_hash' => $hash]);
        }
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
