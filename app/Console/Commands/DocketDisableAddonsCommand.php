<?php

namespace App\Console\Commands;

use App\Services\Addons\AddonFiles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('docket:addons:disable')]
#[Description('Turn off all folder add-ons for recovery')]
class DocketDisableAddonsCommand extends Command
{
    public function handle(AddonFiles $files): void
    {
        $files->disableAll();
        $this->info('Folder add-ons are off.');
    }
}
