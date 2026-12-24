<?php

namespace Tests\Feature\Auth;

use App\Models\ReadingList;
use App\Models\User;
use App\Services\Ai\AiSettings;
use App\Services\Ai\Providers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SensitiveActionConfirmationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function guardedRoutes(): array
    {
        return [
            'CSV export' => ['get', '/export/csv'],
            'links export' => ['get', '/export/links'],
            'starting a full export' => ['post', '/export/full'],
            'downloading a full export' => ['get', '/export/full'],
            'API token' => ['post', '/settings/tokens'],
            'content reset' => ['post', '/tools/reset/content'],
            'backup credentials' => ['put', '/settings/backups'],
            'mail credentials' => ['put', '/connections/mail/smtp'],
            'removing backups' => ['delete', '/settings/backups'],
            'resetting mail' => ['delete', '/connections/mail/smtp'],
        ];
    }

    public function test_a_session_without_a_recent_password_confirmation_is_stopped(): void
    {
        foreach (self::guardedRoutes() as $case => [$method, $uri]) {
            $this->be(User::factory()->create());

            $this->call(strtoupper($method), $uri, ['name' => 'Laptop'])
                ->assertRedirect(route('password.confirm'));
        }
    }

    /**
     * @since 0.23.2
     */
    public function test_choosing_a_model_and_turning_sharing_off_ask_for_no_password(): void
    {
        $this->be(User::factory()->create());
        $list = ReadingList::query()->create(['name' => 'Trip']);

        $provider = app(Providers::class)->find('openrouter');
        $provider?->save(['key' => 'key']);
        $this->put('/ai', ['provider' => 'openrouter', 'model' => 'a/b'])->assertRedirect(route('settings.show', 'ai'))->assertSessionHasNoErrors();
        $this->assertSame('a/b', app(AiSettings::class)->model());

        foreach (['lists.unshare', 'lists.unfeed'] as $name) {
            $this->assertNotSame(route('password.confirm'), $this->delete(route($name, $list))->assertRedirect()->headers->get('Location'));
        }
    }

    public function test_a_stopped_form_returns_to_its_page_after_confirming_and_nothing_was_done(): void
    {
        $user = User::factory()->create();
        $this->be($user);

        $this->from('/settings/security')
            ->post('/settings/tokens', ['name' => 'Laptop'])
            ->assertRedirect(route('password.confirm'))
            ->assertSessionHas('status', 'Confirm your password, then submit the form again.');

        $this->assertSame(0, $user->tokens()->count());

        $this->post('/confirm-password', ['password' => 'password'])
            ->assertRedirect('/settings/security');

        $this->post('/settings/tokens', ['name' => 'Laptop'])->assertRedirect('/settings/security');
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_a_stopped_form_never_returns_to_another_site(): void
    {
        $this->be(User::factory()->create());

        $this->from('https://evil.example/form')
            ->post('/settings/tokens', ['name' => 'Laptop'])
            ->assertRedirect(route('password.confirm'));

        $this->post('/confirm-password', ['password' => 'password'])
            ->assertRedirect(route('items.index'));
    }

    public function test_password_confirmation_attempts_are_throttled(): void
    {
        $this->be(User::factory()->create());

        foreach (range(1, 6) as $attempt) {
            $this->post('/confirm-password', ['password' => 'wrong'])->assertSessionHasErrors('password');
        }

        $this->post('/confirm-password', ['password' => 'password'])->assertTooManyRequests();
    }

    public function test_changing_the_email_needs_the_current_password(): void
    {
        $user = User::factory()->create();
        $this->be($user);

        $this->patch('/profile', ['name' => $user->name, 'email' => 'taken-over@example.com'])
            ->assertSessionHasErrors(['current_password' => 'Enter your current password to change your email address.']);
        $this->patch('/profile', ['name' => $user->name, 'email' => 'taken-over@example.com', 'current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');
        $this->assertNotSame('taken-over@example.com', $user->fresh()->email);

        $this->patch('/profile', ['name' => $user->name, 'email' => 'new@example.com', 'current_password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertSame('new@example.com', $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);
    }
}
