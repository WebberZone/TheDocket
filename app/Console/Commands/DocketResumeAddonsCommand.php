<?php

namespace App\Console\Commands;

use App\Services\Addons\AddonFiles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('docket:addons:resume')]
#[Description('Resume loading enabled folder add-ons')]
class DocketResumeAddonsCommand extends Command
{
    public function handle(AddonFiles $files): void
    {
        $files->resume();
        $this->info('Enabled folder add-ons will load when Docket next starts.');
    }
}
