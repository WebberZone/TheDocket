<?php

namespace App\Services\Extraction;

use App\Services\HtmlSanitiser;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use fivefilters\Readability\Configuration;
use fivefilters\Readability\ParseException;
use fivefilters\Readability\Readability;
use Throwable;

/**
 * Pulls the article out of a fetched page with readability.php, and the
 * metadata readability doesn't expose (language, published date) from the
 * page's own meta tags and JSON-LD.
 */
class ArticleExtractor
{
    public function extract(string $html, string $url, ?string $charset = null): ExtractedArticle
    {
        $html = $this->toUtf8($html, $charset);
        $meta = $this->metadata($html);
        [$html, $drawings] = $this->withDrawingsAndImages($this->withoutFurniture($html), $url);

        $readability = new Readability(
            (new Configuration())
                ->setFixRelativeURLs(true)
                ->setOriginalURL($url)
        );

        try {
            $readability->parse($html);
            $content = $readability->getContent();
        } catch (ParseException) {
            $content = null;
        }

        $semanticContent = $this->semanticContent($html, $url);
        $linkHeavyLandingPage = $semanticContent !== null && $this->isLinkHeavyLandingPage($semanticContent);
        if ($linkHeavyLandingPage) {
            $content = null;
        } elseif ($semanticContent !== null && $this->isPoorExtraction($content, $semanticContent)) {
            $content = $semanticContent;
        }

        $blank = array_fill_keys(array_keys($drawings), '');
        $title = $this->clean(strtr((string) $readability->getTitle(), $blank)) ?? $meta['title'];

        // The first paragraph may stand in for an excerpt; a chart's note never does.
        $excerpt = $this->clean(strtr((string) $readability->getExcerpt(), $blank));

        if ($content !== null) {
            $content = $this->tidy($content, $url, $title);

            if ($excerpt === null && $drawings !== []) {
                // Empty rather than null, so the text, which may open on a note, is not used.
                $excerpt = $meta['description'] ?? $this->firstParagraph(strtr($content, $blank)) ?? '';
            }

            $content = strtr($content, $drawings);
        }

        return new ExtractedArticle(
            title: $title !== null ? mb_substr($title, 0, 1000) : null,
            author: $this->limit($this->clean(strtr((string) $readability->getAuthor(), $blank)) ?? $meta['author']),
            siteName: $this->limit($this->clean(strtr((string) $readability->getSiteName(), $blank)) ?? $meta['site_name']),
            excerpt: $excerpt ?? $meta['description'],
            leadImageUrl: $this->absoluteHttpUrl($this->clean($readability->getImage()) ?? $meta['image'], $url),
            html: $content !== null && trim(strip_tags($content, '<img>')) !== '' ? $content : null,
            language: $meta['language'],
            publishedAt: $meta['published_at'],
            linkHeavyLandingPage: $linkHeavyLandingPage,
        );
    }

    /**
     * Drop page furniture that readability takes for part of an article:
     * edit links, language lists and category footers.
     *
     * @since 0.28.0
     */
    protected function withoutFurniture(string $html): string
    {
        $classes = ['mw-editsection', 'mw-jump-link', 'interlanguage-link', 'mw-interlanguage-selector', 'vector-menu', 'printfooter', 'catlinks', 'navbox'];
        $ids = ['p-lang-btn', 'p-lang', 'catlinks', 'siteSub', 'contentSub', 'jump-to-nav'];
        $markers = array_merge($classes, $ids);

        if (! preg_match('/'.implode('|', array_map(preg_quote(...), $markers)).'/', $html)) {
            return $html;
        }

        $dom = $this->load($html);

        if ($dom === null) {
            return $html;
        }

        $conditions = array_merge(
            array_map(static fn (string $class): string => "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')", $classes),
            array_map(static fn (string $id): string => "@id='{$id}'", $ids),
        );

        $nodes = (new DOMXPath($dom))->query('//body//*['.implode(' or ', $conditions).']');

        foreach (iterator_to_array($nodes ?: []) as $node) {
            $node->parentNode?->removeChild($node);
        }

        return str_replace('<?xml encoding="UTF-8">', '', (string) $dom->saveHTML());
    }

    /**
     * The first paragraph with words in it.
     *
     * @since 0.32.0
     */
    protected function firstParagraph(string $content): ?string
    {
        preg_match_all('#<p\b[^>]*>(.*?)</p>#is', $content, $paragraphs);

        foreach ($paragraphs[1] as $paragraph) {
            $text = $this->clean(strip_tags($paragraph));

            if ($text !== null) {
                return mb_substr($text, 0, 280);
            }
        }

        return null;
    }

    /**
     * Resolve lazy images and settle drawings, for both extraction paths.
     *
     * @since 0.32.0
     *
     * @return array{0: string, 1: array<string, string>} the page and the drawings held out of it
     */
    protected function withDrawingsAndImages(string $html, string $url): array
    {
        $dom = preg_match('/<(?:img|noscript|svg|canvas|iframe)\b|role\s*=\s*["\']?img/i', $html) ? $this->load($html) : null;

        if ($dom === null) {
            return [$html, []];
        }

        $lazy = (new LazyImages())->apply($dom);
        [$drawn, $drawings] = (new Drawings())->apply($dom, $url);

        return [$lazy || $drawn ? str_replace('<?xml encoding="UTF-8">', '', (string) $dom->saveHTML()) : $html, $drawings];
    }

    /**
     * Remove a heading that repeats the title, and point links to places in
     * this page at the saved copy. Only those targets keep an id.
     *
     * @since 0.28.0
     */
    protected function tidy(string $content, string $url, ?string $title): string
    {
        $dom = $this->load('<div id="docket-root">'.$content.'</div>');

        if ($dom === null) {
            return $content;
        }

        $xpath = new DOMXPath($dom);
        $root = $this->first($xpath, "//div[@id='docket-root']");

        if (! $root instanceof DOMElement) {
            return $content;
        }

        $heading = $this->first($xpath, "(//div[@id='docket-root']//h1 | //div[@id='docket-root']//h2)[1]");

        if ($heading !== null && $title !== null && $this->clean($heading->textContent) === $this->clean($title)) {
            $heading->parentNode?->removeChild($heading);
        }

        $targets = [];

        foreach (iterator_to_array($xpath->query('.//*[@id or @name]', $root) ?: []) as $node) {
            if ($node instanceof DOMElement) {
                $targets[$node->getAttribute('id') ?: $node->getAttribute('name')] ??= $node;
                $node->removeAttribute('id');
            }
        }

        $page = strtok($url, '#');

        foreach (iterator_to_array($xpath->query('.//a[@href]', $root) ?: []) as $link) {
            if (! $link instanceof DOMElement) {
                continue;
            }

            [$address, $fragment] = array_pad(explode('#', $link->getAttribute('href'), 2), 2, '');

            if ($fragment === '' || ($address !== '' && $address !== $page)) {
                continue;
            }

            $target = $targets[$fragment] ?? $targets[rawurldecode($fragment)] ?? null;

            // The sanitizer unwraps spans, so the id goes on an element it keeps.
            while ($target !== null && ! in_array($target->tagName, HtmlSanitiser::ANCHORS, true)) {
                $target = $target->parentNode instanceof DOMElement && $target->parentNode !== $root ? $target->parentNode : null;
            }

            if ($target === null) {
                continue;
            }

            if ($target->getAttribute('id') === '') {
                $target->setAttribute('id', HtmlSanitiser::ANCHOR_PREFIX.substr(hash('sha256', $fragment), 0, 12));
            }

            $link->setAttribute('href', '#'.$target->getAttribute('id'));
        }

        $result = '';

        foreach ($root->childNodes as $child) {
            $result .= $dom->saveHTML($child);
        }

        return $result;
    }

    protected function load(string $html): ?DOMDocument
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded ? $dom : null;
    }

    protected function isPoorExtraction(?string $content, string $semanticContent): bool
    {
        if ($content === null || trim(strip_tags($content, '<img>')) === '') {
            return true;
        }

        $articleText = mb_strtolower(strip_tags($content));
        $contentWords = $this->wordCount($articleText);
        $semanticWords = $this->wordCount(strip_tags($semanticContent));

        return $semanticWords >= 80 && $contentWords < (int) ($semanticWords * 0.8);
    }

    protected function isLinkHeavyLandingPage(string $content): bool
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML('<?xml encoding="UTF-8">'.$content, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            return false;
        }

        $xpath = new DOMXPath($dom);
        $words = $this->wordCount(strip_tags($content));
        $headingNodes = $xpath->query('//h1 | //h2 | //h3 | //h4 | //h5 | //h6');
        $headings = $headingNodes === false ? 0 : $headingNodes->length;
        $links = $xpath->query('//a');
        $linkedWords = 0;

        foreach ($links ?: [] as $link) {
            $linkedWords += $this->wordCount($link->textContent);
        }

        // Long reference articles are also full of headings and links, but have far more text under each heading.
        return $words >= 200 && $headings >= 15 && $words < $headings * 100 && $linkedWords >= (int) ($words * 0.2);
    }

    protected function semanticContent(string $html, string $url): ?string
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            return null;
        }

        $xpath = new DOMXPath($dom);
        $candidates = $xpath->query('(//main | //article)[not(ancestor::main or ancestor::article)]');
        $best = null;
        $bestWords = 0;

        foreach ($candidates ?: [] as $candidate) {
            if (! $candidate instanceof DOMElement) {
                continue;
            }

            $copy = $candidate->cloneNode(true);
            if (! $copy instanceof DOMElement) {
                continue;
            }

            $copyDom = new DOMDocument('1.0', 'UTF-8');
            $copy = $copyDom->importNode($copy, true);
            $copyDom->appendChild($copy);
            $copyXpath = new DOMXPath($copyDom);
            foreach ($copyXpath->query('.//script | .//style | .//nav | .//footer | .//aside | .//form | .//*[@hidden] | .//*[@aria-hidden="true"] | .//*[@role="navigation" or @role="contentinfo" or @role="complementary"] | .//*[contains(concat(" ", normalize-space(@class), " "), " breadcrumb ")]') ?: [] as $remove) {
                $remove->parentNode?->removeChild($remove);
            }

            foreach ($copyXpath->query('.//*[@href] | .//*[@src]') ?: [] as $node) {
                if (! $node instanceof DOMElement) {
                    continue;
                }

                $attribute = $node->hasAttribute('src') ? 'src' : 'href';
                $resolved = $this->resolveUrl($node->getAttribute($attribute), $url, $node->tagName === 'a');
                if ($resolved === null) {
                    $node->removeAttribute($attribute);
                } else {
                    $node->setAttribute($attribute, $resolved);
                }
            }

            $text = trim(preg_replace('/\s+/u', ' ', $copy->textContent) ?? '');
            $words = $this->wordCount($text);
            if ($words > $bestWords) {
                $best = $copy;
                $bestWords = $words;
            }
        }

        if (! $best instanceof DOMElement || $bestWords < 20) {
            return null;
        }

        $wrapper = $best->ownerDocument;
        $result = '';
        foreach ($best->childNodes as $child) {
            $result .= $wrapper->saveHTML($child);
        }

        return $result !== '' ? $result : null;
    }

    /**
     * Convert the page to UTF-8 using the HTTP charset, else a <meta>
     * charset, else assume UTF-8 (falling back to Windows-1252 when the
     * bytes are not valid UTF-8, which covers most legacy pages).
     */
    public function toUtf8(string $html, ?string $charset): string
    {
        if ($charset === null && preg_match('/<meta[^>]+charset\s*=\s*["\']?\s*([a-z0-9_\-:.]+)/i', substr($html, 0, 4096), $match)) {
            $charset = $match[1];
        }

        $charset = strtolower(trim((string) $charset));

        if ($charset !== '' && ! in_array($charset, ['utf-8', 'utf8'], true)) {
            $encodings = array_map('strtolower', mb_list_encodings());

            if (in_array($charset, $encodings, true)) {
                return (string) mb_convert_encoding($html, 'UTF-8', $charset);
            }
        }

        if (! mb_check_encoding($html, 'UTF-8')) {
            return (string) mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
        }

        return $html;
    }

    /**
     * Metadata from <meta>, <html lang> and JSON-LD.
     *
     * @return array{title: string|null, author: string|null, site_name: string|null, description: string|null, image: string|null, language: string|null, published_at: CarbonImmutable|null}
     */
    protected function metadata(string $html): array
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($dom);
        $meta = fn (string ...$names): ?string => $this->firstMeta($xpath, $names);

        $jsonLd = $this->jsonLd($xpath);

        $titleNode = $this->first($xpath, '//title');

        $language = $this->attribute($xpath, '//html/@lang')
            ?? $meta('og:locale', 'content-language', 'language', 'dc.language');

        return [
            'title' => $meta('og:title', 'twitter:title') ?? $this->clean($titleNode?->textContent),
            'author' => $meta('author', 'article:author', 'dc.creator', 'parsely-author', 'sailthru.author'),
            'site_name' => $meta('og:site_name', 'application-name'),
            'description' => $meta('og:description', 'description', 'twitter:description'),
            'image' => $meta('og:image', 'og:image:url', 'twitter:image', 'twitter:image:src'),
            'language' => $this->normaliseLanguage($language),
            'published_at' => $this->parseDate(
                $meta('article:published_time', 'og:published_time', 'datepublished', 'date', 'dc.date', 'dc.date.issued', 'pubdate', 'parsely-pub-date', 'sailthru.date')
                ?? ($jsonLd['datePublished'] ?? null)
            ),
        ];
    }

    /**
     * @param  list<string>  $names
     */
    protected function firstMeta(DOMXPath $xpath, array $names): ?string
    {
        $found = [];

        foreach ($xpath->query('//meta[@content]') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $key = strtolower($node->getAttribute('property') ?: $node->getAttribute('name') ?: $node->getAttribute('itemprop') ?: $node->getAttribute('http-equiv'));

            if ($key === '') {
                continue;
            }

            $found[$key] ??= $this->clean($node->getAttribute('content'));
        }

        foreach ($names as $name) {
            if (($found[$name] ?? null) !== null) {
                return $found[$name];
            }
        }

        return null;
    }

    protected function attribute(DOMXPath $xpath, string $query): ?string
    {
        return $this->clean($this->first($xpath, $query)?->nodeValue);
    }

    protected function first(DOMXPath $xpath, string $query): ?DOMNode
    {
        $nodes = $xpath->query($query);

        return $nodes === false ? null : $nodes->item(0);
    }

    /**
     * The first JSON-LD object that looks like an article.
     *
     * @return array<string, mixed>
     */
    protected function jsonLd(DOMXPath $xpath): array
    {
        foreach ($xpath->query('//script[@type="application/ld+json"]') ?: [] as $node) {
            $data = json_decode((string) $node->textContent, true);

            if (! is_array($data)) {
                continue;
            }

            $candidates = array_is_list($data) ? $data : [$data];

            if (isset($data['@graph']) && is_array($data['@graph'])) {
                $candidates = array_merge($candidates, $data['@graph']);
            }

            foreach ($candidates as $candidate) {
                $types = is_array($candidate) ? (array) ($candidate['@type'] ?? []) : [];
                $types = array_map(
                    static fn (string $type): string => strtolower((string) preg_replace('~^.*[\\/#]~', '', $type)),
                    array_map('strval', $types)
                );

                if (is_array($candidate)
                    && array_intersect($types, ['article', 'blogposting', 'newsarticle']) !== []
                    && isset($candidate['datePublished'])
                    && is_string($candidate['datePublished'])) {
                    return $candidate;
                }
            }
        }

        return [];
    }

    protected function parseDate(?string $value): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }

        try {
            $date = CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }

        // Guard against junk ("0000-00-00", far-future placeholders).
        if ($date->year < 1990 || $date->isAfter(now()->addDay())) {
            return null;
        }

        return $date;
    }

    /**
     * "en_GB" and "EN-gb" become "en-GB"; anything that isn't a plausible
     * BCP 47 tag is dropped.
     */
    protected function normaliseLanguage(?string $language): ?string
    {
        if ($language === null) {
            return null;
        }

        $language = str_replace('_', '-', trim(explode(',', $language)[0]));

        if (! preg_match('/^([a-z]{2,3})(?:-([a-z0-9]{2,8}))?/i', $language, $match)) {
            return null;
        }

        $tag = strtolower($match[1]);

        if (isset($match[2])) {
            $tag .= '-'.(strlen($match[2]) === 2 ? strtoupper($match[2]) : $match[2]);
        }

        return $tag;
    }

    protected function absoluteHttpUrl(?string $url, string $base): ?string
    {
        return $this->resolveUrl($url, $base);
    }

    protected function resolveUrl(?string $value, string $base, bool $allowMailto = false): ?string
    {
        if ($value === null || strlen($value) > 2048) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (preg_match('#^(?:https?:)?//#i', $value)) {
            $resolved = str_starts_with($value, '//')
                ? (parse_url($base, PHP_URL_SCHEME) ?: 'https').':'.$value
                : $value;

            return filter_var($resolved, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $resolved) ? $resolved : null;
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $value)) {
            return $allowMailto && preg_match('#^(?:mailto|tel):#i', $value) ? $value : null;
        }

        $scheme = parse_url($base, PHP_URL_SCHEME);
        $host = parse_url($base, PHP_URL_HOST);
        if (! in_array($scheme, ['http', 'https'], true) || ! is_string($host)) {
            return null;
        }

        $authority = $scheme.'://'.$host.(parse_url($base, PHP_URL_PORT) ? ':'.parse_url($base, PHP_URL_PORT) : '');
        if (str_starts_with($value, '#')) {
            return $authority.(parse_url($base, PHP_URL_PATH) ?: '/').$value;
        }

        $parts = parse_url($value);
        $path = $parts['path'] ?? '';
        if ($path === '') {
            $path = parse_url($base, PHP_URL_PATH) ?: '/';
        } elseif (! str_starts_with($path, '/')) {
            $basePath = parse_url($base, PHP_URL_PATH) ?: '/';
            $path = substr($basePath, 0, (int) strrpos($basePath, '/') + 1).$path;
        }

        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($segments);

                continue;
            }
            $segments[] = $segment;
        }

        $resolved = $authority.'/'.implode('/', $segments);
        if (isset($parts['query'])) {
            $resolved .= '?'.$parts['query'];
        }
        if (isset($parts['fragment'])) {
            $resolved .= '#'.$parts['fragment'];
        }

        return strlen($resolved) <= 2048 ? $resolved : null;
    }

    protected function wordCount(string $text): int
    {
        return preg_match_all('/[\p{L}\p{N}]+/u', $text) ?: 0;
    }

    protected function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        return $value === '' ? null : $value;
    }

    protected function limit(?string $value): ?string
    {
        return $value === null ? null : mb_substr($value, 0, 255);
    }
}
