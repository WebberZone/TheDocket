<?php

namespace App\Providers;

use App\Services\BackupSettings;
use App\Services\Fetching\HostResolver;
use App\Services\GdWebpEncoder;
use App\Services\MailSettings;
use App\Services\WebpEncoder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One resolver per process; tests swap it for a fixed host map.
        $this->app->singleton(HostResolver::class);
        $this->app->bind(WebpEncoder::class, GdWebpEncoder::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $installedMarker = rtrim((string) config('docket.install.state_path'), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'installed';
        if (is_file($installedMarker) && Schema::hasTable('settings')) {
            app(BackupSettings::class)->apply();
            app(MailSettings::class)->apply();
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
