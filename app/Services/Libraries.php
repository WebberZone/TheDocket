<?php

namespace App\Services;

use App\Contracts\LibraryResolver;
use App\Support\Library;
use App\Support\PasskeySite;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use ReflectionProperty;
use RuntimeException;

/**
 * Points the running process at one library's database, files and cache.
 *
 * The library's database is a connection of its own, so the .env connection
 * stays open and holds the one queue every library shares.
 *
 * @since 0.22.0
 */
class Libraries
{
    /** Name of the database connection for the active library. */
    public const CONNECTION = 'docket_library';

    /** Queue payload key naming the library a job belongs to. */
    public const PAYLOAD_KEY = 'docketLibrary';

    private ?Library $current = null;

    /** @var array<string, mixed> Config values the active library replaced. */
    private array $replaced = [];

    /**
     * @since 0.22.0
     */
    public function __construct(private readonly Application $app) {}

    /**
     * The active library, or null when running on the .env configuration.
     *
     * @since 0.22.0
     */
    public function current(): ?Library
    {
        return $this->current;
    }

    /**
     * Start using the bound resolver, and with it hosted mode. Only called
     * when one is bound.
     *
     * @since 0.22.0
     */
    public function boot(): void
    {
        // Several libraries on one server: the server screens must never be reachable.
        config(['docket.hosted' => true]);

        if (config('queue.connections.database.connection') === null) {
            config(['queue.connections.database.connection' => config('database.default')]);
        }

        Queue::createPayloadUsing(fn (): array => $this->current === null ? [] : [self::PAYLOAD_KEY => $this->current->key]);

        // The worker reads the shared queue, and its restart signal, from the .env database.
        Event::listen(Looping::class, function (): void {
            $this->use(null);
        });
        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            $this->enter($event->job);
        });

        $this->use($this->app->make(LibraryResolver::class)->current());
    }

    /**
     * Switch to a library, or back to the .env configuration with null.
     *
     * @since 0.22.0
     */
    public function use(?Library $library): void
    {
        if ($library?->key === $this->current?->key) {
            return;
        }

        if ($library !== null) {
            $this->assertIsolatable();
        }

        config($this->replaced);
        $this->replaced = [];
        DB::purge(self::CONNECTION);
        $this->current = $library;

        if ($library !== null) {
            $this->apply($library);
        }

        // Drop anything built from the previous configuration.
        Storage::forgetDisk(array_keys((array) config('filesystems.disks')));
        Cache::forgetDriver(array_keys((array) config('cache.stores')));
        $this->app->forgetInstance('cache.store');
        $this->app->forgetInstance(Settings::MEMO);
        Facade::clearResolvedInstance('cache.store');
        $this->repointRateLimiter();

        if ($this->app->resolved('session')) {
            $this->app->make('session')->forgetDrivers();
        }
    }

    /**
     * The rate limiter, and the throttle middleware with it, keeps the store
     * it was built with. It is repointed, not rebuilt, so the limiters named
     * with RateLimiter::for() stay registered.
     */
    private function repointRateLimiter(): void
    {
        if (! $this->app->resolved(RateLimiter::class)) {
            return;
        }

        $store = $this->app->make('cache')->driver(config('cache.limiter'));
        (new ReflectionProperty(RateLimiter::class, 'cache'))->setValue($this->app->make(RateLimiter::class), $store);
    }

    /**
     * Refuse drivers that would share state between libraries.
     *
     * @since 0.22.0
     *
     * @throws RuntimeException
     */
    private function assertIsolatable(): void
    {
        if (config('session.driver') === 'cookie') {
            throw new RuntimeException('The "cookie" session driver cannot be used with a library resolver; use "database", "file" or "redis" so a session never crosses libraries.');
        }

        $store = (string) config('cache.default');
        $driver = (string) config("cache.stores.{$store}.driver");
        $allowed = ['database', 'redis', 'memcached', 'file'];

        if ($this->app->runningUnitTests()) {
            $allowed[] = 'array';
        }

        if (! in_array($driver, $allowed, true)) {
            throw new RuntimeException("The \"{$driver}\" cache driver cannot be used with a library resolver; use one of: database, redis, memcached, file.");
        }
    }

    private function apply(Library $library): void
    {
        $base = (array) config('database.connections.'.config('database.default'));

        $overrides = array_merge([
            'database.connections.'.self::CONNECTION => ['url' => null, 'database' => $library->database] + $base,
            'database.default' => self::CONNECTION,
            'filesystems.disks.local.root' => $library->storage.'/private',
            'docket.install.state_path' => $library->storage.'/install',
            'cache.prefix' => config('cache.prefix').$library->key.'-',
            'cache.stores.file.path' => $library->storage.'/cache',
            'cache.stores.file.lock_path' => $library->storage.'/cache',
            'session.files' => $library->storage.'/sessions',
        ], isset($library->config['app.url']) ? PasskeySite::config((string) $library->config['app.url']) : [], $library->config);

        File::ensureDirectoryExists($library->storage.'/sessions');

        foreach ($overrides as $key => $value) {
            $this->replaced[$key] = config($key);
            config([$key => $value]);
        }
    }

    private function enter(Job $job): void
    {
        $key = $job->payload()[self::PAYLOAD_KEY] ?? null;

        if ($key === null || $key === $this->current?->key) {
            if ($key === null) {
                $this->use(null);
            }

            return;
        }

        $library = $this->app->make(LibraryResolver::class)->find((string) $key);

        if ($library === null) {
            // Never run it against another database.
            Log::warning('Dropped a queued job for a library that no longer exists.', ['library' => $key]);
            $job->delete();
            $this->use(null);

            return;
        }

        $this->use($library);
    }
}
