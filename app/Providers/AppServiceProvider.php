<?php

namespace App\Providers;

use App\Console\DocketConfigCacheCommand;
use App\Console\DocketRouteCacheCommand;
use App\Enums\Permission;
use App\Http\Middleware\RequirePassword;
use App\Models\User;
use App\Services\BackupSettings;
use App\Services\Export\ExportBuilder;
use App\Services\Export\Exports;
use App\Services\Export\ZipExport;
use App\Services\Fetching\HostResolver;
use App\Services\GdWebpEncoder;
use App\Services\Libraries;
use App\Services\MailSettings;
use App\Services\Permissions;
use App\Services\Settings;
use App\Services\WebpEncoder;
use App\Support\Branding;
use App\Support\BrandTranslator;
use App\Support\PasskeySite;
use App\Support\UsageLimits;
use Illuminate\Cache\MemoizedStore;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Foundation\Console\ConfigCacheCommand;
use Illuminate\Foundation\Console\RouteCacheCommand;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Bridge\Resend\Transport\ResendTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->extend(ConfigCacheCommand::class, fn ($command, $app) => new DocketConfigCacheCommand($app['files']));
        $this->app->extend(RouteCacheCommand::class, fn ($command, $app) => new DocketRouteCacheCommand($app['files']));
        $this->app->when(Exports::class)->needs(ZipExport::class)->give(ExportBuilder::class);

        $this->app->extend('translator', function (Translator $translator, $app): BrandTranslator {
            $branded = new BrandTranslator($translator->getLoader(), $translator->getLocale());
            $branded->setFallback($translator->getFallback());

            return $branded;
        });

        // One resolver per process; tests swap it for a fixed host map.
        $this->app->singleton(HostResolver::class);
        $this->app->singleton(Libraries::class);
        $this->app->scoped(Settings::MEMO, function () {
            $cache = Cache::store();

            return $cache instanceof Repository
                ? Cache::repository(new MemoizedStore(Cache::getDefaultDriver(), $cache), ['events' => false])
                : $cache;
        });
        // Unlimited unless a hosted add-on has bound its own or gives each library its own.
        $this->app->bindIf(UsageLimits::class, fn () => new UsageLimits());
        $this->app->bind(WebpEncoder::class, GdWebpEncoder::class);

        // As the framework binds its own RequirePassword, so the
        // auth.password_timeout setting applies to Docket's subclass too.
        $this->app->bind(RequirePassword::class, fn ($app) => new RequirePassword(
            $app[ResponseFactory::class],
            $app[UrlGenerator::class],
            $app['config']->get('auth.password_timeout'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Add-on permission names work through the Gate too: can() and @can.
        Gate::before(function (User $user, string $ability): ?bool {
            if (app(Permissions::class)->allows($ability, $user)) {
                return true;
            }

            return Permission::tryFrom($ability) === null ? null : false;
        });
        Event::listen(JobProcessing::class, fn () => app(Permissions::class)->jobStarted());
        Event::listen(JobAttempted::class, fn () => app(Permissions::class)->jobEnded());

        Mail::extend('docket-brevo', fn (array $config) => (new BrevoTransportFactory(null, HttpClient::create(['max_redirects' => 0, 'timeout' => 30])))
            ->create(new Dsn('brevo+api', 'default', (string) $config['key'])));
        Mail::extend('docket-resend', fn (array $config) => (new ResendTransportFactory(null, HttpClient::create(['max_redirects' => 0, 'timeout' => 30])))
            ->create(new Dsn('resend+api', 'default', (string) $config['key'])));

        // Before the saved mail settings below, so a sender name set there still wins.
        $this->app->booted(fn () => Branding::apply());

        // Passkeys are bound to the configured address, never to a request header.
        config(PasskeySite::config((string) config('app.url')));

        $installedMarker = rtrim((string) config('docket.install.state_path'), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'installed';
        // Hosted: mail and backups belong to the server, whatever a library's settings table holds.
        if (! config('docket.hosted') && is_file($installedMarker) && Schema::hasTable('settings')) {
            app(BackupSettings::class)->apply();
            // Once every package has booted, so an add-on's mail provider is registered.
            $this->app->booted(fn () => app(MailSettings::class)->apply());
        }

        // Production deployments are HTTPS-only (the PWA install and the
        // share target require it); forcing the scheme keeps every
        // generated URL (redirects, pagination, asset links) on HTTPS even
        // if a proxy hop speaks plain HTTP.
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        RateLimiter::for('api', function (Request $request): Limit {
            return Limit::perMinute(60)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        Event::listen(BackupWasSuccessful::class, function (): void {
            DB::table('settings')->updateOrInsert(
                ['key' => 'system.backup.last_success'],
                ['value' => now()->toIso8601String(), 'updated_at' => now(), 'created_at' => now()],
            );
            DB::table('settings')->where('key', 'system.backup.last_failure')->delete();
        });

        Event::listen(BackupHasFailed::class, function (): void {
            DB::table('settings')->updateOrInsert(
                ['key' => 'system.backup.last_failure'],
                ['value' => now()->toIso8601String(), 'updated_at' => now(), 'created_at' => now()],
            );
        });
    }
}
