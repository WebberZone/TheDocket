<?php

namespace Tests\Feature\Items;

use App\Enums\ItemSource;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SaveFromBookmarkletAndShareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    public function test_the_bookmarklet_requires_confirmation_before_saving(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)
            ->get('/save?url='.urlencode('https://example.com/article').'&title='.urlencode('An article | Example'))
            ->assertOk()
            ->assertSee('Save link')
            ->assertSee('An article | Example');

        $this->assertSame(0, Item::query()->count());

        $this->actingAs($user)->post('/save', [
            'url' => 'https://example.com/article',
            'title' => 'An article | Example',
        ])->assertOk()->assertSee('Saved to Docket');

        $item = Item::query()->sole();
        $this->assertSame(ItemSource::Bookmarklet, $item->source);
        $this->assertSame('An article | Example', $item->title);

        Queue::assertPushed(FetchItemContent::class);
    }

    public function test_a_cross_site_get_does_not_resurface_an_archived_link(): void
    {
        $user = User::factory()->create();
        $item = Item::factory()->fetched()->archived()->create([
            'url' => 'https://example.com/article',
            'normalized_url' => 'https://example.com/article',
        ]);

        $this->actingAs($user)
            ->get('/save?url='.urlencode($item->url))
            ->assertOk()->assertSee('Save link');

        $this->assertSame('archived', $item->refresh()->status->value);
        Queue::assertNothingPushed();
    }

    public function test_android_share_requires_confirmation_before_saving(): void
    {
        // Most Android apps put the link in "text", often after a headline.
        $this->actingAs(User::factory()->create())
            ->get('/share?title='.urlencode('Great read').'&text='.urlencode('Have a look at this: https://example.com/story?id=7. Worth it'))
            ->assertOk()->assertSee('Save link');

        $this->assertSame(0, Item::query()->count());
        $this->post('/share', ['url' => 'https://example.com/story?id=7', 'title' => 'Great read'])
            ->assertRedirect('/unread')->assertSessionHas('status', 'Saved. The article is being fetched.');

        $item = Item::query()->sole();
        $this->assertSame('https://example.com/story?id=7', $item->url);
        $this->assertSame(ItemSource::Share, $item->source);
        $this->assertSame('Great read', $item->title);
    }

    public function test_iphone_share_preview_encodes_url_query_values_and_saves_only_after_confirmation(): void
    {
        $user = User::factory()->create();
        $url = 'https://example.com/story?one=first&two=second';
        $previewPath = '/share?url='.urlencode($url);

        $this->actingAs($user)
            ->get($previewPath)
            ->assertOk()
            ->assertSee('Save link')
            ->assertSee(e($url), false)
            ->assertSee('Cancel');

        $this->assertSame(0, Item::query()->count());

        $this->actingAs($user)
            ->post('/share', ['url' => $url])
            ->assertRedirect('/unread');

        $this->assertSame(1, Item::query()->count());

        $this->actingAs($user)
            ->post('/share', ['url' => $url])
            ->assertRedirect('/unread');

        $this->assertSame(1, Item::query()->count());
    }
}
