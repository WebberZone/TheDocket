<?php

namespace Tests\Feature;

use App\Enums\ItemSource;
use App\Jobs\FetchItemContent;
use App\Jobs\PollFeed;
use App\Models\Feed;
use App\Models\Item;
use App\Models\User;
use App\Services\Feeds\FeedException;
use App\Services\Feeds\FeedLimits;
use App\Services\Feeds\FeedParser;
use App\Services\Feeds\FeedPoller;
use App\Services\Feeds\Opml;
use App\Services\InstallationResetter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * RSS and Atom subscriptions, and OPML.
 *
 * @since 0.22.0
 */
class FeedTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        Queue::fake([FetchItemContent::class, PollFeed::class]);
    }

    /**
     * @since 0.22.0
     *
     * @param  list<int>  $numbers
     */
    private function rss(array $numbers): string
    {
        $items = implode('', array_map(fn (int $n): string => "<item><title>Post {$n}</title><link>/p/{$n}</link><guid isPermaLink=\"false\">id-{$n}</guid><pubDate>".gmdate('r', 1_700_000_000 + $n * 60).'</pubDate><enclosure url="https://cdn.example.com/a.mp3" type="audio/mpeg"/></item>', $numbers));

        return "<?xml version=\"1.0\"?><rss version=\"2.0\"><channel><title>Blog</title><link>https://blog.example.com/</link>{$items}</channel></rss>";
    }

    /**
     * @since 0.22.0
     */
    private function feed(array $attributes = []): Feed
    {
        return Feed::query()->create($attributes + ['url' => 'https://blog.example.com/feed', 'backlog' => 5]);
    }

    /**
     * @since 0.22.0
     */
    public function test_following_saves_the_newest_entries_and_later_only_new_ones(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push($this->rss(range(1, 8)), 200, ['ETag' => '"v1"'])
            ->push('', 304)
            ->push($this->rss(range(1, 10)), 200, ['ETag' => '"v2"'])]);

        $this->post('/feeds', ['url' => 'https://blog.example.com/feed', 'backlog' => 5])->assertRedirect('/feeds')->assertSessionHasNoErrors();

        $this->assertSame(['Post 4', 'Post 5', 'Post 6', 'Post 7', 'Post 8'], Item::query()->orderBy('id')->pluck('title')->all());
        $this->assertSame(ItemSource::Feed, Item::query()->firstOrFail()->source);
        $this->assertSame('https://blog.example.com/p/4', Item::query()->orderBy('id')->value('url'));
        $feed = Feed::query()->sole();
        $this->assertSame(['Blog', '"v1"'], [$feed->title, $feed->etag]);

        app(FeedPoller::class)->check($feed);
        Http::assertSent(fn (Request $request): bool => $request->header('If-None-Match') === ['"v1"']);
        $this->assertSame(5, Item::query()->count());

        // Removed for good: still remembered, so it does not come back.
        Item::query()->where('title', 'Post 8')->firstOrFail()->forceDelete();
        app(FeedPoller::class)->check($feed);
        $this->assertSame(['Post 9', 'Post 10'], Item::query()->orderByDesc('id')->limit(2)->pluck('title')->reverse()->values()->all());
        $this->assertSame(6, Item::query()->count());
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'cdn.example.com'));
    }

    /**
     * @since 0.23.0
     */
    public function test_feeds_share_a_daily_limit_and_what_it_leaves_out_is_skipped_for_good(): void
    {
        config(['docket.feeds.items_per_day' => 4, 'docket.feeds.max_items' => 6]);
        Http::fake([
            'a.example.com/*' => Http::sequence()->push($this->rss(range(1, 3)), 200, ['ETag' => '"a1"'])->push($this->rss(range(1, 3)))->push($this->rss(range(1, 5))),
            'b.example.com/*' => Http::response($this->rss(range(11, 13)), 200, ['ETag' => '"b1"']),
        ]);
        $first = $this->feed(['url' => 'https://a.example.com/f', 'seen' => []]);
        $second = $this->feed(['url' => 'https://b.example.com/f', 'seen' => []]);

        app(FeedPoller::class)->check($first);
        app(FeedPoller::class)->check($second);

        $this->assertSame(4, Item::query()->count());
        // The newest of the second feed fits; the rest are not kept for later.
        $this->assertSame('https://b.example.com/p/13', Item::query()->orderByDesc('id')->value('url'));
        $this->assertSame([1, 2, '"b1"'], [$second->refresh()->saved, $second->skipped, $second->etag]);

        app(FeedPoller::class)->check($first);
        $this->assertSame(4, Item::query()->count());
        $this->assertSame(0, $first->refresh()->skipped);

        // Deleting does not make room the same day.
        Item::query()->firstOrFail()->forceDelete();
        $this->assertSame(0, app(FeedLimits::class)->room());

        $this->travel(1)->days();
        app(FeedPoller::class)->check($first);
        $this->assertSame(5, Item::query()->count());
        app(FeedPoller::class)->check($second);
        $this->assertSame(5, Item::query()->count());
        $this->get('/feeds')->assertOk()->assertSee('5 saved, 0 skipped')->assertSee('1 saved, 2 skipped')->assertSee('Close to the limit.');
    }

    /**
     * @since 0.22.0
     */
    public function test_a_wrong_private_or_oversized_address_is_not_followed(): void
    {
        config(['docket.feeds.max_kb' => 1]);
        $this->dns->set('internal.example.com', '127.0.0.1');
        Http::fake([
            'html.example.com/*' => Http::response('<!DOCTYPE html><html></html>'),
            'big.example.com/*' => Http::response($this->rss(range(1, 50))),
            'moved.example.com/*' => Http::response('', 302, ['Location' => 'http://internal.example.com/feed']),
        ]);

        foreach (['https://html.example.com/', 'https://big.example.com/', 'https://moved.example.com/', 'https://internal.example.com/'] as $url) {
            $this->post('/feeds', ['url' => $url])->assertSessionHasErrors('url');
        }

        $this->assertSame(0, Feed::query()->count());
    }

    /**
     * @since 0.22.0
     */
    public function test_atom_and_rdf_are_read_and_document_types_refused(): void
    {
        $parser = new FeedParser();
        $atom = $parser->parse('<feed xmlns="http://www.w3.org/2005/Atom"><title>A</title><entry><id>1</id><title>One</title><link rel="enclosure" href="https://x.test/a.mp3"/><link href="post"/></entry><entry><id>2</id><link href="javascript:alert(1)"/></entry></feed>', 'https://a.example.com/dir/atom');
        $this->assertSame(['https://a.example.com/dir/post'], array_column($atom['entries'], 'url'));
        $rdf = $parser->parse('<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#" xmlns="http://purl.org/rss/1.0/"><channel><title>R</title></channel><item><title>Two</title><link>https://r.example.com/2</link></item></rdf:RDF>', 'https://r.example.com/rss');
        $this->assertSame(['Two'], array_column($rdf['entries'], 'title'));

        foreach ([
            '<?xml version="1.0"?><!-- x --><!DOCTYPE rss [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss><channel><title>&x;</title></channel></rss>',
            mb_convert_encoding('<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE rss [<!ENTITY x "y">]><rss><channel/></rss>', 'UTF-16', 'UTF-8'),
        ] as $hostile) {
            try {
                $parser->parse($hostile, 'https://a.example.com/');
                $this->fail('A document type was accepted.');
            } catch (FeedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @since 0.22.0
     */
    public function test_unfollowing_keeps_links_and_a_reset_removes_feeds(): void
    {
        Storage::fake('local');
        Item::factory()->create(['source' => ItemSource::Feed]);
        $this->delete(route('feeds.destroy', $this->feed()))->assertRedirect('/feeds');
        $this->assertSame([0, 1], [Feed::query()->count(), Item::query()->count()]);

        $this->feed();
        app(InstallationResetter::class)->resetContent();
        $this->assertSame(0, Feed::query()->count());
    }
}
