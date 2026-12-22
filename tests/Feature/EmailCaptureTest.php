<?php

namespace Tests\Feature;

use App\Enums\ItemSource;
use App\Jobs\FetchItemContent;
use App\Models\EmailCapture;
use App\Models\Item;
use App\Models\User;
use App\Services\Email\EmailInbox;
use App\Services\Email\MimeMessage;
use App\Services\Exporter;
use App\Services\Extraction\ArticleExtractor;
use App\Services\Fetching\SafeHttpClient;
use App\Services\HtmlSanitiser;
use App\Services\ImageLocaliser;
use App\Services\Import\DocketJsonConverter;
use App\Services\Import\ImportRows;
use App\Services\ImportResult;
use App\Services\InstallationResetter;
use App\Services\MediaIndex;
use App\Services\PocketImporter;
use App\Services\ScreenshotDispatcher;
use App\Services\Settings;
use App\Services\ThumbnailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Email capture: who is accepted, what is held, and what approval saves.
 *
 * @since 0.22.0
 */
class EmailCaptureTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'mx.cloudflare.net; dkim=pass header.d=example.com; dmarc=pass header.from=example.com';

    private EmailInbox $inbox;

    private string $token;

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->inbox = app(EmailInbox::class);
        $this->inbox->configure(true, 'save@inbox.example.net', '');
        $this->token = $this->inbox->newToken();
        $this->inbox->addSender('Me@Example.com');
        $this->inbox->verify('me@example.com');
    }

    /**
     * @since 0.22.0
     *
     * @param  list<string>  $headers
     */
    private function mail(string $body, array $headers = [], string $subject = 'A link', string $auth = self::PASS, string $from = 'Me <me@example.com>', string $id = '1'): string
    {
        return implode("\r\n", [
            'Authentication-Results: '.$auth, "From: {$from}", 'To: save@inbox.example.net',
            "Subject: {$subject}", "Message-ID: <{$id}@example.com>", ...$headers, '', $body,
        ]);
    }

    /**
     * @since 0.22.0
     */
    private function deliver(string $raw, ?string $token = null, string $to = 'save@inbox.example.net'): TestResponse
    {
        return $this->call('POST', '/api/email', [], [], [], [
            'CONTENT_TYPE' => 'message/rfc822',
            'HTTP_AUTHORIZATION' => 'Bearer '.($token ?? $this->token),
            'HTTP_X_ENVELOPE_TO' => $to,
        ], $raw);
    }

    /**
     * @since 0.22.0
     */
    public function test_a_link_waits_for_approval_then_goes_through_the_normal_save(): void
    {
        $this->deliver($this->mail("Read https://example.org/a?utm_source=x.\r\nhttps://example.org/unsubscribe"))->assertCreated();
        $this->deliver($this->mail('again'))->assertOk()->assertJsonPath('status', 'duplicate');

        $capture = EmailCapture::query()->sole();
        $this->assertCount(1, $capture->links);
        $this->assertNull($capture->html);
        $this->assertSame(0, Item::query()->count());
        Queue::assertNothingPushed();

        $user = User::factory()->create();
        $this->actingAs($user)->get('/email-capture')->assertOk()->assertSee('example.org/a');
        $this->post(route('email.save', $capture), ['links' => [0]])->assertSessionHasNoErrors();

        $this->assertSame('email', Item::query()->sole()->source->value);
        Queue::assertPushed(FetchItemContent::class, 1);
        $this->deliver($this->mail('replay'))->assertOk();
        $this->assertSame(1, EmailCapture::query()->count());
    }

    /**
     * @since 0.22.0
     */
    public function test_a_newsletter_is_saved_from_its_own_html_without_fetching(): void
    {
        $html = '<p>'.str_repeat('Word ', 300).'</p><img src="https://tracker.example/x.gif"><script>alert(1)</script><a href="/tools">in</a><a href="https://example.org/more">More</a>';
        $raw = $this->mail(
            "--b\r\nContent-Type: text/plain\r\n\r\n---------- Forwarded message ---------\r\nFrom: The Weekly <news@weekly.example>\r\n\r\n--b\r\nContent-Type: text/html; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($html))."\r\n--b--\r\n",
            ['Content-Type: multipart/alternative; boundary="b"'],
            'Fwd: =?UTF-8?B?'.base64_encode('Issue №4').'?=',
        );
        $this->deliver($raw)->assertCreated();

        $this->actingAs(User::factory()->create())
            ->post(route('email.save', EmailCapture::query()->sole()), ['article' => '1'])
            ->assertSessionHasNoErrors();

        $item = Item::query()->sole();
        $this->assertSame(['Issue №4', 'The Weekly'], [$item->title, $item->site_name]);
        $this->assertStringNotContainsString('<img', $item->content_html);
        $this->assertStringNotContainsString('alert', $item->content_html);
        $this->assertStringNotContainsString('href="/tools"', $item->content_html);
        Queue::assertNothingPushed();
        (new FetchItemContent($item))->handle(...array_map(app(...), [
            SafeHttpClient::class, ArticleExtractor::class, HtmlSanitiser::class,
            ImageLocaliser::class, ThumbnailService::class, MediaIndex::class, ScreenshotDispatcher::class,
        ]));
        $this->assertStringContainsString('Word', (string) $item->refresh()->content_html);
        $this->get(route('items.show', $item))->assertOk()->assertDontSee('email.invalid/')->assertSee('Received by email.');
    }

    /**
     * @since 0.22.0
     */
    public function test_unproven_senders_and_wrong_recipients_are_dropped(): void
    {
        foreach ([
            $this->mail('x', from: 'other@example.com'),
            $this->mail('x', auth: 'mx.cloudflare.net; dmarc=fail header.from=example.com'),
            $this->mail('x', auth: 'attacker.example; dmarc=pass header.from=example.com'),
            $this->mail('x', auth: 'mx.cloudflare.net; dmarc=pass header.from=example.com.evil.test'),
            // A forged header under the server's name, below its real one.
            $this->mail('x', ['Authentication-Results: '.self::PASS], auth: 'mx.cloudflare.net; dmarc=fail'),
            $this->mail('x', ['From: me@example.com']),
        ] as $raw) {
            $this->deliver($raw)->assertStatus(202);
        }

        $this->deliver($this->mail('x'), to: 'else@inbox.example.net')->assertStatus(202);
        $this->assertSame(0, EmailCapture::query()->count());
        $this->assertStringContainsString('Ignored', $this->inbox->last()['outcome']);
    }

    /**
     * @since 0.22.0
     */
    public function test_a_missing_result_is_refused_and_cloudflares_short_form_accepted(): void
    {
        $unsigned = (string) preg_replace('/^Authentication-Results: [^\r]*\r\n/', '', $this->mail('x', id: '2'));
        $this->deliver($unsigned)->assertStatus(202);
        // SPF alone says nothing about the From address.
        $this->deliver($this->mail('x', auth: 'mx.cloudflare.net; spf=pass', id: '3'))->assertStatus(202);
        $this->assertSame(0, EmailCapture::query()->count());

        $this->deliver($this->mail('x', auth: 'mx.cloudflare.net; spf=pass; dkim=pass; dmarc=pass', id: '4'))->assertCreated();
    }

    /**
     * @since 0.22.0
     */
    public function test_an_address_is_verified_by_its_code(): void
    {
        $this->inbox->addSender('work@example.com');
        $code = $this->inbox->sender('work@example.com')['code'];

        $this->deliver($this->mail('x', from: 'work@example.com'))->assertStatus(202);
        $this->deliver($this->mail('x', subject: $code, from: 'work@example.com'))->assertOk()->assertJsonPath('status', 'verified');

        $this->assertTrue($this->inbox->sender('work@example.com')['verified']);
        $this->assertSame(0, EmailCapture::query()->count());
        $this->deliver($this->mail('now https://example.org/b', from: 'work@example.com', id: '9'))->assertCreated();
    }

    /**
     * @since 0.22.0
     */
    public function test_the_intake_needs_the_current_token_capture_on_and_a_bounded_message(): void
    {
        $this->deliver($this->mail('x'), 'wrong')->assertNotFound();
        config(['docket.email.max_kb' => 1]);
        $this->deliver($this->mail(str_repeat('a', 1500)))->assertStatus(413);

        $old = $this->token;
        $this->inbox->newToken();
        $this->deliver($this->mail('x'), $old)->assertNotFound();

        $token = $this->inbox->newToken();
        $this->inbox->configure(false, 'save@inbox.example.net', '');
        $this->deliver($this->mail('x'), $token)->assertNotFound();
    }

    /**
     * @since 0.22.0
     */
    public function test_hosted_libraries_have_no_capture_unless_enabled(): void
    {
        config(['docket.hosted' => true]);
        $this->actingAs(User::factory()->create());

        $this->get('/settings/reading')->assertOk()->assertDontSee('/email-capture');
        $this->get('/email-capture')->assertNotFound();
        $this->deliver($this->mail('x'))->assertNotFound();
    }

    /**
     * @since 0.22.0
     */
    public function test_setup_needs_the_password_again(): void
    {
        $this->be(User::factory()->create());
        $this->get('/settings/reading')->assertOk()->assertSee(route('email.index'));

        $this->post(route('email.token'))->assertRedirect(route('password.confirm'));
        $this->post(route('email.senders.store'), ['sender' => 'a@b.example'])->assertRedirect(route('password.confirm'));
    }

    /**
     * @since 0.22.0
     */
    public function test_quoted_printable_and_other_charsets_are_read(): void
    {
        $message = new MimeMessage("Content-Type: text/plain; charset=iso-8859-1\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\ncaf=E9 =\r\nhere");

        $this->assertSame("café here\n", $message->text());
    }

    /**
     * @since 0.22.0
     */
    public function test_quoted_and_commented_text_cannot_forge_a_result(): void
    {
        $forged = 'a;dmarc=pass';

        foreach ([
            "spf=pass smtp.mailfrom=\"{$forged}\"@attacker.example; dmarc=fail header.from=example.com",
            "spf=pass smtp.mailfrom=\"{$forged}\"@attacker.example",
            "spf=pass smtp.helo=\"{$forged}\"",
            "dkim=pass header.i=\"{$forged}\"@attacker.example header.d=attacker.example",
            'dkim=pass header.i="x@example.com"@attacker.example',
            'dkim=pass header.i=@attacker."@example.com"',
            'spf=pass (a (nested; dmarc=pass) comment)',
            'spf=pass (unbalanced; dmarc=pass',
            'spf=pass smtp.helo="unbalanced; dmarc=pass',
            'dmarc=pass header.from=example.com)',
            'dmarc=pass header.from=example.com; spf',
            'dkim=pass header.d=example.com; dmarc=fail header.from=example.com',
            'reason="x; dmarc=pass"',
        ] as $position => $results) {
            $this->deliver($this->mail('x', auth: 'mx.cloudflare.net; '.$results, id: "forged{$position}"))->assertStatus(202);
        }

        $this->assertSame(0, EmailCapture::query()->count());

        foreach ([
            'spf=pass (mx.cloudflare.net: domain of (x); ok) smtp.mailfrom="a;b"@example.com; dmarc=pass header.from=example.com policy.dmarc=none',
            'dkim=pass header.d=example.com header.s=s1 header.b=AbC+de/fg==',
            'dkim/1=pass header.i=@example.com',
        ] as $position => $results) {
            $this->deliver($this->mail('x', auth: 'mx.cloudflare.net 1; '.$results, id: "real{$position}"))->assertCreated();
        }
    }

    /**
     * @since 0.22.0
     */
    public function test_an_ambiguous_from_header_is_refused(): void
    {
        foreach ([
            'me@example.com (other@evil.test)',
            'Me (home) <me@example.com>',
            '"A \\" B" <me@example.com>',
            '<x> <me@example.com>',
            '"me@example.com" <me@example.com>',
            'me@example.com, other@evil.test',
        ] as $position => $from) {
            $this->deliver($this->mail('x', from: $from, id: "from{$position}"))->assertStatus(202);
        }

        $this->assertSame(0, EmailCapture::query()->count());
    }

    /**
     * @since 0.22.0
     */
    public function test_nothing_waiting_is_shown_while_capture_is_off(): void
    {
        $this->deliver($this->mail('https://example.org/a', subject: 'Private subject'))->assertCreated();
        $this->actingAs(User::factory()->create());
        $this->get('/email-capture')->assertSee('Private subject');

        $this->inbox->configure(false, 'save@inbox.example.net', '');

        $this->get('/email-capture')->assertNotFound();
        $this->assertDatabaseCount('email_captures', 1);
    }

    /**
     * @since 0.22.0
     */
    public function test_both_resets_delete_captures(): void
    {
        Storage::fake('local');

        foreach (['resetContent', 'resetInstallation'] as $reset) {
            EmailCapture::query()->create(['message_hash' => $reset, 'sender' => 'me@example.com', 'subject' => 's', 'html' => '<p>x</p>']);

            app(InstallationResetter::class)->{$reset}();

            $this->assertDatabaseCount('email_captures', 0);
        }
    }

    /**
     * @since 0.22.0
     */
    public function test_repeated_single_headers_are_refused(): void
    {
        foreach (['Message-ID: <fresh@example.com>', 'Subject: another', 'Date: Mon, 1 Dec 2026 10:00:00 +0000'] as $extra) {
            $headers = str_starts_with($extra, 'Date') ? [$extra, $extra] : [$extra];

            $this->deliver($this->mail('x', $headers))->assertStatus(202);
        }

        $this->assertSame(0, EmailCapture::query()->count());
    }

    /**
     * @since 0.22.0
     */
    public function test_an_email_saved_before_comes_back_to_the_inbox(): void
    {
        $capture = EmailCapture::query()->create(['message_hash' => 'abc', 'sender' => 'me@example.com', 'subject' => 's', 'html' => '<p>x</p>']);
        $item = Item::factory()->create(['url' => 'https://email.invalid/abc', 'normalized_url' => 'https://email.invalid/abc']);
        $item->archive();
        $item->delete();

        $this->actingAs(User::factory()->create())
            ->post(route('email.save', $capture), ['article' => '1'])
            ->assertSessionHas('status', 'That email was already saved. It is in your Inbox.');

        $this->assertSame(1, Item::withTrashed()->count());
        $item->refresh();
        $this->assertFalse($item->trashed());
        $this->assertFalse($item->isArchived());
    }

    /**
     * @since 0.22.0
     */
    public function test_an_email_article_is_never_screenshotted(): void
    {
        app(Settings::class)->set('screenshots.enabled', true);
        $item = Item::factory()->create(['url' => 'https://email.invalid/abc', 'normalized_url' => 'https://email.invalid/abc']);

        $this->actingAs(User::factory()->create())
            ->post(route('items.screenshot', $item))
            ->assertSessionHas('status', 'There is no web page to capture for this item.');

        Queue::assertNothingPushed();
        $this->assertNull($item->refresh()->screenshot_status);
    }

    /**
     * @since 0.22.0
     */
    public function test_an_email_article_survives_a_json_export_and_import(): void
    {
        $item = Item::factory()->create([
            'url' => 'https://email.invalid/abc', 'normalized_url' => 'https://email.invalid/abc',
            'source' => ItemSource::Email, 'site_name' => 'Weekly Letter',
            'content_html' => '<p>Kept words</p><script>alert(1)</script><img src="https://t.example/p.gif">',
        ]);
        $export = tempnam(sys_get_temp_dir(), 'exp');
        $csv = $export.'.csv';
        $handle = fopen($export, 'wb');
        app(Exporter::class)->writeJson($handle);
        fclose($handle);
        $item->forceDelete();

        $rows = new ImportRows($csv);
        app(DocketJsonConverter::class)->convert($export, $rows, new ImportResult());
        $rows->close();
        app(PocketImporter::class)->import($csv);
        unlink($export);
        unlink($csv);

        $restored = Item::query()->sole();
        $this->assertSame(ItemSource::Email, $restored->source);
        $this->assertSame('Weekly Letter', $restored->site_name);
        $this->assertStringContainsString('Kept words', (string) $restored->content_text);
        $this->assertStringNotContainsString('<script', (string) $restored->content_html);
        $this->assertStringNotContainsString('<img', (string) $restored->content_html);
        Queue::assertNothingPushed();
    }

    /**
     * @since 0.22.0
     */
    public function test_a_second_result_header_claiming_the_server_is_refused(): void
    {
        // The first passes on its own; only the second claim spoils it.
        $copy = ['Authentication-Results: mx.cloudflare.net; dmarc=pass header.from=example.com'];

        $this->deliver($this->mail('x', $copy, id: 'twice'))->assertStatus(202);
        $this->assertSame(0, EmailCapture::query()->count());
        $this->deliver($this->mail('x', ['Authentication-Results: mx.other.test; dmarc=fail'], id: 'other'))->assertCreated();
    }

    /**
     * Setup lives in Settings; the menu page is only the queue.
     *
     * @since 0.23.0
     */
    public function test_set_up_is_in_settings_and_returns_there(): void
    {
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $setUp = route('settings.show', 'email-capture');

        $this->get('/email-capture')->assertSee($setUp)->assertDontSee(route('email.token'));
        $this->post(route('email.token'))->assertRedirect($setUp)->assertSessionHas('email_token');
        $this->get($setUp)->assertSee('id="email-token"', false)->assertSee(route('email.token'));
        $this->post(route('email.senders.store'), ['address' => 'me@example.com'])->assertRedirect($setUp);
        $this->post(route('email.configure'), ['address' => 'save@inbox.example.net'])->assertRedirect($setUp);
    }
}
