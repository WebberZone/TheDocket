<?php

namespace App\Support;

use App\Services\Addons\AddonFiles;
use App\Services\Addons\AddonLoader;
use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;

class AddonApplication extends Application
{
    private static bool $buildingCache = false;

    private ?string $loadingAddon = null;

    /** @var resource|null */
    private $addonLock = null;

    public function registerConfiguredProviders()
    {
        parent::registerConfiguredProviders();

        if (self::$buildingCache) {
            return;
        }

        if (is_dir($this->basePath('addons'))) {
            $files = $this->make(AddonFiles::class);
            $this->addonLock = $files->lock(LOCK_SH);
            if ($files->hasPendingUpdate()) {
                // Keep the boot verdict and rollback under the same exclusive lock.
                fclose($this->addonLock);
                $this->addonLock = $files->lock(LOCK_EX);
            }
        }

        $this->make(AddonLoader::class)->register($this);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutFolderAddons(callable $callback): mixed
    {
        self::$buildingCache = true;
        try {
            return $callback();
        } finally {
            self::$buildingCache = false;
        }
    }

    public function boot()
    {
        $completed = false;
        try {
            parent::boot();
            $completed = true;
        } finally {
            $this->finishAddonStartup($completed && ! $this->runningInConsole());
        }
    }

    public function finishAddonStartup(bool $acceptSuccess): void
    {
        try {
            $this->make(AddonLoader::class)->settlePending($acceptSuccess);
        } finally {
            if (is_resource($this->addonLock)) {
                fclose($this->addonLock);
                $this->addonLock = null;
            }
        }
    }

    public function routesAreCached()
    {
        return ! is_dir($this->basePath('addons')) && parent::routesAreCached();
    }

    protected function bootProvider(ServiceProvider $provider)
    {
        $loader = $this->make(AddonLoader::class);
        $id = $loader->owner($provider::class);
        if ($id === null) {
            parent::bootProvider($provider);

            return;
        }

        $this->duringAddon($id, fn () => parent::bootProvider($provider));
    }

    public function booting($callback)
    {
        parent::booting($this->guardBootCallback($callback));
    }

    public function booted($callback)
    {
        parent::booted($this->guardBootCallback($callback));
    }

    private function guardBootCallback(callable $callback): callable
    {
        $id = $this->loadingAddon;

        return $id === null ? $callback : fn ($app) => $this->duringAddon($id, fn () => $callback($app));
    }

    public function guardAddonHook(callable $callback, bool $filter): callable
    {
        $id = $this->loadingAddon;

        return $id === null ? $callback : fn (...$args) => $this->make(AddonLoader::class)->callHook($id, $callback, $filter, $args);
    }

    public function duringAddon(string $id, callable $callback): void
    {
        $previous = $this->loadingAddon;
        $this->loadingAddon = $id;

        try {
            $this->make(AddonLoader::class)->run($this, $id, $callback);
        } finally {
            $this->loadingAddon = $previous;
        }
    }
}
