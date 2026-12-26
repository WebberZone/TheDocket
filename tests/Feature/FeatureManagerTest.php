<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\SettingsSection;
use App\Jobs\CaptureItemScreenshot;
use App\Jobs\CheckLink;
use App\Jobs\ExtractPdfText;
use App\Jobs\OptimizeMedia;
use App\Jobs\PollFeed;
use App\Jobs\SavePageCopy;
use App\Jobs\SyncHighlights;
use App\Models\EmailCapture;
use App\Models\Feed;
use App\Models\Item;
use App\Models\Rule;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;
use App\Services\DailyEmail;
use App\Services\Digest;
use App\Services\EncryptedSetting;
use App\Services\Features;
use App\Services\Feeds\FeedPoller;
use App\Services\Installer;
use App\Services\LinkChecker;
use App\Services\MediaOptimizationBatch;
use App\Services\Pdf\PdfText;
use App\Services\Pdfs;
use App\Services\Rules;
use App\Services\Settings;
use App\Services\Sync\Destinations;
use Closure;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;
use Throwable;

/**
 * The feature switches, and the icons they and the menu are drawn with.
 *
 * @since 0.23.0
 */
class FeatureManagerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * What each switch takes away: every route it guards, its menu entry, and
     * something it puts on a page (":name" is that route's address).
     *
     * @since 0.23.0
     *
     * @return array<string, array{Feature, list<string>, ?string, ?array{string, string}}>
     */
    public static function features(): array
    {
        $cases = [
            [Feature::Feeds, ['feeds.index', 'feeds.store', 'feeds.import', 'feeds.destroy', 'feeds.export'], 'feeds.index', null],
            [Feature::EmailCapture, ['email.index', 'email.save', 'email.dismiss', 'email.configure', 'email.token', 'email.senders.store', 'email.senders.destroy', 'email.inbound'], 'email.index', ['/settings/reading', ':email.index']],
            [Feature::Rules, ['rules.store', 'rules.apply', 'rules.destroy'], null, ['/settings/reading', 'settings/rules']],
            [Feature::SavedViews, ['saved-views.index', 'saved-views.store', 'saved-views.edit', 'saved-views.show', 'saved-views.update', 'saved-views.destroy'], null, ['/unread', 'Save this view']],
            [Feature::Reminders, ['reminders.index', 'reminders.email', 'items.remind', 'items.unremind'], 'reminders.index', ['article', 'name="remind_on"']],
            [Feature::LinkChecks, ['broken-links.index', 'items.check-link'], 'broken-links.index', ['article', 'stopped answering']],
            [Feature::Pdfs, ['pdfs.store', 'items.pdf', 'media.pdfs.start', 'media.pdfs.download'], null, ['/capture', ':pdfs.store']],
            [Feature::PageCopies, ['items.page', 'items.page.store', 'items.page.destroy'], null, ['article', 'Keep a copy']],
            [Feature::Screenshots, ['items.screenshot'], null, ['/settings/reading', 'settings/screenshots']],
            [Feature::Ai, ['items.ai.summary', 'items.ai.tags', 'items.ai.apply', 'items.ai.destroy', 'ai.update', 'ai.chatgpt.start', 'ai.chatgpt.finish', 'ai.connect', 'ai.disconnect', 'ai.models.refresh', 'ai.test'], null, ['article', 'Stored summary']],
            [Feature::HighlightSync, ['sync.now', 'highlights.connect', 'highlights.disconnect', 'api.highlights.notes'], null, ['/settings/security', 'name="read_highlights"']],
            [Feature::Digest, ['digest.update'], null, ['/', 'digest-title']],
            [Feature::Epub, ['items.epub', 'items.kindle', 'lists.kindle', 'tags.kindle', 'lists.epub', 'tags.epub', 'kindle.update'], null, ['article', '/epub']],
            [Feature::Sharing, ['lists.share', 'lists.unshare', 'lists.feed', 'lists.unfeed', 'tags.feed', 'tags.unfeed', 'public.list', 'public.feed'], null, ['tag', ':tags.feed']],
            [Feature::Listen, [], null, ['article', 'x-data="listen"']],
            [Feature::Media, ['media.index', 'media.optimize.status', 'media.optimize', 'media.optimize.all', 'media.optimize.retry', 'media.destroy', 'media.pdfs.start', 'media.pdfs.download'], 'media.index', null],
            [Feature::AutoExports, ['export.automatic', 'export.automatic.destroy'], null, ['/import', 'Automatic exports']],
            [Feature::Notes, ['items.note.update'], null, ['article', 'id="note"']],
            [Feature::Assistants, ['assistants.connect', 'assistants.approve', 'api.assistants.token', 'api.mcp'], null, ['/settings/reading', 'settings/assistants']],
        ];

        return array_combine(array_map(fn (array $case): string => $case[0]->value, $cases), $cases);
    }

    /**
     * @since 0.23.0
     */
    public function test_a_feature_that_is_off_takes_its_routes_menu_entry_and_controls_with_it(): void
    {
        foreach (self::features() as $case => [$feature, $routes, $menu, $control]) {
            $guarded = collect(Route::getRoutes()->getRoutes())
                ->filter(fn ($route): bool => in_array('feature:'.$feature->value, $route->gatherMiddleware(), true))
                ->map(fn ($route): string => (string) $route->getName())->values()->all();
            $this->assertEqualsCanonicalizing($routes, $guarded);

            $this->actingAs(User::factory()->create());
            $item = Item::factory()->fetched()->create(['ai_summary' => 'Stored summary', 'link_broken_at' => now()]);
            $item->attachTagNames(['zzz']);
            $tag = Tag::query()->firstOrFail();
            config(['docket.screenshots.enabled' => true]);
            $features = app(Features::class);

            $page = null;
            $needle = '';

            if ($control !== null) {
                $page = match ($control[0]) {
                    'article' => route('items.show', $item),
                    'tag' => route('items.tagged', $tag),
                    default => $control[0],
                };
                $needle = match ($control[1]) {
                    ':tags.feed' => route('tags.feed', $tag),
                    default => str_starts_with($control[1], ':') ? route(substr($control[1], 1)) : $control[1],
                };
            }

            foreach ([true, false, true] as $on) {
                $features->set($feature, $on);
                $this->assertSame($on, app(Features::class)->enabled($feature));

                if ($menu !== null) {
                    $html = $this->get('/')->getContent();
                    $on ? $this->assertStringContainsString('href="'.route($menu).'"', $html) : $this->assertStringNotContainsString('href="'.route($menu).'"', $html);
                    $this->get(route($menu))->assertStatus($on ? 200 : 404);
                }

                if ($page !== null) {
                    $response = $this->get($page)->assertOk();
                    $on ? $response->assertSee($needle, false) : $response->assertDontSee($needle, false);
                }

                if (! $on) {
                    foreach ($routes as $name) {
                        $route = Route::getRoutes()->getByName($name);
                        $url = '/'.preg_replace('/\{[^}]+\}/', '1', (string) $route?->uri());
                        $this->call($route->methods()[0], $url)->assertNotFound();
                    }
                }
            }

            $this->assertDatabaseHas('items', ['id' => $item->id, 'ai_summary' => 'Stored summary']);
        }
    }

    /**
     * The features that do work in the background.
     *
     * @since 0.23.0
     *
     * @return array<string, array{Feature}>
     */
    public static function workingFeatures(): array
    {
        $features = [Feature::Feeds, Feature::LinkChecks, Feature::PageCopies, Feature::Screenshots, Feature::HighlightSync, Feature::EmailCapture, Feature::Digest, Feature::Reminders, Feature::Pdfs, Feature::Media, Feature::Rules];

        return array_combine(array_column($features, 'value'), array_map(fn (Feature $feature): array => [$feature], $features));
    }

    /**
     * Each probe runs some work and says whether it did anything. The same
     * set-up must do nothing with the feature off and something with it on.
     *
     * @since 0.23.0
     */
    public function test_scheduled_and_queued_work_stops_while_a_feature_is_off(): void
    {
        foreach (self::workingFeatures() as $case => [$feature]) {
            $features = app(Features::class);

            foreach ([false, true] as $on) {
                // A fresh fixture each time, so the first pass leaves nothing behind.
                $features->set($feature, $on);

                foreach ($this->probes($feature, $feature->value.($on ? '-on' : '-off')) as $name => $probe) {
                    $this->assertSame($on, $probe(), "{$feature->value}: {$name}");
                }
            }
        }
    }

    /**
     * @since 0.23.0
     *
     * @return array<string, Closure(): bool>
     */
    private function probes(Feature $feature, string $tag): array
    {
        Queue::fake();
        Storage::fake('local');
        Http::fake(['*' => Http::response('<html><body><p>'.str_repeat('words ', 80).'</p></body></html>', 200, ['Content-Type' => 'text/html'])]);
        $item = Item::factory()->create(['url' => "https://example.com/{$tag}", 'normalized_url' => "https://example.com/{$tag}"]);

        // Whether the callback made a request, whatever came of the answer.
        $requests = function (Closure $work): bool {
            $before = Http::recorded()->count();

            try {
                $work();
            } catch (Throwable) {
                // The fake answer is not a feed, a picture or an API reply.
            }

            return Http::recorded()->count() > $before;
        };
        $queued = function (string $job, Closure $work): bool {
            $work();

            return Queue::pushed($job)->isNotEmpty();
        };

        switch ($feature) {
            case Feature::Feeds:
                $feed = Feed::query()->create(['url' => "https://example.com/{$tag}.xml", 'url_hash' => sha1($tag)]);

                return [
                    'schedule' => fn (): bool => $queued(PollFeed::class, fn () => app(FeedPoller::class)->dispatchDue()),
                    'job' => fn (): bool => $requests(fn () => app()->call([new PollFeed($feed->id), 'handle'])),
                ];
            case Feature::LinkChecks:
                return [
                    'schedule' => fn (): bool => $queued(CheckLink::class, fn () => app(LinkChecker::class)->dispatchDue()),
                    'job' => fn (): bool => $requests(fn () => app()->call([new CheckLink($item), 'handle'])),
                ];
            case Feature::PageCopies:
                return ['job' => fn (): bool => $requests(fn () => app()->call([new SavePageCopy($item), 'handle']))];
            case Feature::Screenshots:
                app(Settings::class)->set('screenshots.cloudflare_account_id', str_repeat('a', 32));
                app(EncryptedSetting::class)->set('screenshots.cloudflare_api_token', 'token');

                return ['job' => fn (): bool => $requests(fn () => app()->call([new CaptureItemScreenshot($item), 'handle']))];
            case Feature::HighlightSync:
                app(Destinations::class)->all()['readwise']->save(['token' => 'token']);
                $item->highlights()->create(['quote' => 'Kept words']);

                return [
                    'schedule' => fn (): bool => $queued(SyncHighlights::class, fn () => $this->runScheduled('docket:sync-highlights')),
                    'job' => fn (): bool => $requests(fn () => app()->call([new SyncHighlights(), 'handle'])),
                ];
            case Feature::EmailCapture:
                EmailCapture::query()->create(['message_hash' => $tag, 'sender' => 'me@example.com', 'subject' => 's', 'html' => 'x'])
                    ->forceFill(['created_at' => now()->subYear()])->save();

                return ['schedule' => function (): bool {
                    $before = EmailCapture::query()->count();
                    $this->runScheduled('docket:purge-email');

                    return EmailCapture::query()->count() < $before;
                }];
            case Feature::Digest:
                User::factory()->create();
                config(['mail.default' => 'array']);
                app(Digest::class)->save('oldest', null, true);
                $this->travelTo(now()->setTime(9, 0));

                return ['schedule' => function (): bool {
                    Setting::query()->where('key', 'daily_email.sent_on')->delete();

                    return app(DailyEmail::class)->sendDue();
                }];
            case Feature::Reminders:
                User::factory()->create();
                config(['mail.default' => 'array']);
                app(Digest::class)->save('off', null, false);
                app(DailyEmail::class)->save(7, true);
                $this->travelTo(now()->setTime(9, 0));
                $item->forceFill(['remind_on' => today()->toDateString()])->save();

                return ['schedule' => function (): bool {
                    Setting::query()->where('key', 'daily_email.sent_on')->delete();

                    return app(DailyEmail::class)->sendDue();
                }];
            case Feature::Pdfs:
                $item->forceFill(['pdf_bytes' => 10, 'pdf_hash' => 'hash'])->saveQuietly();
                Storage::disk('local')->put(Pdfs::path($item), '%PDF-1.4');

                return [
                    'queueing' => fn (): bool => $queued(ExtractPdfText::class, fn () => app(PdfText::class)->dispatch($item)),
                    'job' => function () use ($item): bool {
                        app()->call([new ExtractPdfText($item), 'handle']);
                        $item->refresh();

                        return $item->pdf_text_hash !== null || $item->pdf_text_note !== null;
                    },
                ];
            case Feature::Media:
                return ['job' => function (): bool {
                    $ran = false;
                    $this->mock(MediaOptimizationBatch::class, function (MockInterface $batch) use (&$ran): void {
                        $batch->shouldReceive('process')->andReturnUsing(function () use (&$ran): bool {
                            $ran = true;

                            return false;
                        });
                        // Off ends the run, so it is not left showing as running.
                        $batch->shouldReceive('fail');
                    });
                    app()->call([new OptimizeMedia(1), 'handle']);

                    return $ran;
                }];
            default:
                $rule = Rule::query()->create(['field' => Rule::URL, 'value' => 'example', 'tag' => "ruled-{$tag}"]);

                return ['saving' => fn (): bool => app(Rules::class)->apply($item, [$rule->field])];
        }
    }

    /**
     * @since 0.23.0
     */
    public function test_a_hosted_docket_offers_only_what_the_operator_lists(): void
    {
        $features = app(Features::class);
        $this->assertSame([Feature::Reminders->value, Feature::Listen->value], config('docket.hosted_features'));
        // What these two also need before they can be offered.
        Setting::query()->create(['key' => 'email_capture.hosted', 'value' => true]);

        foreach (Feature::cases() as $feature) {
            config(['docket.hosted' => true, 'docket.hosted_features' => []]);
            $this->assertFalse($features->available($feature), $feature->value);
            $this->assertFalse($features->enabled($feature), $feature->value);

            config(['docket.hosted_features' => [$feature->value]]);
            $this->assertTrue($features->available($feature), $feature->value);
            $this->assertFalse($features->available($feature === Feature::Rules ? Feature::Listen : Feature::Rules), $feature->value);

            config(['docket.hosted' => false, 'docket.hosted_features' => []]);
            $this->assertTrue($features->available($feature), $feature->value);
        }
    }

    /**
     * @since 0.23.0
     */
    public function test_the_features_tab_writes_the_existing_switches_without_asking_for_the_password(): void
    {
        $user = User::factory()->create();
        Setting::query()->create(['key' => 'ai', 'value' => ['enabled' => true, 'provider' => 'anthropic']]);

        $this->actingAs($user)->get('/settings/features')->assertOk()->assertSee('name="features[link-checks]"', false);
        $this->put('/settings/features', ['features' => ['ai' => '0', 'link-checks' => '1', 'feeds' => '0']])->assertRedirect('/settings/features');

        $this->assertSame(['enabled' => false, 'provider' => 'anthropic'], Setting::query()->where('key', 'ai')->value('value'));
        $this->assertTrue(settings('link_check.enabled'));
        $this->assertFalse(app(Features::class)->enabled(Feature::Feeds));
        $this->assertTrue(app(Features::class)->enabled(Feature::Rules));
        $this->assertArrayNotHasKey('link_check.enabled', Settings::fieldsFor(SettingsSection::Fetching));
    }

    /**
     * @since 0.23.0
     */
    public function test_pdfs_skipped_while_off_are_read_when_it_is_turned_back_on(): void
    {
        Queue::fake();
        app(Features::class)->set(Feature::Pdfs, false);
        Item::factory()->create()->forceFill(['pdf_bytes' => 10, 'pdf_hash' => 'hash'])->saveQuietly();

        $this->actingAs(User::factory()->create())->put('/settings/features', ['features' => ['pdfs' => '1']]);

        Queue::assertPushed(ExtractPdfText::class);
    }

    /**
     * Run one scheduled task by name.
     *
     * @since 0.23.0
     */
    private function runScheduled(string $name): void
    {
        // routes/console.php registers the tasks only once installed.
        app(Installer::class)->markInstalled();
        $this->app->forgetInstance(Schedule::class);
        ScheduleFacade::clearResolvedInstances();
        require base_path('routes/console.php');

        $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => $event->description === $name);
        $this->assertNotNull($event, $name);
        $event->run(app());
    }
}
