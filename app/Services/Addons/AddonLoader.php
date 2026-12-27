<?php

namespace App\Services\Addons;

use App\Services\Hooks;
use App\Support\AddonApplication;
use App\Support\Docket;
use Composer\Autoload\ClassLoader;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use ReflectionClass;
use RuntimeException;
use Throwable;
use WeakReference;

#[Singleton]
final class AddonLoader
{
    /** @var array<string, string> */
    private array $providers = [];

    /** @var array<string, true> */
    private array $failed = [];

    /** @var array<string, ClassLoader> */
    private array $autoloaders = [];

    /** @var array<string, true> */
    private array $pendingUpdates = [];

    private ?string $probe = null;

    private bool $probeLoaded = false;

    private ?string $inProgress = null;

    private bool $shutdownRegistered = false;

    public function __construct(private readonly AddonFiles $files) {}

    public function register(AddonApplication $app): void
    {
        if ($this->files->disabled() || $this->recoveryCommand()) {
            return;
        }

        $installed = $this->files->installed();
        $probing = PHP_SAPI === 'cli' && ($_SERVER['argv'][1] ?? null) === 'docket:addons:probe';
        if ($probing) {
            $directory = $_SERVER['argv'][2] ?? '';
            $this->probe = $_SERVER['argv'][3] ?? '';
            $installed[$this->probe] = $directory;
        }

        foreach ($installed as $id => $path) {
            if ($id !== $this->probe && ($this->files->state($id)['enabled'] ?? true) === false) {
                continue;
            }

            if (! $probing && $path !== $this->files->previous($id) && is_dir($this->files->previous($id))) {
                $this->pendingUpdates[$id] = true;
            }

            $app->duringAddon($id, function () use ($app, $id, $path): void {
                $manifest = Manifest::read($path, $id);
                if (! $manifest->requires->allows(Docket::VERSION)) {
                    throw new RuntimeException('This add-on is incompatible with the installed Docket or PHP version.');
                }

                $provider = strtolower($manifest->provider);
                if (isset($this->providers[$provider])) {
                    throw new RuntimeException('Another add-on already uses the same provider.');
                }

                $registered = array_merge(array_keys($app->getLoadedProviders()), array_values($app->getDeferredServices()));
                if (! in_array($provider, array_map('strtolower', $registered), true)) {
                    $src = realpath($path.'/src');
                    if ($src === false || ! str_starts_with($src, realpath($path).DIRECTORY_SEPARATOR)) {
                        throw new RuntimeException('The add-on is missing its src directory.');
                    }
                    $loader = $this->autoloaders[$id] = new ClassLoader();
                    $loader->addPsr4($manifest->namespace, $src);
                    $loader->register();

                    if (! is_subclass_of($manifest->provider, ServiceProvider::class)
                        || ! str_starts_with((string) (new ReflectionClass($manifest->provider))->getFileName(), $src.DIRECTORY_SEPARATOR)) {
                        throw new RuntimeException('The add-on provider must be a Laravel service provider in src/.');
                    }

                    $app->register($manifest->provider);
                    $this->providers[$provider] = $id;
                }

                if ($id === $this->probe) {
                    $this->probeLoaded = true;
                }
            });
        }
    }

    public function owner(string $provider): ?string
    {
        return $this->providers[strtolower($provider)] ?? null;
    }

    public function probeSucceeded(): bool
    {
        return $this->probeLoaded && $this->failed === [];
    }

    public function run(AddonApplication $app, string $id, callable $callback): void
    {
        if (isset($this->failed[$id])) {
            return;
        }

        if (! $this->shutdownRegistered) {
            $this->shutdownRegistered = true;
            $reference = WeakReference::create($app);
            register_shutdown_function(function () use ($reference): void {
                if ($this->inProgress !== null) {
                    $this->disable($this->inProgress, 'The add-on stopped PHP while loading.');
                    $reference->get()?->finishAddonStartup(false);
                }
            });
        }

        $hooks = $app->make(Hooks::class);
        $restoreHooks = $hooks->checkpoint();
        $router = $app['router'];
        $routes = clone $router->getRoutes();
        $config = $app['config']->all();
        $previous = $this->inProgress;
        $this->inProgress = $id;

        try {
            $callback();
        } catch (Throwable $exception) {
            $restoreHooks();
            if ($routes instanceof RouteCollection) {
                $router->setRoutes($routes);
            }
            $app['config']->set($config);
            $this->disable($id, 'The add-on could not load and was turned off.');
            Log::warning('Docket add-on failed to load.', ['addon' => $id, 'exception' => $exception]);
        } finally {
            $this->inProgress = $previous;
        }
    }

    /** @param list<mixed> $args */
    public function callHook(string $id, callable $callback, bool $filter, array $args): mixed
    {
        if (! isset($this->failed[$id])) {
            $previous = $this->inProgress;
            $this->inProgress = $id;
            try {
                return $callback(...$args);
            } catch (Throwable $exception) {
                $this->disable($id, 'An add-on hook failed and the add-on was turned off.');
                Log::warning('Docket add-on hook failed.', ['addon' => $id, 'exception' => $exception]);
            } finally {
                $this->inProgress = $previous;
            }
        }

        return $filter ? ($args[0] ?? null) : null;
    }

    private function disable(string $id, string $error): void
    {
        $this->failed[$id] = true;
        if (isset($this->autoloaders[$id])) {
            $this->autoloaders[$id]->unregister();
        }
        if ($this->probe === null && ! isset($this->pendingUpdates[$id])) {
            $this->recordDisabled($id, $error);
        }
    }

    public function settlePending(bool $acceptSuccess): void
    {
        foreach (array_keys($this->pendingUpdates) as $id) {
            $accept = ! isset($this->failed[$id]);
            if ($accept && ! $acceptSuccess) {
                continue;
            }
            unset($this->pendingUpdates[$id]);

            try {
                $this->files->settleUpdate($id, $accept);
            } catch (Throwable $exception) {
                Log::error('Docket could not finish the add-on file swap.', ['addon' => $id, 'exception' => $exception]);
                if (! $accept) {
                    $this->recordDisabled($id, 'The add-on was turned off because Docket could not restore the previous version.');
                }
            }
        }
    }

    private function recordDisabled(string $id, string $error): void
    {
        try {
            $this->files->save($id, ['enabled' => false, 'error' => $error]);
        } catch (Throwable $exception) {
            Log::error('Docket could not record a disabled add-on.', ['addon' => $id, 'exception' => $exception]);
        }
    }

    private function recoveryCommand(): bool
    {
        return PHP_SAPI === 'cli' && in_array($_SERVER['argv'][1] ?? null, ['docket:addons:disable', 'docket:addons:resume'], true);
    }
}
