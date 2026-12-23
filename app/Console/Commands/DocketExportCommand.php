<?php

namespace App\Console\Commands;

use App\Services\Export\ExportBuilder;
use App\Services\Exporter;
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
#[Signature('docket:export {path : Where to write it: a .zip for everything, or a .json with --links} {--links : Links only, without article text or files}')]
#[Description('Export the library to a file')]
class DocketExportCommand extends Command
{
    /**
     * @since 0.23.0
     */
    public function handle(Exporter $exporter, ExportBuilder $builder): int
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
            if ($this->option('links')) {
                $handle = @fopen($path, 'xb');

                if ($handle === false) {
                    throw new RuntimeException('Docket could not write to that path.');
                }

                $exporter->writeJson($handle, everything: false);
                fclose($handle);
            } else {
                $builder->build($folder, ExportBuilder::start());

                if (! @rename($folder.'/'.ExportBuilder::ZIP, $path)) {
                    throw new RuntimeException('Docket could not write to that path.');
                }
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
