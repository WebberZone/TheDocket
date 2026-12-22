<?php

namespace App\Services\Pdf;

use App\Services\Installer;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Reads the text of a PDF file in a separate process, with pdftotext where
 * the server has it and otherwise with the PHP parser.
 *
 * @since 0.22.0
 */
class PdfReader
{
    private const UNREADABLE = 'The text of this PDF could not be read; it may be damaged or password protected.';

    public function __construct(private readonly Installer $installer) {}

    /**
     * @since 0.22.0
     *
     * @return array{pages: list<string>, truncated: bool}
     *
     * @throws PdfTextException
     */
    public function read(string $path): array
    {
        $binary = $this->pdftotext();

        if (! function_exists('proc_open') || ($binary === null && ! $this->hasParser())) {
            throw new PdfTextException('This server cannot read text from PDFs.', true);
        }

        $output = (string) tempnam(sys_get_temp_dir(), 'docket-pdf-text');
        $maxPages = (int) config('docket.pdf.max_pages');
        $maxChars = (int) config('docket.pdf.max_chars');

        $command = $binary !== null
            ? [$binary, '-enc', 'UTF-8', '-l', (string) ($maxPages + 1), $path, $output]
            : [$this->installer->cliPhp(), '-d', 'memory_limit='.config('docket.pdf.memory_limit'), '-d', 'display_errors=0', __DIR__.'/worker.php', base_path('vendor/autoload.php'), $path, $output, (string) $maxPages, (string) $maxChars];

        try {
            if (Process::timeout((int) config('docket.pdf.timeout'))->run($command)->failed()) {
                throw new PdfTextException(self::UNREADABLE);
            }

            // Four bytes is the longest UTF-8 character, so this is never short of the cap.
            $text = (string) file_get_contents($output, false, null, 0, $binary !== null ? $maxChars * 4 : null);
        } catch (ProcessTimedOutException) {
            throw new PdfTextException('Reading the text of this PDF took too long, so it was skipped.');
        } finally {
            @unlink($output);
        }

        if ($binary !== null) {
            // pdftotext ends every page with a form feed.
            $result = ['pages' => explode("\f", (string) preg_replace('/\f$/', '', mb_scrub($text))), 'truncated' => false];
        } else {
            $result = json_decode($text, true);

            if (! is_array($result)) {
                throw new PdfTextException(self::UNREADABLE);
            }
        }

        if (($result['too_long'] ?? false) || count($result['pages']) > $maxPages) {
            throw new PdfTextException('This PDF has more than '.number_format($maxPages).' pages, so its text was not read.');
        }

        return $this->capped(array_values($result['pages']), $maxChars, (bool) $result['truncated']);
    }

    /**
     * @param  list<string>  $pages
     * @return array{pages: list<string>, truncated: bool}
     */
    private function capped(array $pages, int $left, bool $truncated): array
    {
        $kept = [];

        foreach ($pages as $page) {
            if ($left <= 0) {
                $truncated = true;
                break;
            }

            $truncated = $truncated || mb_strlen($page) > $left;
            $kept[] = mb_substr($page, 0, $left);
            $left -= mb_strlen($page);
        }

        return ['pages' => $kept, 'truncated' => $truncated];
    }

    // A blank setting turns pdftotext off; none set looks for it.
    private function pdftotext(): ?string
    {
        $configured = config('docket.pdf.pdftotext');

        return $configured === null ? (new ExecutableFinder())->find('pdftotext') : ((string) $configured ?: null);
    }

    private function hasParser(): bool
    {
        return config('docket.pdf.php_parser') && extension_loaded('gd');
    }
}
