<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_can_be_reset_from_the_email_link(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->get('/forgot-password')->assertOk();
        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $this->get('/reset-password/'.$notification->token)->assertOk();
            $this->withSession(['login.id' => $user->id, 'login.remember' => true]);

            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertSessionMissing('login.id')
                ->assertSessionMissing('login.remember')
                ->assertRedirect(route('login'));

            return true;
        });

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
    }
}
