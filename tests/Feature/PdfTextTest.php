<?php

namespace Tests\Feature;

use App\Enums\FetchStatus;
use App\Models\Item;
use App\Models\User;
use App\Services\Ai\AiSettings;
use App\Services\Ai\ArticleAssistant;
use App\Services\Ai\Provider;
use App\Services\ItemSaver;
use App\Services\Pdfs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The text inside PDFs.
 *
 * @since 0.22.0
 */
class PdfTextTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        // The PHP parser, whatever this machine has installed.
        config(['docket.pdf.pdftotext' => '']);
    }

    /**
     * A small PDF with one Helvetica text stream per page, optionally locked
     * with the standard 40-bit RC4 handler.
     *
     * @param  list<string>  $streams
     */
    private function pdf(array $streams, ?string $password = null): string
    {
        $pad = (string) hex2bin('28BF4E5E4E758A4164004E56FFFA01082E2E00B6D0683E802F0CA9FE6453697A');
        $id = md5('docket', true);
        $key = null;
        $encrypt = '';

        if ($password !== null) {
            $user = substr($password.$pad, 0, 32);
            $owner = $this->rc4(substr(md5(substr('owner'.$pad, 0, 32), true), 0, 5), $user);
            $key = substr(md5($user.$owner.pack('V', -4).$id, true), 0, 5);
            $encrypt = '<< /Filter /Standard /V 1 /R 2 /P -4 /O <'.bin2hex($owner).'> /U <'.bin2hex($this->rc4($key, $pad)).'> >>';
        }

        $pages = count($streams);
        $kids = implode(' ', array_map(fn (int $i): string => (4 + $i * 2).' 0 R', range(0, $pages - 1)));
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => "<< /Type /Pages /Kids [{$kids}] /Count {$pages} >>", 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];

        foreach ($streams as $i => $stream) {
            $number = 5 + $i * 2;
            $data = (string) gzcompress($stream, 9);

            if ($key !== null) {
                $data = $this->rc4(substr(md5($key.substr(pack('V', $number), 0, 3)."\0\0", true), 0, 10), $data);
            }

            $objects[4 + $i * 2] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents {$number} 0 R /Resources << /Font << /F1 3 0 R >> >> >>";
            $objects[$number] = '<< /Length '.strlen($data)." /Filter /FlateDecode >>\nstream\n{$data}\nendstream";
        }

        if ($encrypt !== '') {
            $objects[] = $encrypt;
        }

        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = '';

        foreach ($objects as $number => $object) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= "{$number} 0 obj\n{$object}\nendobj\n";
        }

        $size = count($objects) + 1;
        $security = $encrypt === '' ? '' : ' /Encrypt '.($size - 1).' 0 R /ID [<'.bin2hex($id).'> <'.bin2hex($id).'>]';

        return $pdf."xref\n0 {$size}\n0000000000 65535 f \n{$offsets}trailer\n<< /Size {$size} /Root 1 0 R{$security} >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }

    private function rc4(string $key, string $data): string
    {
        $s = range(0, 255);

        for ($i = 0, $j = 0; $i < 256; $i++) {
            $j = ($j + $s[$i] + ord($key[$i % strlen($key)])) & 255;
            [$s[$i], $s[$j]] = [$s[$j], $s[$i]];
        }

        for ($n = 0, $i = 0, $j = 0, $out = ''; $n < strlen($data); $n++) {
            $i = ($i + 1) & 255;
            $j = ($j + $s[$i]) & 255;
            [$s[$i], $s[$j]] = [$s[$j], $s[$i]];
            $out .= $data[$n] ^ chr($s[($s[$i] + $s[$j]) & 255]);
        }

        return $out;
    }

    private function page(string ...$lines): string
    {
        $text = implode(' ', array_map(fn (string $line): string => '('.addcslashes($line, '()\\').') Tj 0 -14 Td', $lines));

        return "BT /F1 12 Tf 50 780 Td {$text} ET";
    }

    private function upload(string $contents): Item
    {
        $this->post('/pdfs', ['pdf' => UploadedFile::fake()->createWithContent('paper.pdf', $contents)])->assertSessionHasNoErrors();

        return Item::query()->latest('id')->firstOrFail();
    }

    private function fakePdftotext(string $text): void
    {
        config(['docket.pdf.pdftotext' => '/usr/bin/pdftotext']);
        Process::fake(function (PendingProcess $process) use ($text) {
            $command = (array) $process->command;
            file_put_contents((string) end($command), $text);

            return Process::result();
        });
    }

    /**
     * @since 0.22.0
     */
    public function test_pdftotext_is_run_as_arguments_and_its_text_is_escaped(): void
    {
        $this->fakePdftotext("First <script>alert(1)</script> para-\ngraph\n\nSecond one\fPage two\f");

        $item = $this->upload($this->pdf([$this->page('x')]));

        $this->assertSame(FetchStatus::Fetched, $item->fetch_status);
        $this->assertSame('<p>First &lt;script&gt;alert(1)&lt;/script&gt; paragraph</p><p>Second one</p><hr /><p>Page two</p>', $item->content_html);
        $this->assertGreaterThan(0, $item->word_count);
        // Nothing new is stored beside the file, so storage is counted once.
        $this->assertSame([Pdfs::path($item)], Storage::disk('local')->allFiles());
        Process::assertRan(fn (PendingProcess $process): bool => is_array($process->command) && $process->command[0] === '/usr/bin/pdftotext' && $process->timeout === 30);
        $this->get(route('items.show', $item))->assertSee('paragraph')->assertSee('Open the PDF')->assertDontSee('<script>alert(1)', false);
        $this->get(route('items.index', ['q' => 'paragraph']))->assertSee('paper');
    }

    /**
     * @since 0.22.0
     */
    public function test_the_php_parser_runs_in_its_own_process_with_limits(): void
    {
        Process::fake(function (PendingProcess $process) {
            $command = (array) $process->command;
            file_put_contents((string) $command[count($command) - 3], json_encode(['pages' => ['Faked words'], 'truncated' => false]));

            return Process::result();
        });

        $this->assertSame('Faked words', $this->upload($this->pdf([$this->page('x')]))->content_text);
        Process::assertRan(fn (PendingProcess $process): bool => is_array($process->command) && in_array('memory_limit=256M', $process->command, true));
    }

    /**
     * @since 0.22.0
     */
    public function test_the_real_parser_reads_every_page(): void
    {
        $item = $this->upload($this->pdf([$this->page('Quiet reading <script>'), $this->page('The second page')]));

        $this->assertNull($item->pdf_text_note);
        $this->assertStringContainsString('Quiet reading &lt;script&gt;', (string) $item->content_html);
        $this->assertStringContainsString('<hr />', (string) $item->content_html);
        $this->assertStringContainsString('The second page', (string) $item->content_text);
    }

    /**
     * @since 0.22.0
     */
    public function test_a_file_that_cannot_be_read_stays_openable_and_says_why(): void
    {
        $whole = $this->pdf([$this->page('Locked words')]);
        $bomb = $this->pdf([str_repeat("BT /F1 12 Tf 50 780 Td (AAAAAAAAAAAAAAAAAAAA) Tj ET\n", 2_000_000)]);
        $this->assertLessThan(1024 * 1024, strlen($bomb));
        $cases = [
            'could not be read' => [$this->pdf([$this->page('Locked words')], 'secret'), substr($whole, 0, (int) (strlen($whole) / 2)), $bomb],
            'no text layer' => [$this->pdf(['0 0 100 100 re f'])],
        ];

        foreach ($cases as $reason => $files) {
            foreach ($files as $contents) {
                $this->travel(2)->minutes();
                $item = $this->upload($contents);

                $this->assertStringContainsString($reason, (string) $item->pdf_text_note);
                $this->assertNull($item->content_html);
                $this->assertSame($item->pdf_hash, $item->pdf_text_hash);
                $this->get(route('items.show', $item))->assertOk()->assertSee($reason)->assertSee('Open the PDF');
                $this->get(route('items.pdf', $item))->assertOk();
            }
        }
    }

    /**
     * @since 0.22.0
     */
    public function test_limits_on_pages_and_length(): void
    {
        config(['docket.pdf.max_pages' => 1]);
        $item = $this->upload($this->pdf([$this->page('One'), $this->page('Two')]));
        $this->assertSame('This PDF has more than 1 pages, so its text was not read.', $item->pdf_text_note);

        config(['docket.pdf.max_pages' => 10, 'docket.pdf.max_chars' => 5]);
        $item = $this->upload($this->pdf([$this->page('Abcdefghij')]));
        $this->assertSame('Abcde', $item->content_text);
        $this->assertStringContainsString('only the first part', (string) $item->pdf_text_note);
    }

    /**
     * @since 0.22.0
     */
    public function test_a_server_that_cannot_read_text_still_saves_and_tries_again_later(): void
    {
        config(['docket.pdf.php_parser' => false]);
        Process::fake();

        $item = $this->upload($this->pdf([$this->page('x')]));

        $this->assertSame('This server cannot read text from PDFs.', $item->pdf_text_note);
        $this->assertNull($item->pdf_text_hash);
        Process::assertNothingRan();
    }

    /**
     * @since 0.22.0
     */
    public function test_a_refetch_reads_only_a_changed_file_and_keeps_highlights(): void
    {
        $this->fakePdftotext('The old words');
        $first = $this->pdf([$this->page('old')]);
        Http::fake(['*' => Http::sequence()
            ->push($first, 200, ['Content-Type' => 'application/pdf'])
            ->push($first, 200, ['Content-Type' => 'application/pdf'])
            ->push($this->pdf([$this->page('new')]), 200, ['Content-Type' => 'application/pdf'])]);

        $item = app(ItemSaver::class)->save('https://example.com/a.pdf')->item;
        $item->addHighlight(['quote' => 'old words']);
        $this->post(route('items.retry', $item));

        Process::assertRanTimes(fn (): bool => true, 1);
        $this->assertSame(FetchStatus::Fetched, $item->refresh()->fetch_status);

        $this->travel(2)->minutes();
        $this->post(route('items.retry', $item));

        Process::assertRanTimes(fn (): bool => true, 2);
        $this->assertSame('The old words', $item->refresh()->content_text);
        $this->assertSame(1, $item->highlights()->count());
    }

    /**
     * @since 0.22.0
     */
    public function test_ai_is_offered_for_a_pdf_with_text_and_not_for_email(): void
    {
        $this->fakePdftotext('Words');
        app(AiSettings::class)->save(true, Provider::Anthropic, [], ['anthropic' => 'k']);
        $pdf = $this->upload($this->pdf([$this->page('x')]));
        $mail = Item::factory()->create(['url' => 'https://email.invalid/a', 'content_text' => 'Words']);

        $this->assertTrue(app(ArticleAssistant::class)->offers($pdf));
        $this->assertFalse(app(ArticleAssistant::class)->offers($mail));
    }
}
