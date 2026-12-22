<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A list's public page.
 *
 * @since 0.22.0
 */
class PublicListTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 0.22.0
     */
    public function test_a_shared_list_shows_titles_and_links_only_until_turned_off(): void
    {
        $user = User::factory()->create();
        $list = ReadingList::query()->create(['name' => 'Good reads']);
        $list->items()->attach([
            Item::factory()->create(['title' => 'Shown', 'url' => 'https://example.com/a', 'excerpt' => 'SECRET-EXCERPT', 'content_html' => '<p>SECRET-BODY</p>'])->id,
            Item::factory()->create(['title' => 'BINNED', 'deleted_at' => now()])->id,
            Item::factory()->create(['title' => 'MAILED', 'url' => 'https://email.invalid/x', 'normalized_url' => 'https://email.invalid/x'])->id,
        ]);
        Item::factory()->create(['title' => 'ELSEWHERE']);

        $this->actingAs($user)->post(route('lists.share', $list))->assertRedirect();
        $token = (string) $list->refresh()->share_token;
        $this->assertSame(40, strlen($token));
        $this->post(route('lists.share', $list));
        $this->assertSame($token, $list->refresh()->share_token);
        $this->get(route('lists.show', $list))->assertSee(route('public.list', $token));

        auth()->logout();
        $response = $this->get('/l/'.$token)->assertOk()->assertSee('Shown')->assertSee('https://example.com/a')
            ->assertDontSee(['SECRET-EXCERPT', 'SECRET-BODY', 'BINNED', 'MAILED', 'ELSEWHERE'])
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString("default-src 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertSame([], $response->headers->getCookies());
        $this->assertContains('throttle:60,1,public-list', Route::getRoutes()->getByName('public.list')?->gatherMiddleware() ?? []);
        $this->get('/l/'.str_repeat('a', 40))->assertNotFound();

        $this->actingAs($user)->delete(route('lists.unshare', $list))->assertRedirect();
        auth()->logout();
        $this->get('/l/'.$token)->assertNotFound();
    }

    /**
     * @since 0.22.0
     */
    public function test_sharing_needs_the_password(): void
    {
        $this->actingAs(User::factory()->create());
        session()->forget('auth.password_confirmed_at');
        $list = ReadingList::query()->create(['name' => 'L']);

        $this->post(route('lists.share', $list))->assertRedirect(route('password.confirm'));
        $this->assertNull($list->refresh()->share_token);
    }

    /**
     * @since 0.22.0
     */
    public function test_a_list_or_tag_feed_holds_titles_and_links_until_turned_off(): void
    {
        $user = User::factory()->create();
        $list = ReadingList::query()->create(['name' => 'A & <B>']);
        $tag = Tag::factory()->create();
        $item = Item::factory()->create(['title' => "Odd \x0B <title> & co", 'url' => 'https://example.com/a?x=1&y=2', 'excerpt' => 'SECRET', 'content_html' => '<p>SECRET</p>']);
        $mail = Item::factory()->create(['title' => 'MAILED', 'url' => 'https://email.invalid/x', 'normalized_url' => 'https://email.invalid/x']);

        foreach ([[$list, 'lists'], [$tag, 'tags']] as [$source, $routes]) {
            $source->items()->attach([$item->id, $mail->id]);
            $this->actingAs($user)->post(route($routes.'.feed', $source))->assertRedirect();
            $token = (string) $source->refresh()->feed_token;
            $page = $routes === 'lists' ? route('lists.show', $source) : route('items.tagged', $source);
            $this->get($page)->assertOk()->assertSee(route('public.feed', $token));
            auth()->logout();

            $response = $this->get('/f/'.$token)->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=utf-8')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee(['SECRET', 'MAILED']);
            $this->assertStringContainsString("default-src 'none'", (string) $response->headers->get('Content-Security-Policy'));
            $this->assertSame([], $response->headers->getCookies());
            $xml = simplexml_load_string((string) $response->getContent());
            $this->assertNotFalse($xml);
            $this->assertCount(1, $xml->channel->item);
            $this->assertSame('https://example.com/a?x=1&y=2', (string) $xml->channel->item[0]->link);

            $this->actingAs($user)->delete(route($routes.'.unfeed', $source));
            auth()->logout();
            $this->get('/f/'.$token)->assertNotFound();
        }

        $this->assertContains('throttle:60,1,public-feed', Route::getRoutes()->getByName('public.feed')?->gatherMiddleware() ?? []);
    }

    /**
     * @since 0.22.0
     */
    public function test_list_pages_do_not_load_article_bodies(): void
    {
        $this->actingAs(User::factory()->create());
        $list = ReadingList::query()->create(['name' => 'L']);
        $list->forceFill(['share_token' => str_repeat('a', 40)])->save();
        $list->items()->attach(Item::factory()->create(['title' => 'Listed', 'content_html' => '<p>x</p>'])->id);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        foreach (['/l/'.str_repeat('a', 40), route('lists.show', $list), route('lists.show', [$list, 'q' => 'Listed'])] as $url) {
            $this->get($url)->assertOk()->assertSee('Listed');
        }

        $this->assertSame([], preg_grep('/"items"\.\*|content_html|content_text|select \* from "items"/', $queries));
    }
}
