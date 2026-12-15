<?php

namespace App\Services;

use Symfony\Component\Process\Process;
use Throwable;

/**
 * Starts `docket:update` as a detached process, so the update carries on
 * after the request that asked for it has been answered.
 *
 * @since 0.20.2
 */
class UpdateLauncher
{
    /**
     * Whether this server can run a detached background process.
     */
    public function available(): bool
    {
        return (bool) config('docket.updates.background')
            && DIRECTORY_SEPARATOR === '/'
            && function_exists('proc_open');
    }

    /**
     * Start the update. True when the shell accepted the command; the caller
     * still waits for the process to claim its run before relying on it.
     */
    public function launch(string $version, string $token): bool
    {
        $command = sprintf(
            'nohup %s artisan docket:update %s --token=%s > /dev/null 2>&1 &',
            escapeshellarg(app(Installer::class)->cliPhp()),
            escapeshellarg($version),
            escapeshellarg($token),
        );

        try {
            $process = Process::fromShellCommandline($command, base_path());
            $process->setTimeout(10);
            $process->run();

            return $process->isSuccessful();
        } catch (Throwable) {
            return false;
        }
    }
}
