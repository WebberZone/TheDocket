<?php

namespace App\Services\Email;

use App\Exceptions\InvalidUrlException;
use App\Services\UrlNormaliser;

/**
 * The links in a message that someone might want to save: not the
 * unsubscribe, preferences and sharing links every mailing carries.
 *
 * @since 0.22.0
 */
class LinkExtractor
{
    public const MAX_LINKS = 20;

    private const BOILERPLATE_TEXT = '~unsubscribe|preferences|view (it |this )?(email )?(in|on) (your |the )?(browser|web)|privacy|terms|forward to a friend~i';

    private const BOILERPLATE_URL = '~unsubscribe|list-manage|/preferences|optout|opt-out|facebook\.com/share|twitter\.com/intent|x\.com/intent|linkedin\.com/share~i';

    public function __construct(private readonly UrlNormaliser $normaliser) {}

    /**
     * @since 0.22.0
     *
     * @return list<array{url: string, title: string|null}>
     */
    public function extract(string $html, string $text): array
    {
        $found = [];

        preg_match_all('~<a\b[^>]*?\bhref\s*=\s*(["\'])(https?://.*?)\1[^>]*>(.*?)</a>~is', $html, $anchors, PREG_SET_ORDER);

        foreach ($anchors as $anchor) {
            $label = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($anchor[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            $this->add($found, html_entity_decode($anchor[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $label);
        }

        preg_match_all('~https?://[^\s<>"\']+~i', $text, $plain);

        foreach ($plain[0] as $url) {
            $this->add($found, rtrim($url, '.,;:!?)]}'), '');
        }

        return array_values($found);
    }

    /**
     * @param  array<string, array{url: string, title: string|null}>  $found
     */
    private function add(array &$found, string $url, string $label): void
    {
        if (count($found) >= self::MAX_LINKS || preg_match(self::BOILERPLATE_TEXT, $label) === 1 || preg_match(self::BOILERPLATE_URL, $url) === 1) {
            return;
        }

        try {
            $url = $this->normaliser->clean($url);
            $key = $this->normaliser->normalise($url);
        } catch (InvalidUrlException) {
            return;
        }

        $found[$key] ??= [
            'url' => $url,
            'title' => $label === '' || str_starts_with($label, 'http') ? null : mb_substr($label, 0, 300),
        ];
    }
}
