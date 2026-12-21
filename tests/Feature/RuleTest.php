<?php

namespace Tests\Feature;

use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Rule;
use App\Models\User;
use App\Services\Import\ImportRows;
use App\Services\InstallationResetter;
use App\Services\ItemSaver;
use App\Services\PocketImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Rules that tag or file links.
 *
 * @since 0.22.0
 */
class RuleTest extends TestCase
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
    public function test_rules_run_on_save_and_on_the_fetched_title(): void
    {
        Http::fake(['*' => Http::response('<html><head><title>Sourdough at home</title></head><body><article><p>'.str_repeat('Bread is good. ', 60).'</p></article></body></html>', 200, ['Content-Type' => 'text/html'])]);
        $list = ReadingList::query()->create(['name' => 'Kitchen']);
        $this->post('/rules', ['field' => 'domain', 'value' => 'https://www.Example.com/x', 'tag' => 'food'])->assertSessionHasNoErrors();
        $this->post('/rules', ['field' => 'title', 'value' => 'SOURDOUGH', 'reading_list_id' => $list->id])->assertSessionHasNoErrors();
        $this->post('/rules', ['field' => 'url', 'value' => '/nothing', 'tag' => 'no'])->assertSessionHasNoErrors();
        $this->assertSame('example.com', Rule::query()->firstOrFail()->value);

        $item = app(ItemSaver::class)->save('https://blog.example.com/bread')->item;

        $this->assertSame(['food'], $item->tags()->pluck('name')->all());
        $this->assertSame(['Kitchen'], $item->readingLists()->pluck('name')->all());

        $other = app(ItemSaver::class)->save('https://notexample.com/a')->item;
        $this->assertSame([], $other->tags()->pluck('name')->all());
    }

    /**
     * @since 0.22.0
     */
    public function test_a_rule_applies_to_saved_links_and_to_imports(): void
    {
        Queue::fake([FetchItemContent::class]);
        $item = Item::factory()->create(['url' => 'https://example.com/a']);
        $trashed = Item::factory()->create(['url' => 'https://example.com/b']);
        $trashed->delete();
        $rule = Rule::query()->create(['field' => 'domain', 'value' => 'example.com', 'tag' => 'old']);

        $this->post(route('rules.apply', $rule))->assertSessionHas('status', 'Applied to 1 saved link.');
        $this->assertSame(['old'], $item->tags()->pluck('name')->all());
        $this->assertSame([], $trashed->tags()->pluck('name')->all());
        $this->get('/rules')->assertOk()->assertSee('example.com');

        $path = (string) tempnam(sys_get_temp_dir(), 'rows');
        $rows = new ImportRows($path);
        $rows->add(['url' => 'https://example.com/imported']);
        $rows->close();
        app(PocketImporter::class)->import($path);
        unlink($path);

        $this->assertSame(['old'], Item::query()->where('url', 'https://example.com/imported')->firstOrFail()->tags()->pluck('name')->all());
    }

    /**
     * @since 0.22.0
     */
    public function test_a_rule_needs_an_action_and_goes_with_its_list_or_a_reset(): void
    {
        Storage::fake('local');
        $this->post('/rules', ['field' => 'title', 'value' => 'x'])->assertSessionHasErrors('tag');
        $list = ReadingList::query()->create(['name' => 'L']);
        Rule::query()->create(['field' => 'title', 'value' => 'x', 'reading_list_id' => $list->id]);
        $list->delete();
        $this->assertSame(0, Rule::query()->count());

        Rule::query()->create(['field' => 'title', 'value' => 'x', 'tag' => 't']);
        app(InstallationResetter::class)->resetContent();
        $this->assertSame(0, Rule::query()->count());
    }
}
