<?php

namespace App\Http\Controllers;

use App\Models\ReadingList;
use App\Models\Tag;
use DOMDocument;
use DOMElement;
use Illuminate\Http\Response;

/**
 * A list or tag as an RSS feed for other apps: titles and original links,
 * never the stored copies.
 *
 * @since 0.22.0
 */
class PublicFeedController extends Controller
{
    private const MAX_ITEMS = 100;

    /**
     * @since 0.22.0
     */
    public function __invoke(string $token): Response
    {
        $source = ReadingList::query()->where('feed_token', $token)->first()
            ?? Tag::query()->where('feed_token', $token)->firstOrFail();

        $items = $source->items()->linked()
            ->select(['items.id', 'items.url', 'items.resolved_url', 'items.title', 'items.added_at'])
            ->orderByDesc('items.added_at')->orderByDesc('items.id')
            ->limit(self::MAX_ITEMS)->get();

        $document = new DOMDocument('1.0', 'UTF-8');
        $rss = $document->appendChild($document->createElement('rss'));
        assert($rss instanceof DOMElement);
        $rss->setAttribute('version', '2.0');
        $channel = $this->add($rss, 'channel');
        $this->add($channel, 'title', $source->name);
        $this->add($channel, 'link', route('public.feed', $token));
        $this->add($channel, 'description', __('Links saved in :app.'));

        foreach ($items as $item) {
            $url = (string) $item->originalUrl();

            if (preg_match('~^https?://~i', $url) !== 1) {
                continue;
            }

            $entry = $this->add($channel, 'item');
            $this->add($entry, 'title', $item->displayTitle());
            $this->add($entry, 'link', $url);
            $this->add($entry, 'guid', 'docket-item-'.$item->id)->setAttribute('isPermaLink', 'false');

            if ($item->added_at !== null) {
                $this->add($entry, 'pubDate', $item->added_at->toRssString());
            }
        }

        return response((string) $document->saveXML(), 200, [
            'Content-Type' => 'application/rss+xml; charset=utf-8',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function add(DOMElement $parent, string $name, string $text = ''): DOMElement
    {
        $document = $parent->ownerDocument;
        assert($document !== null);
        $element = $document->createElement($name);
        $parent->appendChild($element);

        if ($text !== '') {
            // Characters XML cannot hold at all are dropped.
            $text = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($text, 'UTF-8'));
            $element->appendChild($document->createTextNode($text));
        }

        return $element;
    }
}
