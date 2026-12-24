<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Jobs\SyncHighlights;
use App\Models\Highlight;
use App\Models\Item;
use App\Models\Setting;
use App\Models\User;
use App\Services\Features;
use App\Services\Sync\Destinations;
use App\Services\Sync\SyncSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Sending highlights to Readwise, Notion and an Obsidian vault.
 *
 * @since 0.22.0
 */
class HighlightSyncTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = '0123456789abcdef0123456789abcdef';

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->dns->set('readwise.io', '93.184.216.34');
        $this->dns->set('api.notion.com', '93.184.216.34');
    }

    private function highlight(): Highlight
    {
        $item = Item::factory()->create(['title' => 'A/B: testing?']);

        return $item->highlights()->create(['quote' => 'Kept words', 'note' => 'Mine']);
    }

    /**
     * Connected as the card would, without its check with the service.
     */
    private function turnOn(string $service, ?string $token = null, string $parent = self::PAGE): void
    {
        $values = ['token' => $token ?? 'secret-'.$service] + ($service === 'notion' ? ['parent' => $parent] : []);
        app(Destinations::class)->all()[$service]->save($values);
    }

    /**
     * @since 0.23.0
     */
    public function test_a_token_is_checked_with_the_service_before_it_is_stored(): void
    {
        $this->withSession(['auth.password_confirmed_at' => time()]);
        Http::fake([
            'readwise.io/api/v2/auth/' => Http::sequence()->push('', 401)->push('', 204),
            'api.notion.com/v1/users/me' => Http::response(['id' => 'me']),
            'api.notion.com/v1/pages/*' => Http::sequence()->push([], 404)->push(['id' => 'page']),
        ]);

        $this->put(route('highlights.connect', 'readwise'), ['secret' => ['token' => 'bad']])->assertSessionHasErrors('connection', errorBag: 'connection-readwise');
        $this->assertNull(app(Destinations::class)->all()['readwise']->value('token'));
        $this->put(route('highlights.connect', 'readwise'), ['secret' => ['token' => 'good']])->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->header('Authorization') === ['Token good']);

        $notion = ['secret' => ['token' => 'good'], 'connection' => ['parent' => 'https://www.notion.so/Reading-'.self::PAGE]];
        $this->put(route('highlights.connect', 'notion'), $notion)->assertSessionHasErrors('connection', errorBag: 'connection-notion');
        $this->put(route('highlights.connect', 'notion'), $notion)->assertSessionHasNoErrors();
        $this->assertSame(self::PAGE, app(Destinations::class)->all()['notion']->value('parent'));
        $this->put(route('highlights.connect', 'notion'), ['connection' => ['parent' => 'nonsense']])->assertSessionHasErrors('parent', errorBag: 'connection-notion');
    }

    /**
     * @since 0.22.0
     */
    public function test_readwise_gets_each_highlight_once_until_it_changes(): void
    {
        Http::fake(['readwise.io/*' => Http::response([])]);
        $highlight = $this->highlight();
        $this->turnOn('readwise');

        SyncHighlights::dispatchSync();
        SyncHighlights::dispatchSync();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->header('Authorization') === ['Token secret-readwise']
            && json_decode($request->body(), true)['highlights'][0]['note'] === 'Mine');

        $highlight->update(['note' => 'Changed']);
        SyncHighlights::dispatchSync();
        Http::assertSentCount(2);
        $this->assertStringNotContainsString('secret-readwise', (string) json_encode(Setting::query()->get()->toArray()));
    }

    /**
     * @since 0.22.0
     */
    public function test_notion_adds_one_page_and_block_then_updates_the_block(): void
    {
        $page = 'aaaaaaaa-0000-0000-0000-000000000001';
        $block = 'bbbbbbbb-0000-0000-0000-000000000002';
        Http::fake([
            'api.notion.com/v1/pages' => Http::response(['id' => $page]),
            "api.notion.com/v1/blocks/{$page}/children" => Http::response(['results' => [['id' => $block]]]),
            "api.notion.com/v1/blocks/{$block}" => Http::response(['id' => $block]),
        ]);
        $highlight = $this->highlight();
        $this->turnOn('notion');

        SyncHighlights::dispatchSync();
        SyncHighlights::dispatchSync();
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && json_decode($request->body(), true)['parent']['page_id'] === self::PAGE);

        $highlight->update(['note' => str_repeat('n', 4500)]);
        SyncHighlights::dispatchSync();
        Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH' && str_ends_with($request->url(), $block)
            && count(json_decode($request->body(), true)['quote']['rich_text']) === 3);
    }

    /**
     * @since 0.23.0
     */
    public function test_readwise_gets_a_note_once_until_it_changes(): void
    {
        Http::fake(['readwise.io/*' => Http::response([])]);
        $item = Item::factory()->create(['note' => 'First thought']);
        $this->turnOn('readwise');
        $sent = fn (): array => Http::recorded()->map(fn (array $pair): array => json_decode($pair[0]->body(), true)['highlights'][0])->all();

        SyncHighlights::dispatchSync();
        // Ordinary use moves the dates, which must not send the note again.
        $this->travel(1)->days();
        $item->touch();
        SyncHighlights::dispatchSync();
        $this->assertSame(['First thought'], array_column($sent(), 'text'));
        $this->assertSame(route('items.show', $item).'#note', $sent()[0]['highlight_url']);

        $item->update(['note' => 'Second thought']);
        app(Features::class)->set(Feature::Notes, false);
        SyncHighlights::dispatchSync();
        Http::assertSentCount(1);
        app(Features::class)->set(Feature::Notes, true);
        SyncHighlights::dispatchSync();

        // A new account gets it again; a cleared note is not sent.
        $this->turnOn('readwise', 'another-account');
        SyncHighlights::dispatchSync();
        $item->update(['note' => null]);
        SyncHighlights::dispatchSync();
        $this->assertSame(['First thought', 'Second thought', 'Second thought'], array_column($sent(), 'text'));
    }

    /**
     * @since 0.23.0
     */
    public function test_notion_keeps_a_note_on_the_one_page_of_its_article(): void
    {
        $pages = 0;
        $blocks = 0;
        Http::fake(function (Request $request) use (&$pages, &$blocks) {
            if ($request->method() === 'POST') {
                return Http::response(['id' => sprintf('aaaaaaaa-0000-0000-0000-%012d', ++$pages)]);
            }

            if (! str_ends_with($request->url(), '/children')) {
                return Http::response(['id' => 'block']);
            }

            if (config('testing.page_gone') && str_contains($request->url(), 'aaaaaaaa-0000-0000-0000-000000000001')) {
                return Http::response([], 404);
            }

            return Http::response(['results' => array_map(function () use (&$blocks): array {
                return ['id' => sprintf('bbbbbbbb-0000-0000-0000-%012d', ++$blocks)];
            }, json_decode($request->body(), true)['children'])]);
        });
        $highlight = $this->highlight();
        $item = $highlight->item;
        $item->update(['note' => 'About it']);
        $this->turnOn('notion');
        $types = fn (): array => array_column(json_decode(Http::recorded()->last()[0]->body(), true)['children'], 'type');
        $sync = function (int $requests): void {
            $before = Http::recorded()->count();
            SyncHighlights::dispatchSync();
            $this->assertSame($requests, Http::recorded()->count() - $before);
        };

        // One page holds both, the note first.
        $sync(2);
        $this->assertSame(['paragraph', 'quote'], $types());
        $sync(0);

        $block = (string) $item->refresh()->notion_note_block_id;
        $item->update(['note' => 'Changed']);
        $sync(1);
        $patch = Http::recorded()->last()[0];
        $this->assertStringEndsWith('blocks/'.$block, $patch->url());
        $this->assertSame('Changed', json_decode($patch->body(), true)['paragraph']['rich_text'][0]['text']['content']);

        $item->update(['note' => null]);
        $sync(0);

        // The page is gone: what it held, the note too, goes to a new one.
        $item->update(['note' => 'Changed']);
        $item->highlights()->create(['quote' => 'More words']);
        config(['testing.page_gone' => true]);
        $sync(1);
        $this->assertSame([null, null], [$item->refresh()->notion_page_id, $item->notion_note_block_id]);
        $sync(2);
        $this->assertSame(['paragraph', 'quote', 'quote'], $types());

        // So does everything under a new parent page, and a link with only a note gets one.
        Item::factory()->create(['note' => 'Only this']);
        $this->turnOn('notion', parent: str_repeat('f', 32));
        $sync(4);
        $this->assertSame(['paragraph'], $types());
        $this->assertSame(4, $pages);
    }

    /**
     * @since 0.22.0
     */
    public function test_the_obsidian_notes_need_a_token_that_may_read_them(): void
    {
        Queue::fake();
        $kept = $this->highlight();
        $this->highlight()->item->delete();
        $this->post(route('tokens.store'), ['name' => 'vault', 'read_highlights' => '1']);
        $token = (string) session('plain_token');
        $old = User::query()->firstOrFail()->createToken('old')->plainTextToken;
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/highlights/notes')->assertUnauthorized();
        $this->withToken($old)->getJson('/api/highlights/notes')->assertForbidden();
        $this->withToken($old)->postJson('/api/items', ['url' => 'https://example.com/a'])->assertCreated();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/highlights/notes')->assertOk()
            ->assertJsonCount(1, 'notes')
            ->assertJsonPath('notes.0.file', "A B testing (docket-{$kept->item_id}).md")
            ->assertJsonPath('next', null);
    }

    /**
     * @since 0.22.0
     */
    public function test_a_refusal_is_recorded_and_retried_next_time(): void
    {
        Http::fake(['readwise.io/*' => Http::sequence()->push([], 401)->push([])]);
        $this->highlight();
        $this->turnOn('readwise');

        SyncHighlights::dispatchSync();
        $this->assertStringContainsString('rejected the token', (string) app(SyncSettings::class)->lastResult('readwise'));
        SyncHighlights::dispatchSync();

        $this->assertStringContainsString('1 sent.', (string) app(SyncSettings::class)->lastResult('readwise'));
        $this->get(route('settings.show', 'sync'))->assertOk()->assertDontSee('secret-readwise');
    }
}
