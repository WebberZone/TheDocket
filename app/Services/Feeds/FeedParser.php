<?php

namespace App\Services\Feeds;

use DOMElement;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use InvalidArgumentException;

/**
 * RSS 0.9x, 1.0 and 2.0, and Atom. Only titles and links are read:
 * enclosures and entry bodies are ignored.
 *
 * @since 0.22.0
 */
class FeedParser
{
    /** Entries read from one document. */
    public const MAX_ENTRIES = 200;

    private const NOT_A_FEED = 'That address is not an RSS or Atom feed.';

    /**
     * @since 0.22.0
     *
     * @param  string  $url  where the document came from, for relative links
     * @return array{title: string|null, site: string|null, entries: list<array{key: string, url: string, title: string|null}>} newest first
     *
     * @throws FeedException
     */
    public function parse(string $xml, string $url): array
    {
        $root = SafeXml::root($xml, self::NOT_A_FEED);

        [$channel, $items] = match ($root->localName) {
            'rss' => [$channel = SafeXml::children($root, 'channel')[0] ?? null, $channel === null ? [] : SafeXml::children($channel, 'item')],
            'RDF' => [SafeXml::children($root, 'channel')[0] ?? null, SafeXml::children($root, 'item')],
            'feed' => [$root, SafeXml::children($root, 'entry')],
            default => [null, []],
        };

        if ($channel === null) {
            throw new FeedException(self::NOT_A_FEED);
        }

        $entries = [];

        foreach ($items as $position => $item) {
            $link = $this->link($item, $url);

            if ($link === null) {
                continue;
            }

            $id = $this->text($item, 'guid', 'id') ?? $link;
            $date = strtotime((string) $this->text($item, 'pubDate', 'published', 'updated', 'date'));
            $entries[] = [
                'key' => substr(hash('sha256', $id), 0, 32),
                'url' => $link,
                'title' => $this->text($item, 'title'),
                'date' => $date === false ? null : $date,
                'position' => $position,
            ];
        }

        // By date only when every entry has one; otherwise as listed.
        if (! in_array(null, array_column($entries, 'date'), true)) {
            usort($entries, fn (array $a, array $b): int => [$b['date'], $a['position']] <=> [$a['date'], $b['position']]);
        }

        return [
            'title' => $this->text($channel, 'title'),
            'site' => $this->link($channel, $url),
            'entries' => array_map(
                fn (array $entry): array => ['key' => $entry['key'], 'url' => $entry['url'], 'title' => $entry['title']],
                array_slice($entries, 0, self::MAX_ENTRIES),
            ),
        ];
    }

    private function text(DOMElement $element, string ...$names): ?string
    {
        foreach ($names as $name) {
            $child = SafeXml::children($element, $name)[0] ?? null;
            $text = trim((string) preg_replace('/\s+/u', ' ', (string) $child?->textContent));

            if ($text !== '') {
                return mb_substr($text, 0, 1000);
            }
        }

        return null;
    }

    private function link(DOMElement $element, string $base): ?string
    {
        $href = '';

        foreach (SafeXml::children($element, 'link') as $link) {
            // Atom says it in attributes, RSS in the text.
            if ($link->hasAttribute('href')) {
                if (in_array($link->getAttribute('rel'), ['', 'alternate'], true)) {
                    $href = $link->getAttribute('href');
                    break;
                }
            } elseif (trim($link->textContent) !== '') {
                $href = $link->textContent;
                break;
            }
        }

        $guid = SafeXml::children($element, 'guid')[0] ?? null;

        if ($href === '' && $guid !== null && $guid->getAttribute('isPermaLink') !== 'false' && preg_match('~^https?://~i', trim($guid->textContent)) === 1) {
            $href = $guid->textContent;
        }

        if (trim($href) === '') {
            return null;
        }

        try {
            $resolved = (string) UriResolver::resolve(Utils::uriFor($base), Utils::uriFor(trim($href)));
        } catch (InvalidArgumentException) {
            return null;
        }

        return preg_match('~^https?://~i', $resolved) === 1 && strlen($resolved) <= 2048 ? $resolved : null;
    }
}
