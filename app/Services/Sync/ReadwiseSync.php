<?php

namespace App\Services\Sync;

use App\Enums\Feature;
use App\Models\Highlight;
use App\Models\Item;
use App\Services\Connections\Field;
use App\Services\Features;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Send highlights and notes to Readwise, a link's note as an entry of its own.
 * Readwise ignores a highlight it already has.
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
     * A different account has none of the highlights or notes, so they are sent again.
     */
    public function save(array $values): void
    {
        if (filled($values['token'] ?? null)
            && $this->settings->changed('readwise_account', hash_hmac('sha256', (string) $values['token'], (string) config('app.key')))) {
            DB::table('highlights')->update(['readwise_hash' => null]);
            DB::table('items')->update(['readwise_note_hash' => null]);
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

        $done = Highlight::query()->whereHas('item')->with(['item' => fn ($query) => $query->withoutBodies()])->chunkById(100, function ($highlights) use ($token, $deadline, &$sent, &$refused): bool {
            $this->sendChanged($token, $highlights, 'readwise_hash', $this->payload(...), $sent, $refused);

            return time() < $deadline;
        });

        if ($done && app(Features::class)->enabled(Feature::Notes)) {
            Item::query()->withoutBodies()->whereNotNull('items.note')->chunkById(100, function ($items) use ($token, $deadline, &$sent, &$refused): bool {
                $this->sendChanged($token, $items, 'readwise_note_hash', $this->notePayload(...), $sent, $refused);

                return time() < $deadline;
            }, 'items.id', 'id');
        }

        return [$sent, $refused];
    }

    /**
     * Send those of one batch that are new or changed, and remember them.
     *
     * @since 0.23.0
     *
     * @template TModel of Model
     *
     * @param  Collection<int, TModel>  $models
     * @param  string  $column  where each model keeps the hash of what was sent
     * @param  Closure(TModel): array<string, string>  $payload
     *
     * @throws SyncException
     */
    private function sendChanged(#[\SensitiveParameter] string $token, Collection $models, string $column, Closure $payload, int &$sent, int &$refused): void
    {
        $batch = [];
        $hashes = [];
        $table = '';

        foreach ($models as $model) {
            $entry = $payload($model);
            $hash = hash('sha256', (string) json_encode($entry, JSON_INVALID_UTF8_SUBSTITUTE));

            if ($hash !== $model->getAttribute($column)) {
                $batch[] = $entry;
                $hashes[$model->getKey()] = $hash;
                $table = $model->getTable();
            }
        }

        if ($batch === []) {
            return;
        }

        try {
            $this->post($token, $batch, $table, $column, $hashes);
            $sent += count($batch);
        } catch (SyncException $e) {
            if ($e->status !== 400) {
                throw $e;
            }

            // One bad entry refuses the batch: send them singly.
            foreach (array_keys($hashes) as $index => $id) {
                try {
                    $this->post($token, [$batch[$index]], $table, $column, [$id => $hashes[$id]]);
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

    /**
     * @param  list<array<string, string>>  $batch
     * @param  array<int, string>  $hashes  by ID, in the batch's order
     */
    private function post(#[\SensitiveParameter] string $token, array $batch, string $table, string $column, array $hashes): void
    {
        $this->api->send('Readwise', 'POST', self::URL, ['Authorization' => 'Token '.$token], ['highlights' => $batch]);

        foreach ($hashes as $id => $hash) {
            DB::table($table)->where('id', $id)->update([$column => $hash]);
        }
    }

    /**
     * No date: the ones a link has move with ordinary use, which would send
     * the note again.
     *
     * @since 0.23.0
     *
     * @return array<string, string>
     */
    private function notePayload(Item $item): array
    {
        return $this->entry($item, (string) $item->note, ['highlight_url' => route('items.show', $item->getKey()).'#note']);
    }

    /**
     * @since 0.23.0
     *
     * @param  array<string, string>  $fields
     * @return array<string, string>
     */
    private function entry(Item $item, string $text, array $fields): array
    {
        $url = $item->originalUrl();

        return array_filter([
            'text' => mb_substr($text, 0, 8191),
            'title' => mb_substr($item->displayTitle(), 0, 511),
            'source_url' => $url !== null && mb_strlen($url) <= 2047 ? $url : '',
            'source_type' => 'docket',
            'category' => 'articles',
        ] + $fields, fn (string $value): bool => $value !== '');
    }

    /**
     * @return array<string, string>
     */
    private function payload(Highlight $highlight): array
    {
        $item = $highlight->item;

        return $this->entry($item, $highlight->quote, [
            'note' => mb_substr((string) $highlight->note, 0, 8191),
            'highlighted_at' => (string) $highlight->created_at?->toIso8601String(),
            'highlight_url' => route('items.show', $item->getKey()).'#highlight-'.$highlight->id,
        ]);
    }
}
