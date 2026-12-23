<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\User;
use App\Services\LinkChecker;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Reminders and the broken-link check.
 *
 * @since 0.22.0
 */
class FollowUpTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    /**
     * @since 0.22.0
     */
    public function test_a_link_is_broken_after_three_failures_and_mends(): void
    {
        app(Settings::class)->set('link_check.enabled', true);
        $status = 404;
        Http::fake(function () use (&$status) {
            return Http::response('', $status);
        });
        $item = Item::factory()->create(['title' => 'Gone page']);
        $check = fn () => app(LinkChecker::class)->check($item->refresh());

        $check();
        $check();
        $this->assertNull($item->refresh()->link_broken_at);
        $check();
        $this->assertNotNull($item->refresh()->link_broken_at);
        $this->assertTrue($item->link_next_check_at?->gt(now()->addDays(20)));
        $this->get('/broken-links')->assertOk()->assertSee('Gone page')->assertSee('HTTP 404');

        // A refusal to a robot changes nothing.
        $status = 403;
        $check();
        $this->assertSame(3, $item->refresh()->link_failures);
        $status = 200;
        $check();
        $this->assertNull($item->refresh()->link_broken_at);
        $this->assertSame(0, $item->link_failures);
    }

    /**
     * @since 0.22.0
     */
    public function test_reminders_are_set_listed_and_cleared(): void
    {
        $item = Item::factory()->create(['title' => 'Read later']);

        $this->put(route('items.remind', $item), ['remind_on' => now()->subDay()->toDateString()])->assertSessionHasErrors('remind_on');
        $this->put(route('items.remind', $item), ['remind_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->get('/reminders')->assertSee('Read later')->assertSee('Due');
        $this->get(route('items.show', $item))->assertSee('Clear reminder');
        $this->get('/unread')->assertSee('Clear reminder');
        $this->delete(route('items.unremind', $item));
        $this->assertNull($item->refresh()->remind_on);
    }
}
