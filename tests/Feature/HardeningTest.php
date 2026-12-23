<?php

namespace Tests\Feature;

use App\Enums\FetchStatus;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use App\Services\Exporter;
use App\Services\UrlNormaliser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Regression tests for the issues raised in the October 2026 review
 * (reviews/2026-10-20-code-review.md on its own branch): queue timing,
 * memory, image budgets, storage failures, refresh failures, refetch
 * paging and spreadsheet-safe export.
 */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    private function item(string $url = 'https://example.com/article', array $attributes = []): Item
    {
        return Item::factory()->create($attributes + [
            'url' => $url,
            'normalized_url' => app(UrlNormaliser::class)->normalise($url),
            'title' => null,
        ]);
    }

    // Queue timing --------------------------------------------------------

    public function test_the_same_item_is_never_fetched_twice_at_once(): void
    {
        Http::fake();
        $item = $this->item();
        $job = new FetchItemContent($item);

        // Another worker is mid-fetch on this item.
        $lock = Cache::lock($job->middleware()[0]->getLockKey($job), 600);
        $this->assertTrue($lock->get());

        FetchItemContent::dispatchSync($item);

        Http::assertNothingSent();
        $this->assertSame(0, $item->refresh()->fetch_attempts);

        $lock->release();
    }

    // Memory ---------------------------------------------------------------

    // Images ---------------------------------------------------------------

    // Refresh failures -----------------------------------------------------

    public function test_a_failed_refresh_keeps_the_saved_article_readable(): void
    {
        Http::fake(['*' => Http::response('', 404)]);
        $item = Item::factory()->fetched('The preserved article body.')->create([
            'author' => 'Original Author',
            'site_name' => 'Original Site',
        ]);

        FetchItemContent::dispatchSync($item);
        $item->refresh();

        $this->assertSame(FetchStatus::Failed, $item->fetch_status);
        $this->assertTrue($item->hasArticle());
        $this->assertTrue($item->refreshFailed());
        $this->assertSame('Original Author', $item->author);

        $this->actingAs(User::factory()->create())
            ->get("/items/{$item->id}")
            ->assertOk()
            ->assertSee('The preserved article body.')
            ->assertSee('Could not refresh this article: The site responded with HTTP 404.');

        $this->actingAs(User::factory()->create())->get('/unread')->assertSee('Refresh failed');
    }

    // Refetch paging -------------------------------------------------------

    // Export ---------------------------------------------------------------

    public function test_the_spreadsheet_csv_neutralises_formulas_and_the_plain_one_is_lossless(): void
    {
        Item::factory()->create(['title' => '=HYPERLINK("https://evil.example","x")', 'url' => 'https://example.com/a']);
        Item::factory()->create(['title' => " \t@SUM(A1)", 'url' => 'https://example.com/b']);
        Item::factory()->create(['title' => 'An ordinary title', 'url' => 'https://example.com/c']);

        $user = User::factory()->create();
        $parse = fn (string $csv): array => array_map(
            fn (string $line): array => str_getcsv($line, ',', '"', ''),
            array_values(array_filter(explode("\n", $csv)))
        );

        $plain = $parse($this->actingAs($user)->get('/export/csv')->streamedContent());
        $safe = $this->actingAs($user)->get('/export/csv?for=spreadsheet');
        $this->assertStringContainsString('-spreadsheet.csv', (string) $safe->headers->get('Content-Disposition'));
        $content = $safe->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFtitle,url,\"date added\"", $content);
        $safe = $parse($content);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $safe[1][2]);

        $this->assertSame('=HYPERLINK("https://evil.example","x")', $plain[1][0]);
        $this->assertSame('\'=HYPERLINK("https://evil.example","x")', $safe[1][0]);
        $this->assertSame("' \t@SUM(A1)", $safe[2][0]);
        $this->assertSame('An ordinary title', $safe[3][0]);
        $this->assertSame('https://example.com/a', $safe[1][1]);

        foreach (['-1', '+1', '@x', "\r=1", "\x01=1"] as $dangerous) {
            $this->assertStringStartsWith("'", Exporter::spreadsheetSafe($dangerous), json_encode($dangerous) ?: '');
        }
    }

    // Session cookie -------------------------------------------------------

    public function test_the_secure_cookie_default_follows_an_https_app_url(): void
    {
        $this->withAppUrl('https://docket.example.com', function (): void {
            $this->assertTrue((require base_path('config/session.php'))['secure']);
        });

        $this->withAppUrl('http://localhost', function (): void {
            $this->assertFalse((require base_path('config/session.php'))['secure']);
        });
    }

    /**
     * Sets APP_URL in every place env() reads it, for the duration of the
     * callback, so the config file above re-evaluates against a known URL.
     */
    private function withAppUrl(string $url, callable $callback): void
    {
        putenv("APP_URL={$url}");
        $_ENV['APP_URL'] = $url;
        $_SERVER['APP_URL'] = $url;

        try {
            $callback();
        } finally {
            putenv('APP_URL');
            unset($_ENV['APP_URL'], $_SERVER['APP_URL']);
        }
    }
}
