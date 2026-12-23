<?php

namespace Tests\Feature;

use App\Enums\ItemStatus;
use App\Models\Item;
use App\Models\User;
use App\Services\Digest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Tests\TestCase;

/**
 * The daily digest.
 *
 * @since 0.22.0
 */
class DigestTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(9, 0));
        $this->actingAs(User::factory()->create(['email' => 'owner@example.com']));
    }

    private function sent(): int
    {
        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        return $transport->messages()->count();
    }

    /**
     * @since 0.22.0
     */
    public function test_at_most_one_email_a_day_and_none_with_nothing_to_read(): void
    {
        $digest = app(Digest::class);
        $this->put('/digest', ['mode' => 'oldest']);
        $item = Item::factory()->create(['title' => 'https://pdf.invalid/abc', 'url' => 'https://pdf.invalid/abc', 'normalized_url' => 'https://pdf.invalid/abc']);
        $this->assertFalse($digest->sendDue());

        $this->put('/digest', ['mode' => 'oldest', 'email' => '1']);
        $item->update(['status' => ItemStatus::Archived]);
        $this->assertFalse($digest->sendDue());
        $item->update(['status' => ItemStatus::Unread]);
        $this->travelTo(now()->setTime(5, 0));
        $this->assertFalse($digest->sendDue());
        $this->travelTo(now()->setTime(9, 0));

        $this->assertTrue($digest->sendDue());
        $this->assertFalse($digest->sendDue());
        $this->assertSame(1, $this->sent());
        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $body = quoted_printable_decode((string) $transport->messages()->first()?->toString());
        $this->assertStringContainsString(route('items.show', $item), $body);
        $this->assertStringNotContainsString('.invalid', $body);

        $this->travel(1)->days();
        $this->assertTrue($digest->sendDue());
    }
}
