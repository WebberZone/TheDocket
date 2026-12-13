<?php

namespace App\Console\Commands;

use App\Services\MediaIndex;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('docket:index-media')]
#[Description('Index saved article images and thumbnails')]
class DocketIndexMediaCommand extends Command
{
    public function handle(MediaIndex $media): int
    {
        $indexed = $media->rebuild();

        $this->components->info("Indexed {$indexed} image(s).");

        return self::SUCCESS;
    }
}
