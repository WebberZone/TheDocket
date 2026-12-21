<?php

namespace App\Services\Email;

use App\Models\EmailCapture;
use App\Services\HtmlSanitiser;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Decides what a received message becomes: nothing, the proof of a sender's
 * address, or a capture waiting for the owner. It never saves an article or
 * fetches anything.
 *
 * @since 0.22.0
 */
class EmailReceiver
{
    public const CAPTURED = 'captured';

    public const DUPLICATE = 'duplicate';

    public const VERIFIED = 'verified';

    public const IGNORED = 'ignored';

    public const FULL = 'full';

    /** Captures that may wait at once. */
    public const MAX_PENDING = 100;

    /** An HTML body with this much text is offered as an article. */
    public const ARTICLE_TEXT = 1000;

    private const MAX_HTML = 500000;

    public function __construct(
        private readonly EmailInbox $inbox,
        private readonly LinkExtractor $links,
        private readonly HtmlSanitiser $sanitiser,
    ) {}

    /**
     * @since 0.22.0
     *
     * @param  string  $to  the envelope recipient the mail route saw
     * @return self::CAPTURED|self::DUPLICATE|self::VERIFIED|self::IGNORED|self::FULL
     */
    public function receive(string $raw, string $to): string
    {
        $message = new MimeMessage($raw);

        if ($this->inbox->address() === '' || Str::lower(trim($to)) !== $this->inbox->address()) {
            return $this->ignore('Ignored: it was not sent to your capture address.');
        }

        // A second one added above the first would slip past replay protection.
        foreach (['message-id', 'subject', 'date'] as $header) {
            if (count($message->headers($header)) > 1) {
                return $this->ignore('Ignored: the message repeats a header that may appear only once.');
            }
        }

        $from = $this->from($message);
        $sender = $from === null ? null : $this->inbox->sender($from);

        if ($from === null || $sender === null) {
            return $this->ignore('Ignored: the sender is not on your list.');
        }

        if (! $this->authenticated($message, $from)) {
            return $this->ignore("Ignored: the mail server did not confirm that the message really came from {$from}.");
        }

        if (! $sender['verified']) {
            if (! str_contains(Str::lower($message->subject().' '.$message->text()), $sender['code'])) {
                return $this->ignore("Ignored: {$from} is not verified yet. Send its code in the subject.");
            }

            $this->inbox->verify($from);
            $this->inbox->record("Verified {$from}.");

            return self::VERIFIED;
        }

        return $this->capture($message, $from, $raw);
    }

    /**
     * @return self::CAPTURED|self::DUPLICATE|self::VERIFIED|self::IGNORED|self::FULL
     */
    private function capture(MimeMessage $message, string $from, string $raw): string
    {
        $hash = hash('sha256', $message->header('message-id') ?: $raw);

        if (EmailCapture::query()->where('message_hash', $hash)->exists()) {
            return self::DUPLICATE;
        }

        if ($this->inbox->pendingCount() >= self::MAX_PENDING) {
            $this->inbox->record('Not accepted: too many captures are waiting.');

            return self::FULL;
        }

        $html = $this->safeHtml($message->html());
        $text = HtmlSanitiser::toText($html);
        $subject = trim((string) preg_replace('/^(?:(?:fwd?|fw):\s*)+/i', '', $message->subject()));

        try {
            EmailCapture::query()->create([
                'message_hash' => $hash,
                'status' => EmailCapture::PENDING,
                'sender' => $from,
                'author' => $this->author($message),
                'subject' => mb_substr($subject, 0, 300),
                'links' => $this->links->extract($message->html(), $message->html() === '' ? $message->text() : ''),
                'html' => mb_strlen($text) >= self::ARTICLE_TEXT ? $html : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            return self::DUPLICATE;
        }

        $this->inbox->record("Received a message from {$from}.");

        return self::CAPTURED;
    }

    private function ignore(string $reason): string
    {
        $this->inbox->record($reason);

        return self::IGNORED;
    }

    /**
     * The one address in the one From header.
     */
    private function from(MimeMessage $message): ?string
    {
        $headers = $message->headers('from');

        // Anything two readers might take differently is refused: the mail
        // server's verdict is about the address it read.
        if (count($headers) !== 1 || strpbrk($headers[0], '\\(') !== false
            || substr_count($headers[0], '<') > 1 || substr_count($headers[0], '@') !== 1) {
            return null;
        }

        preg_match_all('/[^\s<>",;:]+@[^\s<>",;:]+/', (string) preg_replace('/"(?:[^"\\\\]|\\\\.)*"/', '', $headers[0]), $matches);

        return count($matches[0]) === 1 ? Str::lower($matches[0][0]) : null;
    }

    /**
     * Trust only the receiving server's own verdict: the first
     * Authentication-Results header, which it adds above anything the sender
     * wrote, and only if no other claims the same name.
     */
    private function authenticated(MimeMessage $message, string $from): bool
    {
        $results = $message->headers('authentication-results');
        $signedBy = fn (string $header): string => Str::lower(trim((string) strtok($header, "; \t")));
        $ours = array_filter($results, fn (string $header): bool => $signedBy($header) === $this->inbox->authserv());

        if (count($ours) !== 1 || array_key_first($ours) !== 0) {
            return false;
        }

        $parsed = AuthenticationResults::parse($results[0]);

        if ($parsed === null || $parsed->authserv !== $this->inbox->authserv()) {
            return false;
        }

        $domain = substr((string) strrchr($from, '@'), 1);
        $passed = false;

        foreach ($parsed->results as ['method' => $method, 'result' => $result, 'properties' => $properties]) {
            if ($method === 'dmarc') {
                // DMARC is always about the From domain, so a server may leave
                // header.from out; one that names a domain must name this one.
                if ($result === 'fail') {
                    return false;
                }

                if ($result === 'pass') {
                    if (isset($properties['header.from']) && AuthenticationResults::domain($properties['header.from']) !== $domain) {
                        return false;
                    }

                    $passed = true;
                }
            } elseif ($method === 'dkim' && $result === 'pass') {
                $signer = $properties['header.d'] ?? $properties['header.i'] ?? '';
                $passed = $passed || AuthenticationResults::domain($signer) === $domain;
            }
        }

        return $passed;
    }

    /**
     * Who wrote a forwarded newsletter, for display only.
     */
    private function author(MimeMessage $message): ?string
    {
        $body = $message->text() !== '' ? $message->text() : HtmlSanitiser::toText($this->sanitiser->sanitise($message->html()));

        if (preg_match('/(?:Forwarded message|Begin forwarded message|Original Message).{0,200}?^[>*\s]*From:\s*\*?\s*([^<\r\n]+)/ims', $body, $match) !== 1) {
            return null;
        }

        $name = trim($match[1], " \t\"*");

        return $name === '' ? null : mb_substr($name, 0, 200);
    }

    /**
     * Sanitised like any article, then without images (none may be loaded)
     * and without links that would point back into Docket.
     */
    private function safeHtml(string $html): string
    {
        if ($html === '') {
            return '';
        }

        $clean = $this->sanitiser->sanitise(mb_substr($html, 0, self::MAX_HTML));
        $clean = (string) preg_replace('/<img\b[^>]*>/i', '', $clean);

        return (string) preg_replace('/(<a\b[^>]*?)\shref="(?!https?:|mailto:)[^"]*"/i', '$1', $clean);
    }
}
