<?php

namespace App\Services\Addons;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;

final class AddonFiles
{
    public function __construct(private readonly Filesystem $files) {}

    public function root(): string
    {
        return base_path('addons');
    }

    public function statePath(): string
    {
        return storage_path('app/addon-state');
    }

    /** @return array<string, string> */
    public function installed(?string $root = null): array
    {
        $root ??= $this->root();
        $addons = [];
        foreach (glob($root.'/*', GLOB_ONLYDIR) ?: [] as $path) {
            $id = basename($path);
            if (Manifest::validId($id) && ! is_link($path) && ! is_link($root)) {
                $addons[$id] = $path;
            }
        }
        foreach (glob($root.'/.work/*.previous', GLOB_ONLYDIR) ?: [] as $path) {
            $id = basename($path, '.previous');
            if (Manifest::validId($id) && ! is_link($path) && ! is_link($root) && ! is_link($root.'/.work')) {
                $addons[$id] ??= $path;
            }
        }

        return $addons;
    }

    /** @return array{enabled?: bool, automatic?: bool, error?: string, failed_version?: string} */
    public function state(string $id): array
    {
        $path = $this->statePath().'/'.$id.'.json';
        $state = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;

        return is_array($state) ? $state : [];
    }

    public function allowsAutomaticUpdate(string $id, string $version): bool
    {
        $state = $this->state($id);

        return ($state['automatic'] ?? false)
            && ($state['enabled'] ?? true)
            && ($state['failed_version'] ?? null) !== $version
            && ! $this->disabled();
    }

    /** @param array{enabled?: bool, automatic?: bool, error?: string|null, failed_version?: string|null} $changes */
    public function save(string $id, array $changes): void
    {
        $this->files->ensureDirectoryExists($this->statePath(), 0700);
        $this->files->replace($this->statePath().'/'.$id.'.json', json_encode($changes + $this->state($id), JSON_THROW_ON_ERROR), 0600);
    }

    public function forget(string $id): void
    {
        $this->files->delete($this->statePath().'/'.$id.'.json');
    }

    public function disabled(): bool
    {
        return (bool) config('docket.addons_disabled') || is_file($this->statePath().'/disabled');
    }

    public function disableAll(): void
    {
        $this->files->ensureDirectoryExists($this->statePath(), 0700);
        $this->files->replace($this->statePath().'/disabled', '', 0600);
    }

    public function resume(): void
    {
        $this->files->delete($this->statePath().'/disabled');
    }

    /** @return resource */
    public function lock(int $mode)
    {
        $this->files->ensureDirectoryExists($this->statePath(), 0700);
        $lock = @fopen($this->statePath().'/.publish.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Docket could not open the add-on file lock.');
        }
        if (! flock($lock, $mode)) {
            fclose($lock);
            throw new RuntimeException('Docket could not lock the add-on files.');
        }

        return $lock;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $operation
     * @return T
     */
    public function publish(callable $operation): mixed
    {
        $lock = $this->lock(LOCK_EX);
        try {
            return $operation();
        } finally {
            fclose($lock);
        }
    }

    public function previous(string $id): string
    {
        return $this->root().'/.work/'.$id.'.previous';
    }

    public function hasPendingUpdate(): bool
    {
        foreach (glob($this->root().'/.work/*.previous', GLOB_ONLYDIR) ?: [] as $previous) {
            if (is_dir($this->root().'/'.basename($previous, '.previous'))) {
                return true;
            }
        }

        return false;
    }

    public function settleUpdate(string $id, bool $accept): void
    {
        $live = $this->root().'/'.$id;
        $previous = $this->previous($id);
        if ($accept) {
            $this->files->deleteDirectory($previous);

            return;
        }

        try {
            $version = Manifest::read($live, $id)->version;
        } catch (RuntimeException) {
            $version = null;
        }

        $discard = $this->work().'/delete-'.bin2hex(random_bytes(12));
        if (! @rename($live, $discard)) {
            throw new RuntimeException('Docket could not set aside the failed add-on version.');
        }
        if (! @rename($previous, $live)) {
            @rename($discard, $live);
            throw new RuntimeException('Docket could not restore the previous add-on version.');
        }
        $this->files->deleteDirectory($discard);
        $this->save($id, [
            'error' => 'The add-on update could not load. The previous version was restored.',
            'failed_version' => $version,
        ]);
        if (function_exists('opcache_reset')) {
            opcache_reset();
        }
    }

    public function work(): string
    {
        $root = $this->root();
        $work = $root.'/.work';
        if (is_link($root) || is_link($work)) {
            throw new RuntimeException('The add-ons directory must not be a symbolic link.');
        }

        $this->files->ensureDirectoryExists($root, 0755);
        $this->files->ensureDirectoryExists($work, 0700);

        return $work;
    }
}
