<?php

namespace Tests\Feature\Items;

use App\Enums\Feature;
use App\Enums\ItemSource;
use App\Enums\ItemStatus;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use App\Services\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Pasting a link into the app, and the de-duplication every save path
 * shares (it all goes through ItemSaver).
 */
class SaveFromWebTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    public function test_pasting_a_link_saves_it_and_queues_extraction(): void
    {
        $this->actingAs(User::factory()->create())
            ->from('/')
            ->post('/items', ['url' => 'https://example.com/post?utm_source=feed', 'tags' => 'reading, Later'])
            ->assertRedirect('/')
            ->assertSessionHas('status', 'Saved. The article is being fetched.');

        $item = Item::query()->sole();

        $this->assertSame('https://example.com/post?utm_source=feed', $item->url);
        $this->assertSame('https://example.com/post', $item->normalized_url);
        $this->assertSame(ItemSource::Web, $item->source);
        $this->assertSame(ItemStatus::Unread, $item->status);
        $this->assertNotNull($item->added_at);
        $this->assertSame(['Later', 'reading'], $item->tags->pluck('name')->all());

        Queue::assertPushed(FetchItemContent::class, fn (FetchItemContent $job) => $job->item->is($item));
    }

    /**
     * @since 0.23.0
     */
    public function test_a_note_is_saved_edited_searched_and_never_lost(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Shortcut')->plainTextToken;
        $url = 'https://example.com/guide';
        $note = fn (): ?string => Item::query()->sole()->note;

        $this->actingAs($user)->post('/items', ['url' => $url, 'title' => 'Gardening guide', 'note' => "First line\r\nSecond line"])->assertSessionHasNoErrors();
        $this->assertSame("First line\nSecond line", $note());
        $item = Item::query()->sole();

        $this->patch(route('items.note.update', $item), ['note' => 'Ask about the zeppelin', 'opened_on' => $item->noteHash()])->assertRedirect(route('items.show', $item).'#note');
        $this->get('/search?q=gardening+zeppelin')->assertSee('Gardening guide');
        app(Features::class)->set(Feature::Notes, false);
        $this->get('/search?q=gardening+zeppelin')->assertDontSee('Gardening guide');
        $this->post('/items', ['url' => $url, 'note' => 'Ignored while off']);
        $this->assertSame('Ask about the zeppelin', $note());
        app(Features::class)->set(Feature::Notes, true);

        // Saving the link again keeps the note, adds new text once, and a whole block only.
        $this->post('/items', ['url' => $url]);
        $this->post('/share', ['url' => $url, 'note' => 'zeppelin']);
        $this->post('/save', ['url' => $url, 'note' => 'zeppelin']);
        $this->assertSame("Ask about the zeppelin\n\nzeppelin", $note());

        // Too long together: refused, with the typed text kept, and nothing changed.
        $long = str_repeat('x', Item::MAX_NOTE);
        $added = Item::query()->sole()->added_at;
        $this->travel(1)->minutes();
        $this->from('/unread')->post('/items', ['url' => $url, 'note' => $long, 'quick_add' => '1', 'return_to' => '/archive'])
            ->assertRedirect('/archive')->assertSessionHasErrors('note')->assertSessionHasInput('note', $long);
        $this->patch(route('items.note.update', $item), ['note' => $long.'x'])->assertSessionHasErrorsIn('note', 'note');
        $this->withToken($token)->postJson('/api/items', ['url' => $url, 'note' => $long])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson('/api/items', ['url' => 'https://example.com/other', 'note' => $long.'x'])->assertUnprocessable();
        $this->assertSame("Ask about the zeppelin\n\nzeppelin", $note());
        $this->assertEquals($added, Item::query()->sole()->added_at);

        $response = $this->postJson('/api/items', ['url' => $url, 'note' => 'From my phone'])->assertOk()->assertJsonPath('notes', true);
        $this->assertStringNotContainsString('zeppelin', (string) $response->getContent());
        $this->assertStringNotContainsString('From my phone', (string) $response->getContent());
        $this->assertStringEndsWith("\n\nFrom my phone", (string) $note());

        // A page opened before that text arrived must not wipe it.
        $this->patch(route('items.note.update', $item), ['note' => 'Old tab', 'opened_on' => $item->noteHash()])
            ->assertSessionHasErrorsIn('note', 'note')->assertSessionHasInput('note', 'Old tab');
        $this->assertStringEndsWith("\n\nFrom my phone", (string) $note());

        $this->patch(route('items.note.update', $item), ['note' => '', 'opened_on' => $item->refresh()->noteHash()]);
        $this->assertNull($note());
    }

    public function test_quick_add_rejects_an_external_return_destination(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/items', [
                'url' => 'https://example.com/new-link',
                'return_to' => 'https://evil.example/',
            ])
            ->assertRedirect('/unread');
    }

    public function test_saving_the_same_link_again_does_not_duplicate_it(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/items', ['url' => 'https://Example.com:443/a/?b=2&a=1#comments']);

        $item = Item::query()->sole();
        $item->archive();
        $item->forceFill(['added_at' => now()->subYear()])->save();

        $this->actingAs($user)
            ->post('/items', ['url' => 'https://example.com/a/?a=1&b=2&fbclid=abc', 'tags' => 'again'])
            ->assertSessionHas('status', 'Already saved; moved it back to the top of your list.');

        $this->assertSame(1, Item::query()->count());

        $item->refresh();
        $this->assertSame(ItemStatus::Unread, $item->status, 'Saving again moves it back to unread, as Pocket did.');
        $this->assertTrue($item->added_at->isToday());
        $this->assertSame(['again'], $item->tags->pluck('name')->all());

        Queue::assertPushed(FetchItemContent::class, 1);
    }
}
