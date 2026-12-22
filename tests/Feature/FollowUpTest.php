<?php

namespace Tests\Feature;

use App\Jobs\CheckLink;
use App\Jobs\Middleware\LimitConcurrentFetches;
use App\Models\Item;
use App\Models\User;
use App\Services\LinkChecker;
use App\Services\Settings;
use App\Support\UsageLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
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
    public function test_checks_are_off_by_default_capped_and_claimed(): void
    {
        Queue::fake();
        Item::factory()->count(3)->create();
        Item::factory()->create(['url' => 'https://pdf.invalid/x', 'normalized_url' => 'https://pdf.invalid/x']);
        config(['docket.link_check.per_run' => 2]);
        $checker = app(LinkChecker::class);

        $this->assertSame(0, $checker->dispatchDue());
        app(Settings::class)->set('link_check.enabled', true);
        $this->assertSame(2, $checker->dispatchDue());
        $this->assertSame(1, $checker->dispatchDue());
        $this->assertSame(0, $checker->dispatchDue());
        Queue::assertPushed(CheckLink::class, 3);

        $this->app->instance(UsageLimits::class, new UsageLimits(concurrentFetches: 1));
        config(['docket.hosted' => true]);
        $this->assertInstanceOf(LimitConcurrentFetches::class, (new CheckLink(Item::query()->firstOrFail()))->middleware()[1]);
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
    public function test_get_is_tried_when_head_is_refused(): void
    {
        Http::fake(fn (Request $request) => Http::response('ok', $request->method() === 'HEAD' ? 405 : 200));
        $item = Item::factory()->create();

        app(LinkChecker::class)->check($item);

        $this->assertSame(0, $item->refresh()->link_failures);
        $this->assertNotNull($item->link_checked_at);
        Http::assertSentCount(2);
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

    /**
     * The ready choices are worked out on the day they are pressed.
     *
     * @since 0.23.0
     */
    public function test_the_ready_reminder_choices_count_from_today(): void
    {
        $item = Item::factory()->create();

        // 2026-12-23 is a Wednesday, 26 a Saturday and 27 a Sunday.
        foreach ([
            ['2026-12-23', 'tomorrow', '2026-12-24'],
            ['2026-12-23', 'weekend', '2026-12-26'],
            ['2026-12-26', 'weekend', '2026-12-27'],
            ['2026-12-27', 'weekend', '2027-01-02'],
            ['2026-12-23', 'next-week', '2026-12-28'],
        ] as [$today, $when, $expected]) {
            $this->travelTo(Carbon::parse($today.' 12:00'));
            $this->put(route('items.remind', $item), ['when' => $when])->assertSessionHasNoErrors();
            $this->assertSame($expected, $item->refresh()->remind_on?->toDateString(), "{$when} on {$today}");
        }
    }

    /**
     * @since 0.22.0
     */
    public function test_the_menu_count_takes_due_reminders_and_broken_links_by_index(): void
    {
        Item::factory()->create(['remind_on' => today()]);
        Item::factory()->create(['remind_on' => today()->addDay()]);
        Item::factory()->create()->forceFill(['link_broken_at' => now()])->save();

        Item::factory()->create(['remind_on' => today(), 'deleted_at' => now()]);

        foreach (['items_remind_on_index' => Item::dueReminders(), 'items_link_broken_at_index' => Item::brokenLinks()] as $index => $query) {
            $this->assertSame(1, $query->count());

            $plan = collect(DB::select('explain query plan '.$query->toSql(), $query->getBindings()))->pluck('detail')->implode("\n");
            $this->assertStringContainsString($index, $plan);
        }
    }

    /**
     * @since 0.22.0
     */
    public function test_a_check_that_learns_nothing_does_not_put_the_link_off_for_a_month(): void
    {
        Http::fake(['*' => Http::response('', 429)]);
        $unsure = Item::factory()->create();
        $unsure->forceFill(['link_failures' => 2])->save();
        $fine = Item::factory()->create();

        app(LinkChecker::class)->check($unsure);
        app(LinkChecker::class)->check($fine);

        $this->assertSame(2, $unsure->refresh()->link_failures);
        $this->assertTrue($unsure->link_next_check_at?->lte(now()->addDay()));
        $this->assertTrue($fine->refresh()->link_next_check_at?->lte(now()->addDays(7)));

        Queue::fake();
        app(LinkChecker::class)->queue($fine);
        $this->assertTrue($fine->refresh()->link_next_check_at?->lte(now()->addDay()));
    }

    /**
     * @since 0.22.0
     */
    public function test_the_offline_copy_is_renewed_when_a_reminder_or_broken_link_changes(): void
    {
        $item = Item::factory()->create(['content_html' => '<p>Saved.</p>']);
        $version = fn (): string => (string) $this->get(route('offline.articles'))->assertOk()->json('items.0.version');
        $seen = [$version()];

        foreach ([['remind_on' => today()], ['link_broken_at' => now(), 'link_error' => 'HTTP 404'], ['link_error' => 'HTTP 410']] as $change) {
            $item->forceFill($change)->save();
            $seen[] = $version();
        }

        $this->assertCount(4, array_unique($seen));
        $this->assertNotSame('', $seen[0]);
    }
}
