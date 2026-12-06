<?php

namespace Tests\Unit;

use App\Services\Extraction\ArticleExtractor;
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

    public function test_semantic_main_is_used_when_readability_selects_the_site_footer(): void
    {
        $main = '<main><article><h1>WebberZone plugins</h1><p>'.str_repeat('Explore our WordPress plugins and tools for publishers. ', 30).'</p><a href="/about">About our products</a></article></main>';
        $footer = '<footer><p>Copyright © 2004-2026. WebberZone. A Beyond Develop Ltd brand. All rights reserved.</p><a href="https://beyonddevelop.com/">Opens in a new window</a></footer>';
        $html = '<!doctype html><html><head><title>WebberZone</title></head><body>'.$main.$footer.'</body></html>';

        $article = (new ArticleExtractor())->extract($html, 'https://webberzone.com/');

        $this->assertStringContainsString('Explore our WordPress plugins', (string) $article->html);
        $this->assertStringNotContainsString('Beyond Develop', (string) $article->html);
        $this->assertStringNotContainsString('Opens in a new window', (string) $article->html);
        $this->assertStringContainsString('href="https://webberzone.com/about"', (string) $article->html);
    }

    public function test_homepage_does_not_borrow_a_linked_article_date_from_a_time_element(): void
    {
        $html = '<html><head><title>Site home</title></head><body><main><p>Welcome to the site.</p></main><time datetime="2026-01-02">2 January</time></body></html>';

        $article = (new ArticleExtractor())->extract($html, 'https://example.com/');

        $this->assertNull($article->publishedAt);
    }
}
