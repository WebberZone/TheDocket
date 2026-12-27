<?php

namespace App\Services\Addons;

use App\Services\GitHubReleaseUpdater;
use App\Services\Installer;
use App\Support\Docket;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

final class AddonManager
{
    public function __construct(
        private readonly AddonFiles $addons,
        private readonly AddonArchive $archives,
        private readonly AddonUpdates $updates,
        private readonly Filesystem $files,
        private readonly Installer $installer,
    ) {}

    public function install(string $zip): bool
    {
        return $this->change(function () use ($zip): bool {
            $work = $this->stage();
            try {
                $manifest = $this->archives->extract($zip, $work);
                $target = $this->addons->root().'/'.$manifest->id;
                if (file_exists($target) || is_link($target) || isset($this->addons->installed()[$manifest->id])) {
                    throw new RuntimeException('An add-on with this ID is already installed.');
                }
                $this->requireCompatible($manifest);
                $enabled = ! $this->addons->disabled() && $this->probe($manifest, $work.'/'.$manifest->id);
                $this->addons->save($manifest->id, [
                    'enabled' => $enabled,
                    'automatic' => false,
                    'failed_version' => null,
                    'error' => $enabled || $this->addons->disabled() ? null : 'The add-on could not load and was turned off.',
                ]);
                $this->addons->publish(fn () => $this->move($work.'/'.$manifest->id, $target));

                return $enabled;
            } finally {
                $this->files->deleteDirectory($work);
            }
        });
    }

    public function update(string $id, string $version, bool $automatic = false): void
    {
        $this->change(function () use ($id, $version, $automatic): void {
            $path = $this->path($id);
            $state = $this->addons->state($id);
            if ($automatic && (! ($state['automatic'] ?? false) || ! ($state['enabled'] ?? true) || $this->addons->disabled())) {
                return;
            }
            if ($this->addons->disabled()) {
                throw new RuntimeException('Resume folder add-ons before installing an update.');
            }

            if ($automatic && ($state['failed_version'] ?? null) === $version) {
                return;
            }

            $current = Manifest::read($path, $id);
            $update = $this->updates->refresh($current);
            if ($update === null || $update->version !== $version) {
                throw new RuntimeException('Check for add-on updates again before installing this version.');
            }

            $target = $this->addons->root().'/'.$id;
            $previous = $this->addons->previous($id);
            if ($path === $target && is_dir($previous)) {
                throw new RuntimeException('Open Docket with the add-on enabled to finish its previous update.');
            }

            $work = $this->stage();
            try {
                $zip = $work.'/download.zip';
                $this->updates->download($update, $zip);
                $candidate = $this->archives->extract($zip, $work);
                $this->requireCompatible($candidate);
                if ($candidate->id !== $id || $candidate->version !== $update->version) {
                    throw new RuntimeException('The add-on ZIP does not match the update document.');
                }

                if (! $this->probe($candidate, $work.'/'.$id)) {
                    $message = 'The add-on update could not load. The previous version was kept.';
                    $this->addons->save($id, ['error' => $message, 'failed_version' => $version]);
                    throw new RuntimeException($message);
                }

                $this->addons->save($id, ['error' => null, 'failed_version' => null]);
                $this->addons->publish(function () use ($id, $path, $work, $target, $previous): void {
                    if ($path === $target) {
                        $this->move($target, $previous);
                    }
                    try {
                        $this->move($work.'/'.$id, $target);
                    } catch (Throwable $exception) {
                        $this->move($previous, $target);
                        throw $exception;
                    }
                    if (function_exists('opcache_reset')) {
                        opcache_reset();
                    }
                });
            } finally {
                $this->files->deleteDirectory($work);
            }
        });
    }

    public function setEnabled(string $id, bool $enabled): void
    {
        $this->change(function () use ($id, $enabled): void {
            $path = $this->path($id);
            if ($enabled) {
                if ($this->addons->disabled()) {
                    throw new RuntimeException('Resume folder add-ons before turning one on.');
                }
                $manifest = Manifest::read($path, $id);
                $this->requireCompatible($manifest);
                if (! $this->probe($manifest, $path)) {
                    $this->addons->save($id, ['enabled' => false, 'error' => 'The add-on could not load and was turned off.']);
                    throw new RuntimeException('The add-on could not load and was turned off.');
                }
            }

            $this->addons->save($id, ['enabled' => $enabled, 'error' => null]);
        });
    }

    public function setAutomatic(string $id, bool $automatic): void
    {
        $this->change(function () use ($id, $automatic): void {
            Manifest::read($this->path($id), $id);
            $this->addons->save($id, ['automatic' => $automatic]);
        });
    }

    public function delete(string $id): void
    {
        $this->change(function () use ($id): void {
            $path = $this->path($id);
            $this->addons->publish(function () use ($id, $path): void {
                $work = $this->addons->work();
                $discard = $work.'/delete-'.bin2hex(random_bytes(12));
                $previous = $this->addons->previous($id);
                if ($path !== $previous) {
                    $this->files->deleteDirectory($previous);
                }
                $this->move($path, $discard);
                $this->files->deleteDirectory($discard);
            });
            $this->addons->forget($id);
        });
    }

    public function assertDocketCompatible(string $version, ?string $root = null): void
    {
        if ($this->addons->disabled()) {
            return;
        }

        foreach ($this->addons->installed($root) as $id => $path) {
            if (($this->addons->state($id)['enabled'] ?? true) && ! Manifest::read($path, $id)->requires->allows($version)) {
                throw new RuntimeException("Turn off the {$id} add-on before updating to Docket {$version}. It does not support this version of Docket or PHP.");
            }
        }
    }

    private function path(string $id): string
    {
        return $this->addons->installed()[$id] ?? throw new RuntimeException('The add-on is no longer installed.');
    }

    private function stage(): string
    {
        $stage = $this->addons->work().'/stage-'.bin2hex(random_bytes(12));
        $this->files->makeDirectory($stage, 0700);

        return $stage;
    }

    private function move(string $source, string $target): void
    {
        if (is_link($target) || file_exists($target) || ! @rename($source, $target)) {
            throw new RuntimeException('Docket could not move the add-on files. Check the add-ons directory permissions.');
        }
    }

    private function requireCompatible(Manifest $manifest): void
    {
        if (! $manifest->requires->allows(Docket::VERSION)) {
            throw new RuntimeException('The add-on is incompatible with this version of Docket or PHP.');
        }
    }

    private function probe(Manifest $manifest, string $path): bool
    {
        $token = bin2hex(random_bytes(16));
        try {
            $process = new Process([
                $this->installer->cliPhp(), '-d', 'opcache.enable_cli=0', base_path('artisan'),
                'docket:addons:probe', $path, $manifest->id, $token,
            ], base_path(), timeout: 30);

            $process->run();
            if ($process->isSuccessful() && str_contains($process->getOutput(), 'Docket add-on loaded '.$token)) {
                return true;
            }

            Log::warning('Docket add-on boot check failed.', ['addon' => $manifest->id, 'exit_code' => $process->getExitCode()]);
        } catch (Throwable $exception) {
            Log::warning('Docket could not start the add-on boot check.', ['addon' => $manifest->id, 'exception' => $exception]);
        }

        return false;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $operation
     * @return T
     */
    private function change(callable $operation): mixed
    {
        if (config('docket.hosted')) {
            throw new RuntimeException('Only the server operator can manage hosted add-ons.');
        }

        $lock = Cache::lock(GitHubReleaseUpdater::LOCK_KEY, 900);
        if (! $lock->get()) {
            throw new RuntimeException('Another Docket or add-on update is already running.');
        }

        try {
            if (app()->isDownForMaintenance()) {
                throw new RuntimeException('Wait for Docket maintenance to finish before changing add-ons.');
            }

            return $operation();
        } finally {
            $lock->release();
        }
    }
}
