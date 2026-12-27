<?php

namespace App\Console\Commands;

use App\Services\Addons\AddonLoader;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('docket:addons:probe {directory} {id} {token}')]
#[Description('Check whether an add-on boots in a separate PHP process')]
class DocketAddonProbeCommand extends Command
{
    protected $hidden = true;

    public function handle(AddonLoader $loader): int
    {
        if (! $loader->probeSucceeded()) {
            return self::FAILURE;
        }

        $this->line('Docket add-on loaded '.$this->argument('token'));

        return self::SUCCESS;
    }
}
