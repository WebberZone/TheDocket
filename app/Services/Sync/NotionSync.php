<?php

namespace App\Services\Sync;

use App\Models\Highlight;
use App\Models\Item;
use App\Services\Connections\ConnectionException;
use App\Services\Connections\Field;
use App\Services\Features;
use Illuminate\Support\Facades\DB;

/**
 * Send highlights and notes to Notion: one page per article under the owner's
 * chosen page, one paragraph block for its note and one quote block per
 * highlight. The IDs Notion returns are kept, so a later run updates a block
 * instead of adding another.
 *
 * @since 0.22.0
 */
class NotionSync extends BaseDestination
{
    private const BASE = 'https://api.notion.com/v1/';

    private const VERSION = '2026-03-11';

    /** Notion takes at most 2,000 characters in one piece of text. */
    private const PIECE = 2000;

    /** Keeps a request under Notion's 500 KB. */
    private const MAX_REQUEST = 400000;

    public function guide(): ?string
    {
        return 'notion';
    }

    public function id(): string
    {
        return 'notion';
    }

    public function name(): string
    {
        return 'Notion';
    }

    public function icon(): string
    {
        return 'document-text';
    }

    public function description(): string
    {
        return 'For keeping notes: one Notion page for each article.';
    }

    public function beta(): bool
    {
        return true;
    }

    public function fields(): array
    {
        return [
            Field::secret('token', 'Integration token', 'Create an internal integration in Notion and share one page with it.', 'sync.notion_token'),
            new Field('parent', 'Notion page to put articles under', help: 'Paste its link. Changing the page sends every highlight again.', key: 'sync.notion_parent'),
        ];
    }

    public function check(array $values): array
    {
        // A page link ends in its 32-character ID.
        $path = str_replace('-', '', (string) parse_url((string) $values['parent'], PHP_URL_PATH));

        if (preg_match('/([a-f0-9]{32})\/?\z/i', $path, $match) !== 1) {
            throw new ConnectionException('Paste the link to a Notion page, or its ID.', 'parent');
        }

        $values['parent'] = strtolower($match[1]);
        $headers = $this->headers((string) $values['token']);
        $this->probe(self::BASE.'users/me', $headers);
        $this->probe(self::BASE.'pages/'.$values['parent'], $headers);

        return $values;
    }

    /**
     * A different parent page has none of the highlights or notes, so they are sent again.
     */
    public function save(array $values): void
    {
        if (filled($values['parent'] ?? null) && $this->settings->changed('last_notion_parent', (string) $values['parent'])) {
            DB::table('highlights')->update(['notion_block_id' => null, 'notion_hash' => null]);
            DB::table('items')->update(['notion_page_id' => null, 'notion_note_block_id' => null, 'notion_note_hash' => null]);
        }

        parent::save($values);
    }

    /**
     * @since 0.22.0
     *
     * @return array{0: int, 1: int} highlights sent, and articles or highlights Notion refused
     *
     * @throws SyncException
     */
    public function run(int $deadline): array
    {
        $sent = 0;
        $refused = 0;
        $features = app(Features::class);

        foreach (Item::query()->withoutBodies()->annotated()->with('highlights')->lazyById(50, 'items.id', 'id') as $item) {
            $new = [];
            $changed = [];

            // The item stands for its note, which goes above the highlights.
            if ($item->currentNote($features) !== null) {
                if ($item->notion_note_block_id === null) {
                    $new[] = $item;
                } elseif ($item->notion_note_hash !== $this->hash($item)) {
                    $changed[] = $item;
                }
            }

            foreach ($item->highlights as $highlight) {
                if ($highlight->getAttribute('notion_block_id') === null) {
                    $new[] = $highlight;
                } elseif ($highlight->getAttribute('notion_hash') !== $this->hash($highlight)) {
                    $changed[] = $highlight;
                }
            }

            // A refusal must not hold up other highlights or later articles.
            foreach ($changed as $entry) {
                try {
                    $sent += $this->update($entry);
                } catch (SyncException $e) {
                    if (! $e->concernsOneArticle()) {
                        throw $e;
                    }

                    $refused++;
                }
            }

            if ($new !== []) {
                try {
                    [$added, $rejected] = $this->append($item, $new);
                    $sent += $added;
                    $refused += $rejected;
                } catch (SyncException $e) {
                    if (! $e->concernsOneArticle()) {
                        throw $e;
                    }

                    $refused++;
                }
            }

            if (time() >= $deadline) {
                break;
            }
        }

        return [$sent, $refused];
    }

    private function update(Highlight|Item $entry): int
    {
        $block = (string) $entry->getAttribute($entry instanceof Item ? 'notion_note_block_id' : 'notion_block_id');

        try {
            $this->send('PATCH', 'blocks/'.$block, [$this->type($entry) => ['rich_text' => $this->text($entry)]]);
        } catch (SyncException $e) {
            // Gone from Notion: add it again next time.
            if ($e->status !== 404) {
                throw $e;
            }

            $this->remember($entry, null, null);

            return 0;
        }

        $this->remember($entry, $block, $this->hash($entry));

        return 1;
    }

    /**
     * Keep the block an entry is in and what it holds, or forget both.
     *
     * @since 0.23.0
     */
    private function remember(Highlight|Item $entry, ?string $block, ?string $hash): void
    {
        $values = $entry instanceof Item
            ? ['notion_note_block_id' => $block, 'notion_note_hash' => $hash]
            : ['notion_block_id' => $block, 'notion_hash' => $hash];

        DB::table($entry->getTable())->where('id', $entry->getKey())->update($values);
    }

    /**
     * @param  list<Highlight|Item>  $entries
     * @return array{0: int, 1: int} highlights and notes sent and refused
     */
    private function append(Item $item, array $entries): array
    {
        $page = $item->getAttribute('notion_page_id') ?? $this->createPage($item);
        $batches = [[]];
        $size = 0;

        foreach ($entries as $entry) {
            $type = $this->type($entry);
            $block = ['object' => 'block', 'type' => $type, $type => ['rich_text' => $this->text($entry)]];
            $bytes = strlen((string) json_encode($block, JSON_INVALID_UTF8_SUBSTITUTE));

            if (count($batches[array_key_last($batches)]) === 100 || ($size > 0 && $size + $bytes > self::MAX_REQUEST)) {
                $batches[] = [];
                $size = 0;
            }

            $batches[array_key_last($batches)][] = [$entry, $block];
            $size += $bytes;
        }

        $sent = 0;
        $refused = 0;

        foreach ($batches as $batch) {
            try {
                $this->appendBatch($item, $page, $batch);
                $sent += count($batch);
            } catch (SyncException $e) {
                if ($e->status !== 400) {
                    throw $e;
                }

                // One bad entry refuses the batch: send them singly.
                foreach ($batch as $one) {
                    try {
                        $this->appendBatch($item, $page, [$one]);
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

        return [$sent, $refused];
    }

    /**
     * @param  list<array{0: Highlight|Item, 1: array<string, mixed>}>  $batch
     */
    private function appendBatch(Item $item, string $page, array $batch): void
    {
        try {
            $reply = $this->send('PATCH', 'blocks/'.$page.'/children', ['children' => array_column($batch, 1)]);
        } catch (SyncException $e) {
            if ($e->status === 404) {
                // The page is gone: make a new one next time.
                DB::table('items')->where('id', $item->id)->update(['notion_page_id' => null]);
                $this->remember($item, null, null);
                DB::table('highlights')->where('item_id', $item->id)->update(['notion_block_id' => null, 'notion_hash' => null]);
            }

            throw $e;
        }

        foreach ($batch as $index => [$entry]) {
            $this->remember($entry, $this->replyId($reply['results'][$index]['id'] ?? null), $this->hash($entry));
        }
    }

    private function createPage(Item $item): string
    {
        $url = $item->originalUrl();
        $link = $url !== null && mb_strlen($url) <= self::PIECE
            ? [['object' => 'block', 'type' => 'bookmark', 'bookmark' => ['url' => $url]]]
            : [];
        try {
            $reply = $this->send('POST', 'pages', [
                'parent' => ['page_id' => $this->value('parent')],
                'properties' => ['title' => ['title' => [['type' => 'text', 'text' => ['content' => mb_substr($item->displayTitle(), 0, self::PIECE)]]]]],
                'children' => $link,
            ]);
        } catch (SyncException $e) {
            throw $e->status === 404 ? new SyncException($e->getMessage()) : $e;
        }
        $page = $this->replyId($reply['id'] ?? null);
        DB::table('items')->where('id', $item->id)->update(['notion_page_id' => $page]);
        $item->setAttribute('notion_page_id', $page);

        return $page;
    }

    /**
     * An ID from a reply goes into later URLs, so only an ID is accepted.
     */
    private function replyId(mixed $id): string
    {
        if (! is_string($id) || preg_match('/\A[a-f0-9-]{32,36}\z/', $id) !== 1) {
            throw new SyncException('Notion gave an answer that could not be understood.');
        }

        return $id;
    }

    /**
     * @since 0.23.0
     */
    private function type(Highlight|Item $entry): string
    {
        return $entry instanceof Item ? 'paragraph' : 'quote';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function text(Highlight|Item $entry): array
    {
        $text = mb_scrub($entry instanceof Item
            ? (string) $entry->note
            : $entry->quote.($entry->note === null ? '' : "\n\n".$entry->note));

        return array_map(fn (string $piece): array => ['type' => 'text', 'text' => ['content' => $piece]], mb_str_split($text, self::PIECE));
    }

    private function hash(Highlight|Item $entry): string
    {
        return hash('sha256', $entry instanceof Item ? (string) $entry->note : $entry->quote."\0".$entry->note);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<mixed>
     */
    private function send(string $method, string $path, array $body): array
    {
        return $this->api->send('Notion', $method, self::BASE.$path, $this->headers((string) $this->value('token')), $body);
    }

    /**
     * @return array<string, string>
     */
    private function headers(#[\SensitiveParameter] string $token): array
    {
        return ['Authorization' => 'Bearer '.$token, 'Notion-Version' => self::VERSION];
    }
}
