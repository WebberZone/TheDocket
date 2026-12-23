<?php

namespace App\Services\Feeds;

use App\Models\Feed;
use DOMDocument;
use DOMElement;

/**
 * Subscriptions in and out. Folders are read through but not kept.
 *
 * @since 0.22.0
 */
class Opml
{
    /**
     * @since 0.22.0
     *
     * @return list<array{url: string, title: string|null}>
     *
     * @throws FeedException
     */
    public function read(string $xml): array
    {
        $root = SafeXml::root($xml, 'That is not an OPML file.');

        if ($root->localName !== 'opml') {
            throw new FeedException('That is not an OPML file.');
        }

        $feeds = [];

        foreach ($root->getElementsByTagName('outline') as $outline) {
            /** @var DOMElement $outline */
            $url = trim($outline->getAttribute('xmlUrl'));

            if ($url !== '') {
                $title = trim($outline->getAttribute('title') ?: $outline->getAttribute('text'));
                $feeds[] = ['url' => $url, 'title' => $title === '' ? null : mb_substr($title, 0, 300)];
            }
        }

        return $feeds;
    }

    /**
     * @since 0.22.0
     */
    public function write(): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $opml = $document->appendChild($document->createElement('opml'));
        $opml->setAttribute('version', '2.0');
        $head = $opml->appendChild($document->createElement('head'));
        $head->appendChild($document->createElement('title'))->appendChild($document->createTextNode(__(':app feeds')));
        $body = $opml->appendChild($document->createElement('body'));

        foreach (Feed::query()->orderBy('id')->get() as $feed) {
            $outline = $body->appendChild($document->createElement('outline'));
            $outline->setAttribute('type', 'rss');
            $outline->setAttribute('text', $feed->title ?? $feed->url);
            $outline->setAttribute('title', $feed->title ?? $feed->url);
            $outline->setAttribute('xmlUrl', $feed->url);

            if ($feed->site_url !== null) {
                $outline->setAttribute('htmlUrl', $feed->site_url);
            }
        }

        return (string) $document->saveXML();
    }
}
