<?php

namespace App\Services\Email;

/**
 * Just enough of RFC 5322 and MIME to read a message's headers and its text
 * and HTML bodies. Attachments are ignored.
 *
 * @since 0.22.0
 */
class MimeMessage
{
    private const MAX_DEPTH = 6;

    private const MAX_PARTS = 50;

    /** @var list<array{0: string, 1: string}> */
    private array $headers = [];

    private string $text = '';

    private string $html = '';

    private int $parts = 0;

    /**
     * @since 0.22.0
     */
    public function __construct(string $raw)
    {
        [$this->headers, $body] = $this->split($raw);
        $this->read($this->headers, $body, 0);
    }

    /**
     * Every value of a header, in the order they appear.
     *
     * @since 0.22.0
     *
     * @return list<string>
     */
    public function headers(string $name): array
    {
        return $this->values($this->headers, $name);
    }

    /**
     * @since 0.22.0
     */
    public function header(string $name): string
    {
        return $this->headers($name)[0] ?? '';
    }

    /**
     * The subject, decoded.
     *
     * @since 0.22.0
     */
    public function subject(): string
    {
        return trim($this->decodeWords($this->header('subject')));
    }

    /**
     * @since 0.22.0
     */
    public function text(): string
    {
        return $this->text;
    }

    /**
     * @since 0.22.0
     */
    public function html(): string
    {
        return $this->html;
    }

    /**
     * @since 0.22.0
     */
    public function decodeWords(string $value): string
    {
        $decoded = iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return $this->utf8($decoded === false ? $value : $decoded, 'UTF-8');
    }

    /**
     * @return array{0: list<array{0: string, 1: string}>, 1: string}
     */
    private function split(string $raw): array
    {
        $pieces = preg_split('/\r?\n\r?\n/', $raw, 2) ?: [''];
        $headers = [];

        // Folded lines belong to the header before them.
        foreach (preg_split('/\r?\n(?![ \t])/', $pieces[0]) ?: [] as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[] = [strtolower(trim($name)), trim((string) preg_replace('/\r?\n[ \t]+/', ' ', $value))];
            }
        }

        return [$headers, $pieces[1] ?? ''];
    }

    /**
     * @param  list<array{0: string, 1: string}>  $headers
     * @return list<string>
     */
    private function values(array $headers, string $name): array
    {
        return array_values(array_map(
            fn (array $header): string => $header[1],
            array_filter($headers, fn (array $header): bool => $header[0] === strtolower($name)),
        ));
    }

    /**
     * @param  list<array{0: string, 1: string}>  $headers
     */
    private function read(array $headers, string $body, int $depth): void
    {
        if ($depth > self::MAX_DEPTH || ++$this->parts > self::MAX_PARTS) {
            return;
        }

        $type = $this->values($headers, 'content-type')[0] ?? 'text/plain';
        $mime = strtolower(trim(explode(';', $type)[0]));

        if (str_starts_with(strtolower($this->values($headers, 'content-disposition')[0] ?? ''), 'attachment')) {
            return;
        }

        if (str_starts_with($mime, 'multipart/') && preg_match('/boundary="?([^";]+)"?/i', $type, $match) === 1) {
            $sections = preg_split('/(?:^|\r?\n)--'.preg_quote($match[1], '/').'(?:--)?[ \t]*(?=\r?\n|$)/', $body) ?: [];

            // Before the first boundary is a preamble for old mail readers.
            foreach (array_slice($sections, 1) as $section) {
                if (trim($section) !== '') {
                    [$partHeaders, $partBody] = $this->split((string) preg_replace('/^\r?\n/', '', $section));
                    $this->read($partHeaders, $partBody, $depth + 1);
                }
            }

            return;
        }

        if ($mime !== 'text/plain' && $mime !== 'text/html') {
            return;
        }

        $body = match (strtolower(trim($this->values($headers, 'content-transfer-encoding')[0] ?? ''))) {
            'base64' => (string) base64_decode($body),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
        $charset = preg_match('/charset="?([^";]+)"?/i', $type, $match) === 1 ? $match[1] : 'UTF-8';
        $body = $this->utf8($body, $charset);

        if ($mime === 'text/html') {
            $this->html .= $body;
        } else {
            $this->text .= $body."\n";
        }
    }

    private function utf8(string $value, string $charset): string
    {
        $converted = strcasecmp($charset, 'UTF-8') === 0 ? $value : @iconv($charset, 'UTF-8//IGNORE', $value);

        if ($converted === false) {
            $converted = $value;
        }

        return mb_check_encoding($converted, 'UTF-8') ? $converted : mb_scrub($converted, 'UTF-8');
    }
}
