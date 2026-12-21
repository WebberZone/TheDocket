<?php

namespace App\Console\Commands;

use App\Services\Import\FormatDetector;
use App\Services\ImportResult;
use App\Services\PocketImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Console\Command\Command as SymfonyCommand;

/**
 * Imports another export from the command line, with no upload size limit.
 *
 * @since 0.22.0
 */
#[Signature('docket:import {file : Path to a Docket or wallabag JSON export, an Omnivore zip, a bookmarks HTML file or a CSV}')]
#[Description('Import a Docket, wallabag, Omnivore, bookmarks or CSV export; safe to re-run')]
class DocketImportCommand extends Command
{
    /**
     * @since 0.22.0
     */
    public function handle(FormatDetector $detector, PocketImporter $importer): int
    {
        $folder = Storage::disk('local')->path('imports/cli-'.Str::random(12));
        $result = new ImportResult();

        try {
            $file = (string) $this->argument('file');
            $format = $detector->detect($file);

            if ($format === null) {
                throw new RuntimeException('That is not an export this command reads. For Pocket, use docket:import-pocket.');
            }

            $detector->convert($format, $file, $folder.'/rows.csv', $result);
            [$columns, $offset] = $importer->header($folder.'/rows.csv');
            $importer->importRows($folder.'/rows.csv', $offset, $columns, $result);
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());

            return SymfonyCommand::FAILURE;
        } finally {
            File::deleteDirectory($folder);
        }

        $this->components->info($result->summary());

        return SymfonyCommand::SUCCESS;
    }
}
