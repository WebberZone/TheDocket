<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\User;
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
     * @since 0.22.0
     */
    public function test_everything_covers_highlighted_articles_outside_the_trash(): void
    {
        Item::factory()->create(['title' => 'Plain']);
        Item::factory()->create(['title' => 'Kept'])->addHighlight(['quote' => 'kept quote']);
        $trashed = Item::factory()->create(['title' => 'Binned']);
        $trashed->addHighlight(['quote' => 'binned quote']);
        $trashed->delete();

        $this->withSession(['auth.password_confirmed_at' => time()]);
        $content = $this->get(route('export.highlights'))->assertOk()->streamedContent();

        $this->assertStringContainsString("# Kept\n", $content);
        $this->assertStringContainsString('> kept quote', $content);
        $this->assertStringNotContainsString('Plain', $content);
        $this->assertStringNotContainsString('binned', $content);
    }

    /**
     * @since 0.22.0
     */
    public function test_an_article_without_highlights_has_no_download(): void
    {
        $this->get(route('items.highlights.export', Item::factory()->create()))->assertNotFound();
    }
}
