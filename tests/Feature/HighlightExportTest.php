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
}
