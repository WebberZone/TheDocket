<?php

namespace App\Console;

use App\Support\AddonApplication;
use Illuminate\Foundation\Console\ConfigCacheCommand;

class DocketConfigCacheCommand extends ConfigCacheCommand
{
    protected function getFreshConfiguration()
    {
        return AddonApplication::withoutFolderAddons(fn () => parent::getFreshConfiguration());
    }
}
