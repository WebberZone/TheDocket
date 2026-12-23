<?php

namespace Tests\Feature\ImportExport;

use App\Jobs\ImportPocketCsv;
use App\Services\Import\ImportConverter;
use App\Services\Import\ImportRows;
use App\Services\Import\WallabagConverter;
use App\Services\ImportResult;
use App\Services\ImportStatus;
use App\Services\PocketImporter;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Conversions that are slow, killed or overtaken.
 *
 * @since 0.22.0
 */
class ImportConversionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
    }

    /**
     * @since 0.22.0
     */
    private function start(int $attempts = 0): void
    {
        Storage::disk('local')->put('imports/x/source', '{}');
        app(ImportStatus::class)->start([['path' => 'imports/x/rows.csv', 'offset' => 0, 'columns' => [], 'convert' => [
            'source' => 'imports/x/source', 'format' => 'wallabag', 'attempts' => $attempts,
        ]]]);
    }

    /**
     * @since 0.22.0
     */
    private function converter(Closure $during): void
    {
        $this->app->bind(WallabagConverter::class, fn () => new class($during) implements ImportConverter
        {
            public function __construct(private Closure $during) {}

            public function convert(string $source, ImportRows $rows, ImportResult $result, array $options = []): void
            {
                $rows->add(['url' => 'https://example.com/a']);
                ($this->during)();
                $rows->add(['url' => 'https://example.com/b']);
            }
        });
    }

    /**
     * @since 0.22.0
     */
    private function slice(): void
    {
        $sequence = (int) app(ImportStatus::class)->resumableSequence();
        (new ImportPocketCsv($sequence, afterResponse: true))->handle(app(PocketImporter::class), app(ImportStatus::class));
    }

    /**
     * @since 0.22.0
     */
    public function test_a_replaced_import_is_not_overwritten(): void
    {
        $this->start();
        $this->converter(function (): void {
            app(ImportStatus::class)->start([['path' => 'imports/new.csv', 'offset' => 0, 'columns' => []]]);
        });

        $this->slice();

        $this->assertSame('imports/new.csv', app(ImportStatus::class)->current()['checkpoint']['file']['path']);
    }
}
