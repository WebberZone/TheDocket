<?php

namespace App\Services\PageCopies;

use App\Exceptions\FetchFailedException;
use App\Services\Fetching\SafeHttpClient;
use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use InvalidArgumentException;

/**
 * A page as one HTML file: stylesheets and images inlined, scripts and
 * everything that loads from elsewhere taken out.
 *
 * The clean-up is for size and tidiness. What keeps a copy harmless is the
 * sandbox policy it is served under, and carries.
 *
 * @since 0.22.0
 */
class PageSnapshot
{
    public const POLICY = "default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:";

    private const REMOVE = 'script|noscript|iframe|frame|frameset|object|embed|applet|base|link|source|track|template|meta[@http-equiv]';

    private int $assets = 0;

    private int $bytes = 0;

    private float $deadline = 0;

    public function __construct(private readonly SafeHttpClient $http) {}

    /**
     * @since 0.22.0
     *
     * @throws FetchFailedException
     */
    public function of(string $url): string
    {
        $this->assets = 0;
        $this->deadline = microtime(true) + (int) config('docket.page_copy.seconds');

        $response = $this->http->get($url, max(1, (int) settings('fetch.max_kb')) * 1024, 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.5');

        if (! $response->isHtml()) {
            throw FetchFailedException::permanent('Only web pages can be copied.');
        }

        $html = $this->toUtf8($response->body, $response->charset);
        $this->bytes = strlen($html);
        $this->check($html);

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($document);

        foreach (iterator_to_array($xpath->query('//link[@href]') ?: []) as $link) {
            if ($link instanceof DOMElement && str_contains(strtolower($link->getAttribute('rel')), 'stylesheet')) {
                $this->inlineStylesheet($document, $link, $response->url);
            }
        }

        foreach (iterator_to_array($xpath->query('//'.str_replace('|', '|//', self::REMOVE)) ?: []) as $node) {
            $node->parentNode?->removeChild($node);
        }

        foreach ($xpath->query('//*') ?: [] as $element) {
            if ($element instanceof DOMElement) {
                $this->clean($element, $response->url);
            }
        }

        $this->addHead($document);

        foreach (iterator_to_array($document->childNodes) as $node) {
            if ($node->nodeType === XML_PI_NODE) {
                $document->removeChild($node);
            }
        }

        return (string) $document->saveHTML();
    }

    /**
     * For a host to refuse a page, by throwing, before it is copied.
     *
     * @since 0.24.0
     *
     * @throws FetchFailedException
     */
    protected function check(string $html): void {}

    private function clean(DOMElement $element, string $base): void
    {
        $name = strtolower($element->nodeName);
        $lazy = $element->getAttribute('data-src');

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $key = strtolower($attribute->nodeName);

            if (str_starts_with($key, 'on') || in_array($key, ['srcset', 'sizes', 'ping', 'action', 'formaction', 'autofocus', 'poster', 'background', 'srcdoc'], true)) {
                $element->removeAttributeNode($attribute);
            } elseif (($key === 'href' || $key === 'xlink:href') && ! str_starts_with($attribute->nodeValue ?? '', '#')) {
                $resolved = $name === 'a' || $name === 'area' ? $this->resolve((string) $attribute->nodeValue, $base) : null;

                if ($resolved === null) {
                    $element->removeAttributeNode($attribute);
                } else {
                    $element->setAttribute('href', $resolved);
                }
            }
        }

        if (! $element->hasAttribute('src') && ! ($name === 'img' && $lazy !== '')) {
            return;
        }

        $source = $lazy !== '' ? $lazy : $element->getAttribute('src');
        $element->removeAttribute('src');

        if ($name === 'img' && ($data = $this->image($source, $base)) !== null) {
            $element->setAttribute('src', $data);
        }
    }

    private function inlineStylesheet(DOMDocument $document, DOMElement $link, string $base): void
    {
        $css = $this->asset($link->getAttribute('href'), $base, 'text/css,*/*;q=0.1');

        if ($css === null || $css[1] !== 'text/css') {
            return;
        }

        $style = $document->createElement('style');

        if ($link->getAttribute('media') !== '') {
            $style->setAttribute('media', $link->getAttribute('media'));
        }

        // Written as raw text, so nothing in it may close the element early.
        $style->appendChild($document->createTextNode(str_ireplace('</style', '<\/style', mb_scrub($css[0], 'UTF-8'))));
        $link->parentNode?->insertBefore($style, $link);
    }

    private function image(string $source, string $base): ?string
    {
        if (preg_match('~^data:image/(?:png|jpeg|gif|webp);~i', $source) === 1) {
            return $source;
        }

        $asset = $this->asset($source, $base, 'image/webp,image/png,image/jpeg,image/gif');
        // Trust the bytes, not the header.
        $info = $asset === null ? false : @getimagesizefromstring($asset[0]);

        if ($asset === null || $info === false || ! in_array($info['mime'], ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) {
            return null;
        }

        return 'data:'.$info['mime'].';base64,'.base64_encode($asset[0]);
    }

    /**
     * One more file within the count, size and time limits, or null.
     *
     * @return array{0: string, 1: string}|null body and content type
     */
    private function asset(string $source, string $base, string $accept): ?array
    {
        $url = $this->resolve($source, $base);
        $room = (int) config('docket.page_copy.max_kb') * 1024 - $this->bytes;

        if ($url === null || ! str_starts_with($url, 'http') || $room <= 0
            || $this->assets >= (int) config('docket.page_copy.max_assets') || microtime(true) >= $this->deadline) {
            return null;
        }

        $this->assets++;

        try {
            $response = $this->http->get($url, min($room, (int) config('docket.page_copy.max_asset_kb') * 1024), $accept, 10);
        } catch (FetchFailedException) {
            return null;
        }

        $this->bytes += strlen($response->body);

        return [$response->body, $response->contentType];
    }

    private function resolve(string $source, string $base): ?string
    {
        $source = trim($source);

        if ($source === '') {
            return null;
        }

        try {
            $url = (string) UriResolver::resolve(Utils::uriFor($base), Utils::uriFor($source));
        } catch (InvalidArgumentException) {
            return null;
        }

        return preg_match('~^(?:https?://|mailto:)~i', $url) === 1 ? $url : null;
    }

    private function toUtf8(string $html, ?string $charset): string
    {
        if ($charset === null && preg_match('/<meta[^>]+charset=["\']?\s*([A-Za-z0-9_\-]+)/i', substr($html, 0, 4096), $match) === 1) {
            $charset = $match[1];
        }

        if ($charset !== null && ! in_array(strtolower($charset), ['utf-8', 'utf8'], true)) {
            foreach (mb_list_encodings() as $encoding) {
                if (strcasecmp($encoding, $charset) === 0) {
                    return mb_convert_encoding($html, 'UTF-8', $encoding);
                }
            }
        }

        return mb_scrub($html, 'UTF-8');
    }

    /**
     * The charset and the policy, so the file stays inert wherever it is opened.
     */
    private function addHead(DOMDocument $document): void
    {
        $root = $document->documentElement;

        if ($root === null) {
            return;
        }

        $head = $document->getElementsByTagName('head')->item(0)
            ?? $root->insertBefore($document->createElement('head'), $root->firstChild);
        $first = $head->firstChild;

        foreach ([['http-equiv' => 'Content-Security-Policy', 'content' => self::POLICY], ['charset' => 'utf-8']] as $attributes) {
            $meta = $document->createElement('meta');

            foreach ($attributes as $name => $value) {
                $meta->setAttribute($name, $value);
            }

            $first = $head->insertBefore($meta, $first);
        }
    }
}
