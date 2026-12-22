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
use App\Services\Rules;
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
        $this->get(route('settings.show', 'rules'))->assertOk()->assertSee('example.com');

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
        $both = Rule::query()->create(['field' => 'domain', 'value' => 'example.com', 'tag' => 'kept', 'reading_list_id' => $list->id]);
        $this->delete(route('lists.destroy', $list))->assertSessionHas('status', 'List deleted. Your saved links were kept. 2 rules that filed into the deleted list were changed or removed.');
        $this->assertSame([$both->id], Rule::query()->pluck('id')->all());
        $item = Item::factory()->create(['url' => 'https://example.com/a']);
        app(Rules::class)->apply($item);
        $this->assertSame(['kept'], $item->tags()->pluck('name')->all());

        $other = ReadingList::query()->create(['name' => 'M']);
        Rule::query()->create(['field' => 'title', 'value' => 'y', 'reading_list_id' => $other->id]);
        $this->post(route('lists.bulk-destroy'), ['ids' => [$other->id]])->assertSessionHas('status', 'Deleted 1 list. Your saved links were kept. 1 rule that filed into the deleted list was changed or removed.');
        $this->assertSame(1, Rule::query()->count());

        Rule::query()->create(['field' => 'title', 'value' => 'x', 'tag' => 't']);
        app(InstallationResetter::class)->resetContent();
        $this->assertSame(0, Rule::query()->count());
    }

    /**
     * An example link fills in the form; a malformed one is ignored.
     *
     * @since 0.23.0
     */
    public function test_an_example_fills_in_the_rule_form(): void
    {
        $this->get(route('settings.show', ['section' => 'rules', 'field' => 'domain', 'value' => 'youtube.com', 'tag' => 'video']))
            ->assertSee('value="youtube.com"', false)->assertSee('value="video"', false);
        $this->get('/settings/rules?value[]=a')->assertOk();
    }

    /**
     * The message after an action shows on the settings tab it returns to.
     *
     * @since 0.23.0
     */
    public function test_adding_a_rule_reports_back_on_the_settings_tab(): void
    {
        $this->from(route('settings.show', 'rules'))->followingRedirects()
            ->post('/rules', ['field' => 'domain', 'value' => 'example.com', 'tag' => 'x'])
            ->assertOk()->assertSee('Rule added.');
    }
}
