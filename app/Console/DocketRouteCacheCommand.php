<?php

namespace App\Console;

use App\Support\AddonApplication;
use Illuminate\Foundation\Console\RouteCacheCommand;

class DocketRouteCacheCommand extends RouteCacheCommand
{
    protected function getFreshApplicationRoutes()
    {
        return AddonApplication::withoutFolderAddons(fn () => parent::getFreshApplicationRoutes());
    }
}
