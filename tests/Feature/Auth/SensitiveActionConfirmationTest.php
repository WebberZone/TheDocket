<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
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
            'settings page' => ['get', '/settings'],
            'tools page' => ['get', '/tools'],
            'profile page' => ['get', '/profile'],
            'CSV export' => ['get', '/export/csv'],
            'JSON export' => ['get', '/export/json'],
            'API token' => ['post', '/settings/tokens'],
            'release install' => ['post', '/tools/updates/install'],
            'maintenance tool' => ['post', '/tools/migrate'],
            'cron token' => ['post', '/settings/cron-token'],
            'backup credentials' => ['put', '/settings/backups'],
            'mail credentials' => ['put', '/settings/mail'],
            'profile change' => ['patch', '/profile'],
        ];
    }

    #[DataProvider('guardedRoutes')]
    public function test_a_session_without_a_recent_password_confirmation_is_stopped(string $method, string $uri): void
    {
        $this->be(User::factory()->create());

        $this->call(strtoupper($method), $uri, ['name' => 'Laptop'])
            ->assertRedirect(route('password.confirm'));
    }

    public function test_a_stopped_form_returns_to_its_page_after_confirming_and_nothing_was_done(): void
    {
        $user = User::factory()->create();
        $this->be($user);

        $this->from('/settings')
            ->post('/settings/tokens', ['name' => 'Laptop'])
            ->assertRedirect(route('password.confirm'))
            ->assertSessionHas('status', 'Confirm your password, then submit the form again.');

        $this->assertSame(0, $user->tokens()->count());

        $this->post('/confirm-password', ['password' => 'password'])
            ->assertRedirect('/settings');

        $this->post('/settings/tokens', ['name' => 'Laptop'])->assertRedirect(route('settings.edit'));
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_a_page_returns_to_itself_after_confirming(): void
    {
        $this->be(User::factory()->create());

        $this->get('/tools')->assertRedirect(route('password.confirm'));

        $this->post('/confirm-password', ['password' => 'password'])
            ->assertRedirect('/tools');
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

    public function test_everyday_reading_needs_no_confirmation(): void
    {
        $this->be(User::factory()->create());

        $this->get('/unread')->assertOk();
        $this->get('/import')->assertOk();
    }
}
