<?php

namespace App\Console\Commands;

use App\Services\Addons\AddonManager;
use App\Services\Addons\AddonUpdates;
use App\Services\GitHubReleaseUpdater;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Console\Command\Command as SymfonyCommand;
use Throwable;

#[Signature('docket:check-updates')]
#[Description('Check GitHub for a newer stable release so the dashboard, Tools and Status pages can show a notice')]
class DocketCheckUpdatesCommand extends Command
{
    /**
     * @since 0.21.1
     */
    public function handle(GitHubReleaseUpdater $updater, AddonUpdates $addons, AddonManager $manager): int
    {
        $addons->checkAll($manager, automatic: true);

        try {
            $release = $updater->refresh();
        } catch (Throwable $exception) {
            $this->components->warn($exception->getMessage());

            return SymfonyCommand::SUCCESS;
        }

        $this->components->info($release['available']
            ? "Docket {$release['latest']} is available."
            : 'Docket is up to date.');

        return SymfonyCommand::SUCCESS;
    }
}
