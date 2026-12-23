<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Connections\ConnectionException;
use App\Services\Connections\Field;
use App\Services\Hooks;
use App\Services\Sync\BaseDestination;
use App\Services\Sync\HighlightDestination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A new outside service is one module: its card, saving, encryption and
 * testing come from what it declares.
 *
 * @since 0.23.0
 */
class ConnectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);
    }

    /**
     * @since 0.23.0
     */
    public function test_a_destination_added_through_the_hook_gets_a_card_and_is_sent_to(): void
    {
        app(Hooks::class)->addFilter('docket.highlight.destinations', fn (array $destinations): array => $destinations + ['fake' => app(FakeDestination::class)]);
        $this->get(route('settings.show', 'sync'))->assertOk()->assertSee('Fake notes')->assertSee('Fake key');

        $this->put(route('highlights.connect', 'fake'), ['secret' => ['key' => 'wrong']])->assertSessionHasErrors(['connection' => 'The key was refused.'], errorBag: 'connection-fake');
        $this->assertNull(app(FakeDestination::class)->value('key'));
        $this->assertNull(session()->getOldInput('secret'));

        $this->put(route('highlights.connect', 'fake'), ['secret' => ['key' => 'good-key']])->assertSessionHasNoErrors();
        $this->assertSame('good-key', app(FakeDestination::class)->value('key'));
        $this->assertStringNotContainsString('good-key', (string) json_encode(Setting::query()->get()->toArray()));
        $this->get(route('settings.show', 'sync'))->assertDontSee('good-key')->assertSee('Replace fake key');

        $this->post(route('sync.now'));
        $this->get(route('settings.show', 'sync'))->assertSee('2 sent.');

        $this->delete(route('highlights.disconnect', 'fake'));
        $this->assertNull(app(FakeDestination::class)->value('key'));
        $this->put(route('highlights.connect', 'nothing'))->assertNotFound();
    }

    /**
     * @since 0.23.0
     */
    public function test_the_password_is_asked_for_before_a_key_can_be_typed(): void
    {
        $this->withSession(['auth.password_confirmed_at' => 0]);
        $unlock = route('connections.unlock', ['kind' => 'highlights', 'connection' => 'readwise']);

        $this->get(route('settings.show', 'sync'))->assertOk()->assertSee($unlock)->assertDontSee('name="secret[token]"', false);
        $this->get($unlock)->assertRedirect(route('password.confirm'));
        $this->post(route('password.confirm'), ['password' => 'password'])->assertRedirect($unlock);
        $this->get($unlock)->assertRedirect(route('settings.show', 'sync').'#connection-readwise')->assertSessionHas('connection', 'readwise');
        $this->get(route('settings.show', 'sync'))->assertSee('name="secret[token]"', false)->assertDontSee($unlock);
    }

    /**
     * @since 0.23.0
     */
    public function test_backup_and_kindle_forms_wait_for_the_password(): void
    {
        foreach (['backups' => 'name="bucket"', 'kindle' => 'name="kindle_email"'] as $section => $field) {
            $this->withSession(['auth.password_confirmed_at' => 0]);
            $unlock = route('settings.unlock', $section);

            $this->get(route('settings.show', $section))->assertOk()->assertSee($unlock)->assertDontSee($field, false);
            $this->get($unlock)->assertRedirect(route('password.confirm'));
            // Said once, by the layout.
            $page = $this->followingRedirects()->put(route($section === 'kindle' ? 'kindle.update' : 'settings.backups.update'))->getContent();
            $this->assertSame(1, substr_count((string) $page, 'then submit the form again'));
            $this->post(route('password.confirm'), ['password' => 'password']);
            $this->get($unlock)->assertRedirect(route('settings.show', $section));
            $this->get(route('settings.show', $section))->assertSee($field, false);
        }
    }
}

class FakeDestination extends BaseDestination implements HighlightDestination
{
    public function id(): string
    {
        return 'fake';
    }

    public function name(): string
    {
        return 'Fake notes';
    }

    public function description(): string
    {
        return 'For tests.';
    }

    public function fields(): array
    {
        return [Field::secret('key', 'Fake key')];
    }

    public function check(array $values): array
    {
        return $values['key'] === 'good-key' ? $values : throw new ConnectionException('The key was refused.');
    }

    public function run(int $deadline): array
    {
        return [2, 0];
    }
}
