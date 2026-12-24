<?php

namespace App\Services\Email;

use App\Enums\FetchStatus;
use App\Enums\ItemSource;
use App\Services\HtmlSanitiser;
use Illuminate\Support\Str;

/**
 * The article kept from an email, whether just approved or brought back from
 * a Docket export.
 *
 * @since 0.22.0
 */
class EmailArticle
{
    private const MAX_HTML = 500000;

    public function __construct(private readonly HtmlSanitiser $sanitiser) {}

    /**
     * Sanitized like any article, then without images (none may be loaded)
     * and without links that would point back into Docket.
     *
     * @since 0.22.0
     */
    public function clean(string $html): string
    {
        if ($html === '') {
            return '';
        }

        $clean = $this->sanitiser->sanitise(mb_substr($html, 0, self::MAX_HTML));
        $clean = (string) preg_replace('/<img\b[^>]*>/i', '', $clean);

        return (string) preg_replace('/(<a\b[^>]*?)\shref="(?!https?:|mailto:)[^"]*"/i', '$1', $clean);
    }

    /**
     * The item columns for HTML that has been through clean().
     *
     * @since 0.22.0
     *
     * @return array<string, mixed>
     */
    public function fields(string $html): array
    {
        $text = HtmlSanitiser::toText($html);
        $words = HtmlSanitiser::wordCount($text);

        return [
            'source' => ItemSource::Email,
            'content_html' => $html,
            'content_text' => $text,
            'excerpt' => Str::limit(str_replace("\n", ' ', $text), 280),
            'word_count' => $words,
            'reading_time' => (int) max(1, ceil($words / max(1, (int) settings('words_per_minute')))),
            'fetch_status' => FetchStatus::Fetched,
            'fetched_at' => now(),
        ];
    }
}
