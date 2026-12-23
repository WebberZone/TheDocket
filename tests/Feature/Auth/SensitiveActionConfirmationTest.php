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
            'CSV export' => ['get', '/export/csv'],
            'links export' => ['get', '/export/links'],
            'starting a full export' => ['post', '/export/everything'],
            'downloading a full export' => ['get', '/export/everything'],
            'API token' => ['post', '/settings/tokens'],
            'content reset' => ['post', '/tools/reset/content'],
            'backup credentials' => ['put', '/settings/backups'],
            'mail credentials' => ['put', '/connections/mail/smtp'],
            'removing backups' => ['delete', '/settings/backups'],
            'resetting mail' => ['delete', '/connections/mail/smtp'],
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

    public function test_an_export_returns_to_itself_after_confirming(): void
    {
        $this->be(User::factory()->create());

        $this->get('/export/links')->assertRedirect(route('password.confirm'));

        $this->post('/confirm-password', ['password' => 'password'])
            ->assertRedirect('/export/links');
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

    public function test_settings_tools_and_profile_pages_open_without_confirmation(): void
    {
        $this->be(User::factory()->create());

        $this->get('/settings/reading')->assertOk();
        $this->get('/tools')->assertOk();
        $this->get('/profile')->assertOk();
        $this->patch('/settings', ['per_page' => 30])->assertRedirect('/settings/reading');
        $this->post('/settings/cron-token')->assertRedirect();
    }

    public function test_changing_the_name_needs_no_password(): void
    {
        $user = User::factory()->create();
        $this->be($user);

        $this->patch('/profile', ['name' => 'New Name', 'email' => $user->email])
            ->assertSessionHasNoErrors();

        $this->assertSame('New Name', $user->fresh()->name);
        $this->assertNotNull($user->fresh()->email_verified_at);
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
