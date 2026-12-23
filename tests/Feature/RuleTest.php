<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Rule;
use App\Models\User;
use App\Services\ImportResult;
use App\Services\InstallationResetter;
use App\Services\ItemSaver;
use App\Services\Restore\SectionRestorer;
use App\Services\Rules;
use App\Support\UsageLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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
     * @since 0.23.0
     */
    public function test_the_stricter_rule_limit_wins_on_the_form_and_on_restore(): void
    {
        config(['docket.rules.max' => 1]);
        $rule = fn (string $value): array => ['field' => 'title', 'value' => $value, 'tag' => 't'];

        $this->post('/rules', $rule('a'))->assertSessionHasNoErrors();
        $this->post('/rules', $rule('b'))->assertSessionHasErrors('value');

        $result = new ImportResult();
        app(SectionRestorer::class)->restore(['rules' => [$rule('a'), $rule('c')]], $result);
        $this->assertSame([1, 1], [Rule::query()->count(), $result->rulesSkipped]);

        // Plan limits apply to hosted libraries only.
        config(['docket.rules.max' => 100, 'docket.hosted' => true, 'docket.hosted_features' => ['rules']]);
        $this->app->instance(UsageLimits::class, new UsageLimits(rules: 0));
        $this->post('/rules', $rule('d'))->assertSessionHasErrors('value');
        $this->assertSame(1, Rule::query()->count());
    }
}
