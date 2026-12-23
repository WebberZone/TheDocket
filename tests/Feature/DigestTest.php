<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\ItemStatus;
use App\Models\Item;
use App\Models\User;
use App\Services\DailyEmail;
use App\Services\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * The daily email: reminders that are due and the daily digest.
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
        app(Features::class)->set(Feature::Digest, true);
        $this->actingAs(User::factory()->create(['email' => 'owner@example.com']));
    }

    /**
     * @return list<Email>
     */
    private function sent(): array
    {
        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        return array_values($transport->messages()->map(fn ($message) => $message->getOriginalMessage())->all());
    }

    /**
     * @since 0.22.0
     */
    public function test_at_most_one_email_a_day_and_none_with_nothing_to_read(): void
    {
        $email = app(DailyEmail::class);
        $this->put('/digest', ['mode' => 'oldest']);
        $item = Item::factory()->create(['title' => 'https://pdf.invalid/abc', 'url' => 'https://pdf.invalid/abc', 'normalized_url' => 'https://pdf.invalid/abc']);
        $this->assertFalse($email->sendDue());

        $this->put('/digest', ['mode' => 'oldest', 'email' => '1', 'hour' => '8']);
        $item->update(['status' => ItemStatus::Archived]);
        $this->assertFalse($email->sendDue());
        $item->update(['status' => ItemStatus::Unread]);
        $this->travelTo(now()->setTime(7, 0));
        $this->assertFalse($email->sendDue());
        $this->travelTo(now()->setTime(9, 0));

        $this->assertTrue($email->sendDue());
        $this->assertFalse($email->sendDue());
        $this->assertCount(1, $this->sent());
        $message = $this->sent()[0];
        foreach ([(string) $message->getHtmlBody(), (string) $message->getTextBody()] as $body) {
            $this->assertStringContainsString(route('items.show', $item), $body);
            $this->assertStringNotContainsString('.invalid', $body);
        }

        $this->travel(1)->days();
        $this->assertTrue($email->sendDue());
    }

    /**
     * @since 0.23.0
     */
    public function test_a_reminder_is_emailed_once_in_the_same_message_as_the_digest(): void
    {
        $email = app(DailyEmail::class);
        $reminder = Item::factory()->create(['title' => 'Tom & <Jerry>']);
        $reminder->forceFill(['remind_on' => today()->toDateString()])->save();
        $trashed = Item::factory()->create(['title' => 'Gone']);
        $trashed->forceFill(['remind_on' => today()->toDateString()])->save();
        $trashed->delete();
        // Off until it is asked for.
        $this->assertFalse($email->sendDue());

        $this->put('/reminders/email', ['reminders' => '1', 'hour' => '7'])->assertSessionHasNoErrors();
        $this->put('/digest', ['mode' => 'oldest', 'email' => '1']);
        $pick = Item::factory()->create(['title' => 'Pick me']);
        $updated = $reminder->refresh()->updated_at;

        $this->assertTrue($email->sendDue());
        $this->assertSame('1 reminder and 1 link to read', $this->sent()[0]->getSubject());
        $this->assertStringContainsString('Tom &amp; &lt;Jerry&gt;', (string) $this->sent()[0]->getHtmlBody());
        $this->assertStringContainsString('Tom & <Jerry>', (string) $this->sent()[0]->getTextBody());
        $this->assertStringNotContainsString('Gone', (string) $this->sent()[0]->getTextBody());
        $this->assertNotNull($reminder->refresh()->reminder_emailed_at);
        $this->assertEquals($updated, $reminder->updated_at);

        // Not again, until the day is changed.
        app(Features::class)->set(Feature::Digest, false);
        $this->travel(1)->days();
        $this->assertFalse($email->sendDue());
        $this->put(route('items.remind', $reminder), ['remind_on' => today()->toDateString()]);
        $this->assertNull($reminder->refresh()->reminder_emailed_at);
        $this->assertTrue($email->sendDue());
        $this->assertSame('1 reminder', $this->sent()[1]->getSubject());
        $this->assertStringNotContainsString('Pick me', (string) $this->sent()[1]->getTextBody());

        // Past twenty they are counted, and all of them are done with.
        $this->travel(1)->days();
        Item::factory()->count(23)->create()->each(fn (Item $item) => $item->forceFill(['remind_on' => today()->toDateString()])->save());
        $this->assertTrue($email->sendDue());
        $this->assertStringContainsString('and 3 more', (string) $this->sent()[2]->getTextBody());
        $this->assertSame(0, Item::dueReminders()->whereNull('reminder_emailed_at')->count());
        $this->assertNull($pick->refresh()->reminder_emailed_at);

        // A send that fails leaves the reminder for tomorrow.
        $this->travel(1)->days();
        $pick->forceFill(['remind_on' => today()->toDateString()])->save();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $this->assertFalse($email->sendDue());
        $this->assertNull($pick->refresh()->reminder_emailed_at);
    }
}
