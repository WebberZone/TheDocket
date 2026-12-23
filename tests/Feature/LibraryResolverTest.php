<?php

namespace Tests\Feature;

use App\Contracts\LibraryResolver;
use App\Jobs\ExtractPdfText;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use App\Services\InstallationResetter;
use App\Services\ItemSaver;
use App\Services\Libraries;
use App\Services\Pdfs;
use App\Services\SchedulerHeartbeat;
use App\Services\Trash;
use App\Services\Usage;
use App\Support\Library;
use App\Support\PasskeySite;
use App\Support\UsageLimits;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\FakeAuthenticator;
use Tests\Support\FakeLibraryResolver;
use Tests\TestCase;

class LibraryResolverTest extends TestCase
{
    private string $root;

    private FakeLibraryResolver $resolver;

    private Library $alpha;

    private Library $beta;

    public function createApplication(): Application
    {
        /** @var Application $app */
        $app = require Application::inferBasePath().'/bootstrap/app.php';
        // As an add-on's register() would.
        $app->instance(LibraryResolver::class, $this->resolver);
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/docket-libraries-'.Str::random(10);
        $this->alpha = $this->library('alpha');
        $this->beta = $this->library('beta');
        $this->resolver = new FakeLibraryResolver($this->alpha, $this->beta);

        parent::setUp();

        config([
            'queue.default' => 'database',
            'cache.default' => 'database',
            'docket.scheduler.heartbeat_path' => $this->root.'/heartbeat',
        ]);
        app(SchedulerHeartbeat::class)->beat();

        foreach ([$this->beta, null, $this->alpha] as $library) {
            $this->libraries()->use($library);
            Artisan::call('migrate', ['--force' => true]);
        }
    }

    protected function tearDown(): void
    {
        $this->libraries()->use(null);
        parent::tearDown();
        File::deleteDirectory($this->root);
    }

    public function test_saves_and_reads_stay_in_the_chosen_library(): void
    {
        $this->assertSame(Libraries::CONNECTION, config('database.default'));

        app(ItemSaver::class)->save('https://example.com/alpha');
        Storage::disk(Item::disk())->put('items/1/note.txt', 'alpha');
        Cache::forever('greeting', 'alpha');

        $this->assertSame(['https://example.com/alpha'], Item::query()->pluck('url')->all());
        $this->assertFileExists($this->alpha->storage.'/private/items/1/note.txt');

        $this->libraries()->use($this->beta);
        $this->assertSame(0, Item::query()->count());
        $this->assertNull(Cache::get('greeting'));
        $this->assertFalse(Storage::disk(Item::disk())->exists('items/1/note.txt'));

        $this->libraries()->use(null);
        $this->assertSame(0, Item::query()->count());

        $this->libraries()->use($this->alpha);
        $this->assertSame(1, Item::query()->count());
        $this->assertSame('alpha', Cache::get('greeting'));
    }

    /**
     * Permanent deletes and expiry act on the current library's rows and files.
     *
     * @since 0.22.0
     */
    public function test_the_trash_stays_in_the_current_library(): void
    {
        $items = [];
        foreach ([$this->beta, $this->alpha] as $library) {
            $this->libraries()->use($library);
            $item = app(ItemSaver::class)->save("https://example.com/{$library->key}")->item;
            Storage::disk(Item::disk())->put($item->storageDirectory().'/image.png', 'x');
            $item->delete();
            $items[$library->key] = $item;
        }
        $file = '/private/'.$items['alpha']->storageDirectory().'/image.png';

        $this->travel(31)->days();
        $this->assertSame(1, app(Trash::class)->purgeExpired());
        $this->assertFileDoesNotExist($this->alpha->storage.$file);
        $this->assertFileExists($this->beta->storage.$file);

        $this->libraries()->use($this->beta);
        $this->actingAs(User::factory()->create())->delete("/trash/{$items['beta']->id}")->assertRedirect();
        $this->assertSame(0, Item::withTrashed()->count());
        $this->assertFileDoesNotExist($this->beta->storage.$file);
    }

    public function test_a_web_request_saves_into_the_current_library(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/items', ['url' => 'https://example.com/web'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Item::query()->count());
        $this->libraries()->use($this->beta);
        $this->assertSame(0, Item::query()->count());
    }

    public function test_a_queued_job_runs_in_the_library_that_queued_it(): void
    {
        Http::fake(['*' => Http::response('<html><head><title>Fetched</title></head><body><article><p>'.str_repeat('Words in an article. ', 80).'</p></article></body></html>', 200, ['Content-Type' => 'text/html'])]);

        app(ItemSaver::class)->save('https://example.com/alpha');
        $this->libraries()->use($this->beta);
        app(ItemSaver::class)->save('https://example.com/beta');

        // Both queued on the one .env database, each naming its library.
        $this->libraries()->use(null);
        $this->assertSame(['alpha', 'beta'], DB::table('jobs')->orderBy('id')->pluck('payload')
            ->map(fn (string $payload): string => json_decode($payload, true)[Libraries::PAYLOAD_KEY])->all());

        // The daemon loop, so it switches back between jobs.
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);

        $this->assertSame(0, DB::connection('sqlite')->table('jobs')->count());
        $this->assertSame(0, DB::connection('sqlite')->table('failed_jobs')->count());
        foreach ([$this->alpha, $this->beta] as $library) {
            $this->libraries()->use($library);
            $item = Item::query()->sole();
            $this->assertSame("https://example.com/{$library->key}", $item->url);
            $this->assertSame('fetched', $item->fetch_status->value);
        }
    }

    public function test_a_passkey_of_one_library_never_signs_in_to_another(): void
    {
        config(PasskeySite::config('http://localhost'));
        $device = new FakeAuthenticator();
        $handles = [];

        foreach ([$this->alpha, $this->beta] as $library) {
            $this->libraries()->use($library);
            $handles[] = User::factory()->create()->getPasskeyUserHandle();
        }

        $this->assertNotSame($handles[0], $handles[1]);

        $this->libraries()->use($this->alpha);
        $user = User::query()->sole();
        $options = $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->getJson(route('passkey.registration-options'))->json('options');
        $this->postJson(route('passkey.store'), ['name' => 'Laptop', 'credential' => $device->create($options)])->assertOk();
        $this->app['auth']->guard('web')->logout();

        $this->libraries()->use($this->beta);
        $options = $this->getJson(route('passkey.login-options'))->json('options');
        $this->postJson(route('passkey.login'), ['credential' => $device->get($options)])->assertStatus(422);
        $this->assertGuest();

        $this->libraries()->use($this->alpha);
        $options = $this->getJson(route('passkey.login-options'))->json('options');
        $this->postJson(route('passkey.login'), ['credential' => $device->get($options)])->assertOk();
        $this->assertAuthenticated();
    }

    /**
     * @since 0.22.0
     */
    public function test_a_library_with_its_own_address_has_its_own_passkey_domain(): void
    {
        $this->libraries()->use(new Library('gamma', $this->alpha->database, $this->alpha->storage, ['app.url' => 'https://gamma.example.com']));
        $this->assertSame('gamma.example.com', config('passkeys.relying_party_id'));
        $this->libraries()->use(null);
        $this->assertSame(parse_url((string) config('app.url'), PHP_URL_HOST), config('passkeys.relying_party_id'));
    }

    /**
     * @since 0.22.0
     */
    public function test_pdf_text_is_read_in_the_library_that_saved_the_file(): void
    {
        config(['docket.pdf.pdftotext' => '/usr/bin/pdftotext']);
        Process::fake(function (PendingProcess $process) {
            $command = (array) $process->command;
            file_put_contents((string) end($command), 'Beta words');

            return Process::result();
        });
        $this->libraries()->use($this->beta);
        $item = Item::factory()->create(['url' => 'https://pdf.invalid/a', 'normalized_url' => 'https://pdf.invalid/a', 'content_html' => null, 'content_text' => null]);
        app(Pdfs::class)->store($item, '%PDF-1.4 beta');
        ExtractPdfText::dispatch($item);
        $this->libraries()->use(null);

        Artisan::call('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);

        $this->assertSame(0, DB::connection('sqlite')->table('failed_jobs')->count());
        $this->libraries()->use($this->beta);
        $this->assertSame('Beta words', $item->refresh()->content_text);
        $this->libraries()->use($this->alpha);
        $this->assertSame(0, Item::query()->count());
    }

    /**
     * @since 0.22.0
     */
    public function test_a_job_for_a_missing_library_is_dropped(): void
    {
        $this->libraries()->use($this->beta);
        app(ItemSaver::class)->save('https://example.com/beta');
        unset($this->resolver->libraries['beta']);
        $this->libraries()->use(null);

        Artisan::call('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);

        $this->assertSame(0, DB::table('jobs')->count());
        Http::assertNothingSent();
    }

    public function test_resetting_one_library_leaves_the_shared_queue(): void
    {
        app(ItemSaver::class)->save('https://example.com/alpha');
        $this->assertSame(1, DB::connection('sqlite')->table('jobs')->count());
        $written = [];
        Event::listen(KeyWritten::class, function (KeyWritten $event) use (&$written): void {
            $written[] = $event->key;
        });

        foreach (['resetContent', 'resetInstallation'] as $reset) {
            app(InstallationResetter::class)->{$reset}();

            $this->assertSame(0, Item::query()->count());
            $this->assertSame(1, DB::connection('sqlite')->table('jobs')->count(), "{$reset} cleared the shared queue.");
        }

        $this->assertNotContains('illuminate:queue:restart', $written);
    }

    public function test_a_fetch_held_back_by_the_limit_is_requeued_for_its_library(): void
    {
        $this->libraries()->use(null);
        $limited = new Library('alpha', $this->alpha->database, $this->alpha->storage, [], new UsageLimits(concurrentFetches: 1));
        $this->libraries()->use($limited);
        $item = Item::factory()->create();
        $held = Cache::lock('docket:fetch-slot:0', 60);
        $this->assertTrue($held->get());
        $before = DB::connection('sqlite')->table('jobs')->count();

        $job = new FetchItemContent($item);
        $job->middleware()[1]->handle($job, fn () => $this->fail('The fetch ran over the limit.'));
        $held->release();

        $this->libraries()->use(null);
        $queued = DB::connection('sqlite')->table('jobs')->orderByDesc('id')->first();
        $this->assertSame($before + 1, DB::connection('sqlite')->table('jobs')->count());
        $this->assertSame('alpha', json_decode($queued->payload, true)[Libraries::PAYLOAD_KEY]);
        $this->assertEqualsWithDelta(time() + 30, $queued->available_at, 5);
    }

    public function test_binding_a_resolver_turns_hosted_mode_on(): void
    {
        $this->assertTrue((bool) config('docket.hosted'));
        $this->libraries()->use($this->alpha);
        $this->actingAs(User::factory()->create());
        $token = str_repeat('a', 40);

        foreach (['failed-jobs', 'retry-failed', 'queue-restart'] as $tool) {
            $this->post("/tools/{$tool}")->assertNotFound();
        }
        $this->get('/install')->assertNotFound();
        $this->get("/api/cron/{$token}")->assertNotFound();
        $this->get('/status')->assertNotFound();
    }

    public function test_file_cache_and_sessions_follow_the_library(): void
    {
        $this->libraries()->use($this->beta);

        $this->assertSame($this->beta->storage.'/cache', config('cache.stores.file.path'));
        $this->assertSame($this->beta->storage.'/cache', config('cache.stores.file.lock_path'));
        $this->assertSame($this->beta->storage.'/sessions', config('session.files'));
        $this->assertDirectoryExists($this->beta->storage.'/sessions');

        $this->libraries()->use(null);
        $this->assertSame(storage_path('framework/cache/data'), config('cache.stores.file.path'));
        $this->assertSame(storage_path('framework/sessions'), config('session.files'));
    }

    public function test_a_cookie_session_driver_is_refused(): void
    {
        $this->libraries()->use(null);
        config(['session.driver' => 'cookie']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('cookie');
        $this->libraries()->use($this->alpha);
    }

    public function test_a_cache_driver_that_cannot_be_isolated_is_refused(): void
    {
        $this->libraries()->use(null);
        config(['cache.default' => 'octane', 'cache.stores.octane' => ['driver' => 'octane']]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('octane');
        $this->libraries()->use($this->alpha);
    }

    public function test_the_array_cache_driver_is_allowed_under_tests(): void
    {
        $this->libraries()->use(null);
        config(['cache.default' => 'array']);

        $this->libraries()->use($this->alpha);

        $this->assertSame($this->alpha->key, $this->libraries()->current()?->key);
    }

    public function test_each_library_has_its_own_usage_limits(): void
    {
        $small = new Library('small', $this->beta->database, $this->beta->storage, [], new UsageLimits(items: 1));
        $large = new Library('large', $this->alpha->database, $this->alpha->storage, [], new UsageLimits(items: 5));
        $usage = app(Usage::class);

        $this->libraries()->use($small);
        $this->assertSame(1, $usage->limits()->items);
        $this->libraries()->use($large);
        $this->assertSame(5, $usage->limits()->items);
        $this->libraries()->use($this->alpha);
        $this->assertNull($usage->limits()->items);

        app()->instance(UsageLimits::class, new UsageLimits(items: 9));
        $this->assertSame(9, $usage->limits()->items);
        $this->libraries()->use($small);
        $this->assertSame(1, $usage->limits()->items);
    }

    private function library(string $key): Library
    {
        // Runs before the application exists, so no facades.
        mkdir($this->root.'/'.$key, 0777, true);
        touch($this->root.'/'.$key.'/database.sqlite');

        return new Library($key, $this->root.'/'.$key.'/database.sqlite', $this->root.'/'.$key);
    }

    private function libraries(): Libraries
    {
        return app(Libraries::class);
    }

    /**
     * @since 0.22.0
     */
    public function test_rate_limits_are_not_shared_between_libraries(): void
    {
        config(['cache.default' => 'file']);
        $this->libraries()->use(null);
        $this->libraries()->use($this->alpha);
        Queue::fake();
        $this->actingAs(User::factory()->create());

        RateLimiter::hit('docket:ai-day', 86400);
        foreach (range(1, 3) as $attempt) {
            $this->post(route('sync.now'))->assertRedirect();
        }
        $this->post(route('sync.now'))->assertTooManyRequests();

        $this->libraries()->use($this->beta);
        $this->actingAs(User::factory()->create());
        $this->assertSame(0, RateLimiter::attempts('docket:ai-day'));
        $this->post(route('sync.now'))->assertRedirect();
        $this->assertNotNull(RateLimiter::limiter('api'));

        $this->libraries()->use($this->alpha);
        $this->assertSame(1, RateLimiter::attempts('docket:ai-day'));
    }
}
