<?php

namespace App\Console\Commands;

use App\Models\Item;
use App\Services\MediaIndex;
use App\Services\ThumbnailService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('docket:generate-thumbnails')]
#[Description('Generate thumbnails for saved lead images and screenshots')]
class DocketGenerateThumbnailsCommand extends Command
{
    public function handle(ThumbnailService $thumbnails, MediaIndex $media): int
    {
        $generated = 0;

        foreach (Item::query()
            ->select(['id', 'content_html', 'lead_image_path', 'screenshot_path'])
            ->where(fn (Builder $query) => $query->whereNotNull('lead_image_path')->orWhereNotNull('screenshot_path'))
            ->lazyById(200) as $item) {
            foreach (array_unique(array_filter([$item->lead_image_path, $item->screenshot_path])) as $filename) {
                if ($thumbnails->generate($item, $filename) !== null) {
                    $generated++;
                }
            }

            $media->syncItem($item);
        }

        $this->components->info("Generated {$generated} thumbnail(s).");

        return self::SUCCESS;
    }
}
