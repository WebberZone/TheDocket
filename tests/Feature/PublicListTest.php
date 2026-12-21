<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ReadingList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
