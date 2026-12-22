<?php

namespace Tests\Feature;

use App\Jobs\SyncHighlights;
use App\Models\Highlight;
use App\Models\Item;
use App\Models\Setting;
use App\Models\User;
use App\Services\Sync\Destinations;
use App\Services\Sync\SyncSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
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
     * @since 0.23.0
     */
    public function test_a_stored_notion_page_moves_to_where_its_card_reads_it(): void
    {
        Setting::query()->create(['key' => 'sync', 'value' => ['notion' => true, 'notion_parent' => self::PAGE]]);

        (require database_path('migrations/2026_12_23_000016_move_notion_parent_setting.php'))->up();

        $this->assertSame(self::PAGE, app(Destinations::class)->all()['notion']->value('parent'));
    }

    /**
     * @since 0.22.0
     */
    public function test_nothing_is_sent_until_a_service_is_turned_on(): void
    {
        Http::fake();
        $this->highlight();

        SyncHighlights::dispatchSync();

        Http::assertNothingSent();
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
    public function test_one_refused_article_does_not_hold_up_the_rest(): void
    {
        $page = 'aaaaaaaa-0000-0000-0000-000000000001';
        Http::fake([
            'api.notion.com/v1/pages' => Http::sequence()->push([], 400)->push(['id' => $page])->push([], 400),
            'api.notion.com/v1/blocks/*' => Http::response(['results' => [['id' => $page]]]),
        ]);
        $this->highlight();
        $second = $this->highlight();
        $this->turnOn('notion');

        SyncHighlights::dispatchSync();

        $this->assertNotNull($second->refresh()->getAttribute('notion_block_id'));
        $this->assertStringContainsString('1 sent, 1 refused.', (string) app(SyncSettings::class)->lastResult('notion'));
    }

    /**
     * @since 0.22.0
     */
    public function test_a_refused_readwise_batch_is_sent_one_at_a_time(): void
    {
        Http::fake(['readwise.io/*' => Http::sequence()->push([], 400)->push([], 400)->push([])]);
        $this->highlight();
        $this->highlight();
        $this->turnOn('readwise');

        SyncHighlights::dispatchSync();

        Http::assertSentCount(3);
        $this->assertStringContainsString('1 sent, 1 refused.', (string) app(SyncSettings::class)->lastResult('readwise'));
    }

    /**
     * @since 0.22.0
     */
    public function test_a_new_account_or_parent_page_gets_everything_again(): void
    {
        Http::fake(['readwise.io/*' => Http::response([])]);
        $highlight = $this->highlight();
        $this->turnOn('readwise');
        SyncHighlights::dispatchSync();

        $this->delete(route('highlights.disconnect', 'readwise'));
        $this->turnOn('readwise');
        SyncHighlights::dispatchSync();
        Http::assertSentCount(1);

        $this->turnOn('readwise', 'another');
        SyncHighlights::dispatchSync();
        Http::assertSentCount(2);

        $this->turnOn('notion');
        DB::table('highlights')->update(['notion_block_id' => 'kept']);
        $this->turnOn('notion', 'rotated');
        $this->assertSame('kept', $highlight->refresh()->getAttribute('notion_block_id'));
        $this->turnOn('notion', parent: str_repeat('b', 32));
        $this->assertNull($highlight->refresh()->getAttribute('notion_block_id'));
    }

    /**
     * @since 0.22.0
     */
    public function test_a_refused_edit_does_not_hold_back_new_highlights(): void
    {
        $id = 'aaaaaaaa-0000-0000-0000-000000000001';
        $old = $this->highlight();
        DB::table('items')->update(['notion_page_id' => $id]);
        Http::fake([
            'api.notion.com/v1/blocks/*/children' => Http::response(['results' => [['id' => $id]]]),
            'api.notion.com/v1/blocks/*' => Http::response([], 400),
        ]);
        $this->turnOn('notion');
        DB::table('items')->update(['notion_page_id' => $id]);
        DB::table('highlights')->update(['notion_block_id' => $id, 'notion_hash' => 'stale']);
        $new = $old->item->highlights()->create(['quote' => 'Later words']);

        SyncHighlights::dispatchSync();

        $this->assertSame($id, $new->refresh()->getAttribute('notion_block_id'));
        $this->assertStringContainsString('1 sent, 1 refused.', (string) app(SyncSettings::class)->lastResult('notion'));
    }

    /**
     * @since 0.22.0
     */
    public function test_a_refused_notion_batch_is_sent_one_at_a_time(): void
    {
        $id = 'aaaaaaaa-0000-0000-0000-000000000001';
        Http::fake([
            'api.notion.com/v1/pages' => Http::response(['id' => $id]),
            'api.notion.com/v1/blocks/*' => Http::sequence()->push([], 400)->push([], 400)->push(['results' => [['id' => $id]]]),
        ]);
        $bad = $this->highlight();
        $good = $bad->item->highlights()->create(['quote' => 'Good words']);
        $this->turnOn('notion');

        SyncHighlights::dispatchSync();

        $this->assertNull($bad->refresh()->getAttribute('notion_block_id'));
        $this->assertSame($id, $good->refresh()->getAttribute('notion_block_id'));
        $this->assertStringContainsString('1 sent, 1 refused.', (string) app(SyncSettings::class)->lastResult('notion'));
    }
}
