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
}
