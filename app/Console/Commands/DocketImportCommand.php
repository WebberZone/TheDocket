<?php

namespace App\Console\Commands;

use App\Enums\ImportFormat;
use App\Services\Import\DocketJsonConverter;
use App\Services\Import\FormatDetector;
use App\Services\ImportResult;
use App\Services\PocketImporter;
use App\Services\Restore\DocketZip;
use App\Services\Restore\Restorer;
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
#[Signature('docket:import {file : Path to a Docket export (zip or JSON), wallabag JSON, an Omnivore zip, a bookmarks HTML file or a CSV}')]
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
            $backup = DocketZip::recognises($file);
            $format = $backup ? ImportFormat::DocketJson : $detector->detect($file);

            if ($format === null) {
                throw new RuntimeException('That is not an export this command reads. For Pocket, use docket:import-pocket.');
            }

            if ($format === ImportFormat::DocketJson) {
                $this->restore($file, $folder, $backup, $result);
            } else {
                $detector->convert($format, $file, $folder.'/rows.csv', $result);
                [$columns, $offset] = $importer->header($folder.'/rows.csv');
                $importer->importRows($folder.'/rows.csv', $offset, $columns, $result);
            }
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());

            return SymfonyCommand::FAILURE;
        } finally {
            File::deleteDirectory($folder);
        }

        $this->components->info($result->summary());

        return SymfonyCommand::SUCCESS;
    }

    private function restore(string $file, string $folder, bool $backup, ImportResult $result): void
    {
        File::ensureDirectoryExists($folder);
        $json = $file;

        if ($backup) {
            $archive = app(DocketZip::class);
            $archive->check($file);
            $json = $folder.'/'.DocketZip::JSON;
            $zip = $archive->open($file);
            $whole = $archive->extract($zip, DocketZip::JSON, $json);
            $zip->close();

            if (! $whole) {
                throw new RuntimeException('That zip is damaged: its docket.json cannot be read.');
            }
        }

        app(DocketJsonConverter::class)->prepare($json, $folder, $result);
        $offset = 0;

        // Returns an offset when the last step has to be tried again.
        do {
            $offset = app(Restorer::class)->run($folder, $backup ? $file : null, $offset, $result);
        } while ($offset !== null);
    }
}
