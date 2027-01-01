<?php

namespace Tests\Unit;

use App\Services\Extraction\ArticleExtractor;
use App\Services\HtmlSanitiser;
use Tests\TestCase;

class ArticleExtractorTest extends TestCase
{
    public function test_link_heavy_homepage_is_not_saved_as_a_whole_article(): void
    {
        $sections = '';
        for ($index = 1; $index <= 20; $index++) {
            $sections .= '<section><h2>Plugin solution '.$index.'</h2><a href="/plugins/'.$index.'">'.str_repeat('Useful plugin details for website owners. ', 2).'</a></section>';
        }
        $html = '<!doctype html><html><head><title>WebberZone</title><meta name="description" content="WordPress plugins for publishers"></head><body><main><h1>WebberZone</h1>'.$sections.'</main></body></html>';

        $article = (new ArticleExtractor())->extract($html, 'https://webberzone.com/');

        $this->assertNull($article->html);
        $this->assertSame('WordPress plugins for publishers', $article->excerpt);
    }

    public function test_lazy_loaded_pictures_are_kept_on_both_extraction_paths(): void
    {
        $readability = $this->saved('lazy-images.html');

        $this->assertStringContainsString('src="https://cdn.example.com/admin-1024x682.webp"', $readability);
        $this->assertStringContainsString('src="https://cdn.example.com/licensing-1024x682.webp"', $readability);
        $this->assertStringNotContainsString('data:', $readability);

        $semantic = $this->saved('lazy-semantic.html');

        foreach (['harbor.jpg', 'bridge.jpg', 'tower.jpg', 'quay,w_1600.jpg', 'pier.jpg', 'dock.jpg', 'matomo-dashboard.png'] as $name) {
            $this->assertSame(1, substr_count($semantic, '/photos/'.$name.'"'), $name);
        }
        $this->assertStringContainsString('/photos/mole.jpg?w', $semantic);
        // Eight photos and no tracking pixel.
        $this->assertSame(8, substr_count($semantic, '<img'));
        $this->assertSame(2, substr_count($semantic, '<a href="https://example.com/post"'));
        $this->assertSame(1, substr_count($semantic, '<svg'));
    }

    public function test_charts_are_kept_or_point_to_the_original(): void
    {
        $html = $this->saved('charts.html');

        // A refused legend beside a kept chart adds no note, and a percentage or em size survives.
        $this->assertSame(3, substr_count($html, '<svg'));
        $this->assertStringNotContainsString('<polyline', $html);
        $this->assertStringContainsString('viewBox="0 0 400 200"', $html);
        // Two drawn figures, the group-styled SVG, the labelled canvas, the Datawrapper
        // frame, the Highcharts wrapper, two canvases beside a photo and one pair of
        // layered canvases in a wrapper Readability would discard.
        $this->assertSame(9, substr_count($html, '<a href="https://example.com/post"'));
        $this->assertSame(2, substr_count($html, '<table>'));
        $this->assertSame($html, (new HtmlSanitiser())->sanitise($html));
        $this->assertStringNotContainsString('Quarterly', HtmlSanitiser::toText($html));
    }

    public function test_a_chart_note_links_to_the_original_and_is_not_the_excerpt(): void
    {
        $page = '<html><head><title>T</title></head><body><main><article><h2 id="sec">Section</h2><figure><canvas></canvas></figure>'
            .str_repeat('<p>Filler paragraph with enough plain words, commas, and detail to read like part of a real article.</p>', 8)
            .'</article></main></body></html>';

        $article = (new ArticleExtractor())->extract($page, 'https://example.com/post#sec');

        $this->assertStringContainsString('<a href="https://example.com/post">', (string) $article->html);
        $this->assertStringStartsWith('Filler paragraph', (string) $article->excerpt);
    }

    public function test_each_lost_chart_gets_one_note_and_hidden_ones_none(): void
    {
        $text = str_repeat('<p>Filler paragraph with enough plain words, commas, and detail to read like part of a real article.</p>', 4);
        $page = '<html><head><title>T</title></head><body><article>'.$text
            .'<canvas aria-label="Sales"></canvas> <canvas aria-label="Sales overlay"></canvas>'.$text
            .'<canvas aria-label="Costs"></canvas>'.$text
            .'<div style="display:none"><canvas aria-label="Off"></canvas></div><div hidden><canvas aria-label="Off"></canvas></div>'
            .'</article></body></html>';

        $article = (new ArticleExtractor())->extract($page, 'https://example.com/post');

        $this->assertSame(2, substr_count((string) $article->html, '<a href="https://example.com/post"'));
    }

    public function test_kept_charts_draw_the_same_and_survive_a_second_pass(): void
    {
        $sanitiser = new HtmlSanitiser();

        foreach (['width="100%" height="24" viewBox="0 0 600 24"', 'width="20em" viewBox="0 0 40 40"'] as $size) {
            $once = $sanitiser->sanitise('<figure><svg '.$size.'><rect width="9" height="9"/></svg></figure>');

            $this->assertStringContainsString('<rect', $once, $size);
            $this->assertSame($once, $sanitiser->sanitise($once), $size);
        }

        // Painted by the page's CSS, these would come out as solid shapes.
        foreach ([
            '<svg viewBox="0 0 200 100" role="img"><polyline class="line" stroke="#000" points="0,0 9,9"/></svg>',
            '<svg viewBox="0 0 200 100" role="img"><polyline style="fill:none" stroke="#000" points="0,0 9,9"/></svg>',
            '<svg viewBox="0 0 200 100" role="img"><g class="line"><path d="M0 0L9 9"/></g></svg>',
            '<svg viewBox="0 0 200 100" role="img" class="chart"><path d="M0 0L9 9" stroke="#000"/></svg>',
            '<svg viewBox="0 0 200 100" role="img"><path d="M0 0L9 9" stroke="#000"/></svg>',
        ] as $styled) {
            $this->assertSame('', $sanitiser->sanitise($styled), $styled);
        }

        // Transparent only until it fades in.
        $this->assertStringContainsString('<rect', $sanitiser->sanitise('<figure><svg viewBox="0 0 200 100" style="opacity:0" opacity="0"><rect width="9" height="9" fill="#000"/></svg></figure>'));
    }

    public function test_hostile_inline_svg_cannot_carry_anything_active(): void
    {
        $hostile = '<figure><svg viewBox="0 0 200 100" onload="alert(1)" style="x:y" id="a" class="b">'
            .'<script>alert(2)</script><a href="javascript:alert(3)"><rect width="9" height="9" onclick="alert(4)" fill="red"/></a>'
            .'<animate attributeName="href" values="javascript:alert(5)"/><set attributeName="onmouseover" to="alert(6)"/>'
            .'<text x="1" y="9" font-family="&quot;&gt;&lt;img src=x onerror=alert(7)&gt;">&lt;script&gt;alert(8)&lt;/script&gt;</text></svg></figure>'
            .'<figure><svg viewBox="0 0 200 100"><rect width="9" height="9" fill="\75rl(https://evil.test/a)"/></svg></figure>'
            .'<figure><svg viewBox="0 0 200 100"><foreignObject><img src="x" onerror="alert(9)"></foreignObject></svg></figure>'
            .'<figure><svg viewBox="0 0 200 100"><use href="https://evil.test/a.svg#x"/></svg></figure>'
            .'<p><a href="https://example.com/" title="<svg viewBox=&quot;0 0 9 9&quot;>">kept</a></p>'
            .'<p>Before</p><svg viewBox="0 0 200 100" role="img"><rect width="9" height="9">';

        $clean = (new HtmlSanitiser())->sanitise($hostile);

        // The first figure's drawing and the unclosed one; the rest are refused.
        $this->assertSame(2, preg_match_all('/<svg\b[^>]*>.*?<\/svg>/s', $clean, $drawings));
        $this->assertDoesNotMatchRegularExpression('/\son\w+=|<script|href|style=|class=|\sid=|url\(|evil/i', $drawings[0][0]);
        $this->assertDoesNotMatchRegularExpression('/<(script|animate|set|foreignObject|use|img)\b|javascript:|evil\.test|<[^>]+\son\w+=/i', $clean);
        $this->assertStringContainsString('Before', $clean);
        $this->assertSame($clean, (new HtmlSanitiser())->sanitise($clean));
    }

    private function saved(string $fixture): string
    {
        $article = (new ArticleExtractor())->extract((string) file_get_contents(base_path('tests/Fixtures/'.$fixture)), 'https://example.com/post');

        return (new HtmlSanitiser())->sanitise((string) $article->html);
    }
}
