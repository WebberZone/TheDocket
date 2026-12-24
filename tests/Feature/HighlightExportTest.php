<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Models\Item;
use App\Models\User;
use App\Services\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Markdown downloads of highlights.
 *
 * @since 0.22.0
 */
class HighlightExportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    /**
     * @since 0.22.0
     */
    public function test_one_article_is_escaped_markdown(): void
    {
        $item = Item::factory()->create([
            'url' => 'https://example.com/a b<c>',
            'title' => "A *bold* [link](x) <script>\n# not a heading",
            'added_at' => '2026-05-06 10:00:00',
        ]);
        $item->addHighlight(['quote' => "- not a list\n\n    <b>not html</b>\n1. nor this", 'note' => '![img](http://x) `code` ==mark==']);

        $response = $this->get(route('items.highlights.export', $item))->assertOk();

        $this->assertStringContainsString('.md', (string) $response->headers->get('content-disposition'));
        $this->assertSame(implode("\n", [
            '# A \*bold\* \[link\](x) \<script\> \# not a heading',
            '',
            '- URL: <https://example.com/a%20b%3Cc%3E>',
            '- Saved: 2026-05-06',
            '',
            '> \- not a list',
            '>',
            '> \<b\>not html\</b\>',
            '> 1\. nor this',
            '',
            '!\[img\](http://x) \`code\` \=\=mark\=\=',
            '',
            '',
        ]), $response->streamedContent());
    }

    /**
     * @since 0.23.0
     */
    public function test_a_note_is_downloaded_and_listed_without_any_highlight(): void
    {
        $user = User::query()->firstOrFail();
        $token = $user->createToken('vault', ['highlights:read'])->plainTextToken;
        $item = Item::factory()->create([
            'url' => 'https://example.com/a', 'title' => 'Noted', 'added_at' => '2026-05-06 10:00:00',
            'note' => "# mine\n\n<b>too</b>",
        ]);
        $head = ['# Noted', '', '- URL: <https://example.com/a>', '- Saved: 2026-05-06', ''];
        $note = ['## Note', '', '\\# mine', '', '\\<b\\>too\\</b\\>', ''];
        $markdown = implode("\n", [...$head, ...$note])."\n";
        $listed = function () use ($token): array {
            $this->app['auth']->forgetGuards();
            $notes = $this->withToken($token)->getJson('/api/highlights/notes')->assertOk()->json('notes');
            $this->app['auth']->forgetGuards();
            $this->actingAs(User::query()->firstOrFail());

            return array_column($notes, 'markdown');
        };
        $all = fn (): string => $this->withSession(['auth.password_confirmed_at' => time()])->get(route('export.highlights'))->assertOk()->streamedContent();

        $this->assertSame($markdown, $this->get(route('items.highlights.export', $item))->assertOk()->streamedContent());
        $this->assertSame($markdown, $all());
        $this->assertSame([$markdown], $listed());

        $item->addHighlight(['quote' => 'Kept']);
        $this->assertSame(implode("\n", [...$head, ...$note, '## Highlights', '', '> Kept', ''])."\n", $all());

        // While Notes is off, only the highlights count.
        app(Features::class)->set(Feature::Notes, false);
        $this->assertSame(implode("\n", [...$head, '> Kept', ''])."\n", $all());
        $item->highlights()->delete();
        $this->get(route('items.highlights.export', $item))->assertNotFound();
        $this->assertSame(['', []], [$all(), $listed()]);

        app(Features::class)->set(Feature::Notes, true);
        $item->update(['note' => null]);
        $this->get(route('items.highlights.export', $item))->assertNotFound();
        $this->assertSame(['', []], [$all(), $listed()]);
    }
}
