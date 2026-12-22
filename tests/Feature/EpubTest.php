<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ReadingList;
use App\Models\User;
use App\Services\Epub\EpubBuilder;
use App\Services\Epub\Kindle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Mime\Email;
use Tests\TestCase;
use ZipArchive;

/**
 * EPUB books and Send to Kindle.
 *
 * @since 0.22.0
 */
class EpubTest extends TestCase
{
    use RefreshDatabase;

    private const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
    }

    /**
     * @since 0.22.0
     */
    private function article(string $title): Item
    {
        $item = Item::factory()->create(['title' => $title]);
        $name = str_repeat('a', 64).'.png';
        Storage::disk('local')->put($item->storageDirectory().'/'.$name, (string) base64_decode(self::PIXEL));
        $item->forceFill(['content_html' => "<p>One<br>two &amp; \x0B three&nbsp;Å</p><img src=\"/items/{$item->id}/images/{$name}/view\"><img src=\"https://t.example/p.gif\"><a href=\"/items/1\">in</a><table><tr><td>x</td></tr></table>"])->save();

        return $item;
    }

    /**
     * @since 0.22.0
     */
    public function test_a_list_becomes_a_well_formed_book(): void
    {
        $list = ReadingList::query()->create(['name' => 'Long <reads> & more']);
        $list->items()->attach([$this->article('A & B')->id, $this->article('C')->id, Item::factory()->create(['content_html' => null])->id]);

        $response = $this->get(route('lists.epub', $list))->assertOk()->assertHeader('Content-Type', 'application/epub+zip');
        $zip = new ZipArchive();
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $this->assertSame('mimetype', $zip->getNameIndex(0));
        $this->assertSame(ZipArchive::CM_STORE, $zip->statIndex(0)['comp_method']);
        $this->assertFalse($zip->locateName('OEBPS/chapter-3.xhtml'));
        $images = 0;

        for ($i = 1; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $images += str_starts_with($name, 'OEBPS/images/') ? 1 : 0;

            if (! str_starts_with($name, 'OEBPS/images/')) {
                $this->assertNotFalse(simplexml_load_string((string) $zip->getFromIndex($i)), $name);
            }
        }

        $this->assertSame(2, $images);
        $chapter = (string) $zip->getFromName('OEBPS/chapter-1.xhtml');
        $this->assertStringNotContainsString('t.example', $chapter);
        $this->assertStringNotContainsString('href="/items', $chapter);
        $zip->close();
    }

    /**
     * @since 0.22.0
     */
    public function test_a_book_is_emailed_only_to_a_kindle_address(): void
    {
        $item = $this->article('Read me');
        $this->put('/kindle', ['kindle_email' => 'me@example.com'])->assertSessionHasErrors('kindle_email');
        $this->post(route('items.kindle', $item))->assertSessionHas('status', 'Set your Kindle address on the Import & export page first.');
        $this->put('/kindle', ['kindle_email' => 'me@kindle.com'])->assertSessionHasNoErrors();
        $this->get(route('items.show', $item))->assertSee('Send to Kindle');

        $this->post(route('items.kindle', $item))->assertSessionHas('status', 'Sent to your Kindle. Amazon only accepts it from an address on your approved list.');

        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $sent = $transport->messages();
        $this->assertCount(1, $sent);
        $email = $sent->first()->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertSame('me@kindle.com', $email->getTo()[0]->getAddress());
        $this->assertSame('read-me.epub', $email->getAttachments()[0]->getFilename());

        config(['docket.hosted' => true]);
        $this->assertFalse(app(Kindle::class)->available());
        $this->post(route('items.kindle', $item))->assertNotFound();
        $this->get(route('items.epub', $item))->assertOk();
    }

    /**
     * @since 0.22.0
     */
    public function test_a_whole_list_needs_the_password_again(): void
    {
        $this->be(User::factory()->make(['id' => 1]));
        $this->flushSession();
        $this->be(User::query()->firstOrFail());
        $list = ReadingList::query()->create(['name' => 'L']);

        $this->get(route('lists.epub', $list))->assertRedirect(route('password.confirm'));
    }

    /**
     * @since 0.22.0
     */
    public function test_an_image_too_big_to_decode_or_fit_is_left_out(): void
    {
        $builder = new class() extends EpubBuilder
        {
            public int $decoded = 0;

            protected function toPng(string $contents): ?string
            {
                $this->decoded++;

                return null;
            }
        };
        $build = function (int $side) use ($builder): void {
            $item = Item::factory()->create();
            $name = str_repeat('b', 64).'.webp';
            // Only a BMP header: it reports a size without holding any pixels.
            $header = 'BM'.pack('VvvVVVVvvVVVVVV', 54, 0, 0, 54, 40, $side, $side, 1, 24, 0, 0, 0, 0, 0, 0);
            Storage::disk('local')->put($item->storageDirectory().'/'.$name, $header);
            $item->forceFill(['content_html' => "<img src=\"/items/{$item->id}/images/{$name}/view\">"])->save();
            unlink($builder->build('t', collect([$item])));
        };

        $build(3000);
        $this->assertSame(0, $builder->decoded);
        $build(100);
        $this->assertSame(1, $builder->decoded);
        config(['docket.epub.max_kb' => 0]);
        $build(100);
        $this->assertSame(1, $builder->decoded);
    }

    /**
     * @since 0.22.0
     */
    public function test_a_book_that_cannot_be_made_leaves_nothing_behind(): void
    {
        $this->app->bind(EpubBuilder::class, fn () => new class() extends EpubBuilder
        {
            protected function body(Item $item, ZipArchive $zip, array &$manifest): string
            {
                throw new RuntimeException('Disk gone.');
            }
        });
        $item = $this->article('Broken');
        $this->put('/kindle', ['kindle_email' => 'me@kindle.com']);
        $before = glob(sys_get_temp_dir().'/epu*');

        $this->get(route('items.epub', $item))->assertRedirect()->assertSessionHas('status', 'The book could not be made.');
        $this->post(route('items.kindle', $item))->assertRedirect()->assertSessionHas('status', 'The book could not be made, so nothing was sent.');

        $this->assertSame($before, glob(sys_get_temp_dir().'/epu*'));
    }

    /**
     * @since 0.22.0
     */
    public function test_building_books_is_rate_limited(): void
    {
        foreach (['items.epub', 'lists.epub', 'tags.epub'] as $name) {
            $this->assertContains('throttle:10,1,epub', Route::getRoutes()->getByName($name)?->gatherMiddleware() ?? []);
        }
    }
}
