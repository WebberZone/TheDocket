<?php

namespace App\Console\Commands;

use App\Services\GitHubReleaseUpdater;
use App\Services\UpdateProgress;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Console\Command\Command as SymfonyCommand;
use Throwable;

#[Signature('docket:update
    {version : The stable release to install, such as 0.20.2}
    {--token= : The progress token the Tools screen is watching}')]
#[Description('Install a stable release and report each step to the Tools update screen')]
class DocketUpdateCommand extends Command
{
    /**
     * @since 0.20.2
     */
    public function handle(GitHubReleaseUpdater $updater, UpdateProgress $progress): int
    {
        $version = (string) $this->argument('version');
        $token = (string) $this->option('token');

        if (! preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            $this->components->error('The version must look like 0.20.2.');

            return SymfonyCommand::FAILURE;
        }

        if ($token === '') {
            $token = $progress->begin($version);
        } elseif (! preg_match('/^[a-f0-9]{40}$/', $token)) {
            $this->components->error('The progress token is not valid.');

            return SymfonyCommand::FAILURE;
        }

        if (! $progress->claim($token)) {
            $this->components->error('This update was withdrawn or has already started.');

            return SymfonyCommand::FAILURE;
        }

        try {
            $updater->install($version, $progress);
        } catch (Throwable $exception) {
            $progress->fail($exception->getMessage());
            $this->components->error($exception->getMessage());

            return SymfonyCommand::FAILURE;
        }

        $this->components->info("Docket {$version} is installed.");

        return SymfonyCommand::SUCCESS;
    }
}
