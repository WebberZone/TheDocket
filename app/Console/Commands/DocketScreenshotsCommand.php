<?php

namespace App\Console\Commands;

use App\Jobs\CaptureItemScreenshot;
use Illuminate\Console\Command;

/**
 * Work through the queued screenshot captures, resting between them.
 *
 * @since 0.25.0
 */
class DocketScreenshotsCommand extends Command
{
    protected $signature = 'docket:screenshots';

    protected $description = 'Capture the queued screenshot previews, one at a time';

    /**
     * @since 0.25.0
     */
    public function handle(): int
    {
        return $this->call('queue:work', [
            '--queue' => CaptureItemScreenshot::QUEUE,
            '--stop-when-empty' => true,
            '--tries' => 1,
            '--sleep' => 0,
            '--rest' => (int) settings('screenshots.interval'),
            '--max-time' => 55,
        ]);
    }
}
