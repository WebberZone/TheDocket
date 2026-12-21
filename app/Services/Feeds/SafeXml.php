<?php

namespace App\Services\Feeds;

use DOMDocument;
use DOMElement;

/**
 * Reads XML someone else wrote. No document type is accepted, so there are no
 * entities to expand or fetch, and libxml is never given the network.
 *
 * @since 0.22.0
 */
final class SafeXml
{
    /**
     * @since 0.22.0
     *
     * @throws FeedException
     */
    public static function root(string $xml, string $message): DOMElement
    {
        $xml = ltrim($xml, "\xEF\xBB\xBF \t\r\n");

        // Refused before parsing; the check afterwards catches other encodings.
        if ($xml === '' || preg_match('/^(?:\s++|<\?.*?\?>|<!--.*?-->)*+<!DOCTYPE/is', $xml) === 1) {
            throw new FeedException($message);
        }

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded || $document->doctype !== null || $document->documentElement === null) {
            throw new FeedException($message);
        }

        return $document->documentElement;
    }

    /**
     * The child elements with one of these local names, whatever the namespace.
     *
     * @since 0.22.0
     *
     * @return list<DOMElement>
     */
    public static function children(DOMElement $element, string ...$names): array
    {
        $found = [];

        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement && in_array($child->localName, $names, true)) {
                $found[] = $child;
            }
        }

        return $found;
    }
}
