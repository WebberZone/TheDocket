<?php

namespace App\Console\Commands;

use App\Services\Export\ExportBuilder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Console\Command\Command as SymfonyCommand;

/**
 * Writes an export from the command line, with no time limit.
 *
 * @since 0.23.0
 */
#[Signature('docket:export {path : Where to write the .zip} {--links : Links only, without article text or PDFs}')]
#[Description('Export the library to a zip without images, screenshots, page copies or PDFs saved from links; --links also leaves out emails and uploaded PDFs')]
class DocketExportCommand extends Command
{
    /**
     * @since 0.23.0
     */
    public function handle(ExportBuilder $builder): int
    {
        $path = (string) $this->argument('path');

        if (file_exists($path)) {
            $this->components->error('A file is already there. Choose another name.');

            return SymfonyCommand::FAILURE;
        }

        $folder = Storage::disk('local')->path('exports/cli-'.Str::random(12));
        // The export holds the whole library: only its owner may read it.
        $mask = umask(0077);

        try {
            $builder->build($folder, ExportBuilder::start(full: ! $this->option('links')));

            if (! @rename($folder.'/'.ExportBuilder::ZIP, $path)) {
                throw new RuntimeException('Docket could not write to that path.');
            }
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());

            return SymfonyCommand::FAILURE;
        } finally {
            umask($mask);
            File::deleteDirectory($folder);
        }

        $this->components->info('Exported to '.$path);

        if ($builder->warning !== null) {
            $this->components->warn($builder->warning);
        }

        return SymfonyCommand::SUCCESS;
    }
}
