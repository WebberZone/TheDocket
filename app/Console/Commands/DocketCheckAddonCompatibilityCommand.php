<?php

namespace App\Console\Commands;

use App\Services\Addons\AddonManager;
use App\Services\Addons\Requirements;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('docket:addons:check-compatibility {version}')]
#[Description('Check enabled add-ons against a target Docket version')]
class DocketCheckAddonCompatibilityCommand extends Command
{
    public function handle(AddonManager $addons): int
    {
        $version = (string) $this->argument('version');
        if (! Requirements::version($version)) {
            $this->error('Supply a valid Docket version.');

            return self::FAILURE;
        }

        try {
            $addons->assertDocketCompatible($version);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
