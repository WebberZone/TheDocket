<?php

namespace App\Services;

use RuntimeException;

/**
 * Where an in-app update has got to, kept in a small private file rather
 * than the database or cache: the updater swaps the code and the SQLite file
 * while it runs, and the progress screen must keep reading it throughout.
 *
 * One run at a time. A run is identified by a random token that only the
 * signed-in owner is given; the status endpoint answers nothing without it.
 *
 * @since 0.20.2
 */
class UpdateProgress
{
    /** The steps of an update, in order, with the labels shown on screen. */
    public const STEPS = [
        'check' => 'Checking the release',
        'download' => 'Downloading the update',
        'verify' => 'Verifying the download',
        'extract' => 'Unpacking the files',
        'backup' => 'Backing up your data and code',
        'apply' => 'Installing the new version',
        'migrate' => 'Updating the database',
        'health' => 'Checking the new version',
        'finish' => 'Finishing up',
    ];

    private const QUEUED_STALE_AFTER = 60;

    private const RUNNING_STALE_AFTER = 1800;

    private ?string $token = null;

    public function path(): string
    {
        return config('docket.updates.progress_file') ?: storage_path('app/updates/progress.json');
    }

    /**
     * Start a new run, waiting to be claimed by whatever performs it.
     */
    public function begin(string $version): string
    {
        $token = bin2hex(random_bytes(20));
        $this->token = $token;

        $this->locked(function () use ($token, $version): void {
            $this->write([
                'token' => $token,
                'version' => $version,
                'state' => 'queued',
                'step' => null,
                'steps' => array_fill_keys(array_keys(self::STEPS), 'pending'),
                'error' => null,
                'rollback' => null,
                'updated_at' => time(),
            ]);
        });

        return $token;
    }

    /**
     * Take a queued run for this process. False when it was
     * already taken or never existed, so a late starter does nothing.
     */
    public function claim(string $token): bool
    {
        return (bool) $this->locked(function () use ($token): bool {
            $run = $this->read();

            if ($run === null || ! hash_equals($run['token'], $token) || $run['state'] !== 'queued') {
                return false;
            }

            $run['state'] = 'running';
            $run['updated_at'] = time();
            $this->write($run);
            $this->token = $token;

            return true;
        });
    }

    /**
     * The first half is done and the site is waiting, in maintenance mode,
     * for a fresh request to finish the update. That request can only start
     * from this record, so failing to write it is an error.
     */
    public function prepared(): void
    {
        $recorded = $this->update(function (array $run): array {
            $run['state'] = 'prepared';
            $run['steps']['apply'] = 'done';
            $run['steps']['migrate'] = 'running';
            $run['step'] = 'migrate';

            return $run;
        });

        if (! $recorded) {
            throw new RuntimeException('Docket could not record the progress of the update.');
        }
    }

    /**
     * Take a prepared run to finish it. False when it was not waiting.
     */
    public function resume(string $token): bool
    {
        return (bool) $this->locked(function () use ($token): bool {
            $run = $this->read();

            if ($run === null || ! hash_equals($run['token'], $token) || $run['state'] !== 'prepared') {
                return false;
            }

            $run['state'] = 'running';
            $run['updated_at'] = time();
            $this->write($run);
            $this->token = $token;

            return true;
        });
    }

    /**
     * Mark the start of a step; every earlier step is finished.
     */
    public function step(string $key): void
    {
        $this->update(function (array $run) use ($key): array {
            $reached = false;

            foreach (array_keys(self::STEPS) as $name) {
                if ($name === $key) {
                    $run['steps'][$name] = 'running';
                    $reached = true;
                } elseif (! $reached) {
                    $run['steps'][$name] = 'done';
                }
            }

            $run['step'] = $key;

            return $run;
        });
    }

    public function succeed(): void
    {
        $this->update(function (array $run): array {
            $run['steps'] = array_fill_keys(array_keys(self::STEPS), 'done');
            $run['state'] = 'succeeded';

            return $run;
        });
    }

    /**
     * Record a failure once. $rollback is "restored" when the previous
     * version was put back, "incomplete" when that failed too, and null when
     * nothing had been changed yet.
     */
    public function fail(string $message, ?string $rollback = null): void
    {
        $this->update(function (array $run) use ($message, $rollback): array {
            if ($run['state'] !== 'running') {
                return $run;
            }

            foreach ($run['steps'] as $name => $status) {
                if ($status === 'running') {
                    $run['steps'][$name] = 'failed';
                }
            }

            $run['state'] = 'failed';
            $run['error'] = mb_substr($message, 0, 2000);
            $run['rollback'] = $rollback;

            return $run;
        });
    }

    /**
     * The current run, or null when there is none or the file is unreadable.
     *
     * @return array{token: string, version: string, state: string, step: ?string, steps: array<string, string>, error: ?string, rollback: ?string, updated_at: int}|null
     */
    public function read(): ?array
    {
        $contents = @file_get_contents($this->path());
        $run = $contents === false ? null : json_decode($contents, true);

        if (! is_array($run) || ! is_string($run['token'] ?? null) || ! is_array($run['steps'] ?? null)) {
            return null;
        }

        return $run + ['version' => '', 'state' => 'failed', 'step' => null, 'error' => null, 'rollback' => null, 'updated_at' => 0];
    }

    /**
     * Whether a run is waiting or in progress and has not gone silent.
     */
    public function isActive(): bool
    {
        $run = $this->read();

        if ($run === null) {
            return false;
        }

        $age = time() - (int) $run['updated_at'];

        return match ($run['state']) {
            'queued' => $age < self::QUEUED_STALE_AFTER,
            'running', 'prepared' => $age < self::RUNNING_STALE_AFTER,
            default => false,
        };
    }

    /**
     * What the progress screen may be told about the run with this token.
     *
     * @return array{version: string, state: string, step: ?string, steps: list<array{key: string, label: string, status: string}>, error: ?string, rollback: ?string}|null
     */
    public function forToken(string $token): ?array
    {
        $run = $this->read();

        if ($run === null || ! hash_equals($run['token'], $token)) {
            return null;
        }

        $state = $run['state'];
        if (in_array($state, ['queued', 'running', 'prepared'], true) && ! $this->isActive()) {
            $state = 'failed';
            $run['error'] ??= 'The update stopped responding.';
        }

        $steps = [];
        foreach (self::STEPS as $key => $label) {
            $steps[] = ['key' => $key, 'label' => $label, 'status' => $run['steps'][$key] ?? 'pending'];
        }

        return [
            'version' => $run['version'],
            'state' => $state,
            'step' => $run['step'],
            'steps' => $steps,
            'error' => $run['error'],
            'rollback' => $run['rollback'],
        ];
    }

    /**
     * Change this process's run. False when it could not be read or written.
     *
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     */
    private function update(callable $change): bool
    {
        return (bool) $this->locked(function () use ($change): bool {
            $run = $this->read();

            if ($run === null || $this->token === null || ! hash_equals($run['token'], $this->token)) {
                return false;
            }

            $run = $change($run);
            $run['updated_at'] = time();

            return $this->write($run);
        });
    }

    /**
     * Replace the file in one step. False when that failed.
     *
     * @param  array<string, mixed>  $run
     */
    private function write(array $run): bool
    {
        $directory = dirname($this->path());

        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            return false;
        }

        $temporary = $this->path().'.'.bin2hex(random_bytes(4));

        if (@file_put_contents($temporary, json_encode($run, JSON_THROW_ON_ERROR)) === false) {
            @unlink($temporary);

            return false;
        }

        @chmod($temporary, 0600);

        if (! @rename($temporary, $this->path())) {
            @unlink($temporary);

            return false;
        }

        return true;
    }

    /**
     * Run a change while holding an exclusive lock, so two processes
     * cannot both claim a run.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T|null
     */
    private function locked(callable $callback): mixed
    {
        $directory = dirname($this->path());

        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            return $callback();
        }

        $handle = @fopen($this->path().'.lock', 'c');

        if ($handle === false) {
            return $callback();
        }

        try {
            flock($handle, LOCK_EX);

            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
