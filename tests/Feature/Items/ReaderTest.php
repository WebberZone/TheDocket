<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_reader_shows_the_article_with_its_controls(): void
    {
        $item = Item::factory()->fetched('A quiet paragraph about reading.')->create([
            'title' => 'On reading',
            'url' => 'https://example.com/on-reading',
            'read_progress' => 0.42,
        ]);

        $this->actingAs(User::factory()->create())
            ->get("/items/{$item->id}")
            ->assertOk()
            ->assertSee('On reading')
            ->assertSee('<p>A quiet paragraph about reading.</p>', false)
            ->assertSee('href="https://example.com/on-reading"', false)
            ->assertSee('x-data="reader"', false)
            ->assertSee('data-progress-url="'.route('items.progress', $item).'"', false)
            ->assertSee('data-progress="0.42"', false)
            ->assertSee('Serif')
            ->assertSee('Sepia')
            ->assertSee('Dark')
            ->assertSee('Archive this')
            ->assertSee('<nav aria-label="Primary"', false)
            ->assertSee('<nav aria-label="Mobile primary"', false)
            ->assertSee('aria-label="Toggle navigation menu"', false)
            ->assertSee('aria-current="page"', false);

        $this->assertNotNull($item->refresh()->last_read_at);
    }
}
