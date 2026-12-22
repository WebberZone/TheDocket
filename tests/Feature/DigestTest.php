<?php

namespace Tests\Feature;

use App\Enums\ItemStatus;
use App\Models\Item;
use App\Models\Tag;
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
    public function test_the_dashboard_picks_oldest_shortest_or_from_a_tag(): void
    {
        $old = Item::factory()->create(['title' => 'Old long', 'added_at' => now()->subYear(), 'reading_time' => 30]);
        $short = Item::factory()->create(['title' => 'New short', 'reading_time' => 2]);
        Item::factory()->create(['title' => 'Read', 'status' => ItemStatus::Archived, 'added_at' => now()->subYears(2)]);
        $tag = Tag::factory()->create();
        $short->tags()->attach($tag);
        $digest = app(Digest::class);
        $titles = fn (): array => $digest->picks()->pluck('title')->all();

        $this->assertSame([], $titles());
        $this->get(route('dashboard'))->assertSee('Set up a daily pick');
        $this->put('/digest', ['mode' => 'oldest'])->assertSessionHasNoErrors();
        $this->assertSame([$old->title, $short->title], $titles());
        $this->put('/digest', ['mode' => 'shortest']);
        $this->assertSame([$short->title, $old->title], $titles());
        $this->put('/digest', ['mode' => 'tag'])->assertSessionHasErrors('tag_id');
        $this->put('/digest', ['mode' => 'tag', 'tag_id' => $tag->id]);
        $this->assertSame([$short->title], $titles());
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

    /**
     * @since 0.22.0
     */
    public function test_hosted_libraries_get_no_email_unless_turned_on(): void
    {
        config(['docket.hosted' => true]);
        Item::factory()->create();
        $this->put('/digest', ['mode' => 'oldest', 'email' => '1']);

        $this->assertFalse(app(Digest::class)->preferences()['email']);
        $this->assertFalse(app(Digest::class)->sendDue());
        $this->get(route('dashboard'))->assertDontSee('Email it to me');
    }

    /**
     * @since 0.22.0
     */
    public function test_the_owner_is_told_when_the_email_cannot_be_sent(): void
    {
        config(['mail.default' => 'log']);

        $this->put('/digest', ['mode' => 'oldest', 'email' => '1'])
            ->assertSessionHas('status', 'Daily digest saved. Outgoing email is not set up, so no email is sent until it is.');

        $this->assertTrue(app(Digest::class)->preferences()['email']);
        $this->get(route('dashboard'))->assertSee('Outgoing email is not set up, so no digest email is sent');
    }

    /**
     * @since 0.22.0
     */
    public function test_a_deleted_digest_tag_is_pointed_out(): void
    {
        $tag = Tag::factory()->create();
        $this->put('/digest', ['mode' => 'tag', 'tag_id' => $tag->id]);
        $tag->delete();

        $this->get(route('dashboard'))->assertSee('no longer exists')->assertDontSee('Nothing unread to suggest.');
    }
}
