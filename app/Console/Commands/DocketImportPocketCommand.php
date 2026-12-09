<?php

namespace App\Console\Commands;

use App\Services\ImportResult;
use App\Services\PocketExportArchive;
use App\Services\PocketImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Console\Command\Command as SymfonyCommand;

#[Signature('docket:import-pocket
    {file : Path to Pocket\'s export: the ZIP as downloaded, or a CSV from it}')]
#[Description('Import a Pocket export (ZIP or CSV), keeping dates, tags and status; safe to re-run')]
class DocketImportPocketCommand extends Command
{
    public function handle(PocketImporter $importer, PocketExportArchive $archive): int
    {
        $file = (string) $this->argument('file');
        $folder = null;

        try {
            if (PocketExportArchive::isZip($file)) {
                $folder = Storage::disk('local')->path('imports/cli-'.Str::random(12));
                $result = new ImportResult();

                foreach ($archive->extractCsvFiles($file, $folder) as $name => $path) {
                    $this->components->task('Importing '.$name, function () use ($importer, $path, $result): bool {
                        [$columns, $offset] = $importer->header($path);
                        $importer->importRows($path, $offset, $columns, $result);

                        return true;
                    });
                }
            } else {
                $result = $importer->import($file);
            }
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());

            return SymfonyCommand::FAILURE;
        } finally {
            if ($folder !== null) {
                File::deleteDirectory($folder);
            }
        }

        $this->components->info($result->summary());

        if ($result->queued > 0) {
            $this->components->bulletList([
                'Extraction runs on the queue: keep php artisan queue:work running until it finishes.',
            ]);
        }

        return SymfonyCommand::SUCCESS;
    }
}
