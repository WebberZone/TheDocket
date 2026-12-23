<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\BackupNotifiable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackupNotifiableTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_falls_back_to_the_owner_email_in_the_database(): void
    {
        User::factory()->create(['email' => 'owner@example.com']);

        $this->assertSame('owner@example.com', app(BackupNotifiable::class)->email());
    }
}
