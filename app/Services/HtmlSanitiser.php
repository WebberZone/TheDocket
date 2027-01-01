<?php

namespace App\Services;

use App\Support\AnchorId;
use App\Support\OriginalImageAddress;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Allow-list sanitizer for stored article HTML. Article markup comes from
 * arbitrary third-party pages and is rendered unescaped in the reader, so
 * everything not listed here goes: scripts, styles, event handlers, forms,
 * frames, embeds and every attribute that isn't named below. Inline SVG never
 * reaches this allow-list: SvgSanitiser rebuilds the drawings that stand on
 * their own, and they go back in afterwards.
 *
 * Unknown wrapper elements (div, span, section...) are unwrapped rather
 * than dropped, so their text survives; the explicitly dropped elements go
 * with everything inside them.
 */
class HtmlSanitiser
{
    /**
     * Elements a same-page link may point at, and what their ids start with.
     */
    public const ANCHORS = ['a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li', 'p', 'sup'];

    public const ANCHOR_PREFIX = 'ref-';

    /**
     * Allowed elements and the attributes each may keep.
     */
    public const ALLOWED = [
        'a' => ['href', 'title'],
        'abbr' => ['title'],
        'b' => [],
        'blockquote' => ['cite'],
        'br' => [],
        'caption' => [],
        'cite' => [],
        'code' => [],
        'dd' => [],
        'del' => [],
        'details' => [],
        'dl' => [],
        'dt' => [],
        'em' => [],
        'figcaption' => [],
        'figure' => [],
        'h1' => [],
        'h2' => [],
        'h3' => [],
        'h4' => [],
        'h5' => [],
        'h6' => [],
        'hr' => [],
        'i' => [],
        'img' => ['src', 'alt', 'title', 'width', 'height', ImageLocaliser::ORIGINAL],
        'ins' => [],
        'kbd' => [],
        'li' => [],
        'mark' => [],
        'ol' => ['start', 'reversed'],
        'p' => [],
        'pre' => [],
        'q' => ['cite'],
        's' => [],
        'samp' => [],
        'small' => [],
        'strong' => [],
        'sub' => [],
        'summary' => [],
        'sup' => [],
        'table' => [],
        'tbody' => [],
        'td' => ['colspan', 'rowspan'],
        'tfoot' => [],
        'th' => ['colspan', 'rowspan', 'scope'],
        'thead' => [],
        'time' => ['datetime'],
        'tr' => [],
        'u' => [],
        'ul' => [],
        'var' => [],
    ];

    /**
     * Removed together with their contents.
     */
    public const DROPPED = [
        'applet', 'audio', 'base', 'button', 'canvas', 'dialog', 'embed',
        'form', 'frame', 'frameset', 'head', 'iframe', 'input', 'link',
        'map', 'math', 'meta', 'nav', 'noscript', 'object', 'option',
        'param', 'script', 'select', 'source', 'style', 'svg', 'template',
        'textarea', 'title', 'track', 'video',
    ];

    protected ?HtmlSanitizer $sanitizer = null;

    public function sanitise(string $html): string
    {
        $this->sanitizer ??= new HtmlSanitizer($this->config());

        [$html, $drawings] = (new SvgSanitiser())->extract($html);

        // A link within the article stays in this tab.
        $clean = (string) preg_replace_callback(
            '/<a\s[^>]*href="#'.self::ANCHOR_PREFIX.'[^"]*"[^>]*>/',
            static fn (array $match): string => (string) preg_replace('/\s(?:target|rel)="[^"]*"/', '', $match[0]),
            $this->sanitizer->sanitize($html)
        );

        return trim(strtr($clean, $drawings));
    }

    /**
     * Plain text from article HTML, with block elements on their own lines,
     * for the search index, word count and excerpt.
     */
    public static function toText(string $html): string
    {
        // Chart labels are not prose.
        $html = (string) preg_replace('~<svg\b[^>]*>.*?</svg>~is', ' ', $html);
        $html = (string) preg_replace('/<(br|hr)\b[^>]*>/i', "\n", $html);
        $html = (string) preg_replace(
            '/<\/(p|div|h[1-6]|li|dt|dd|blockquote|pre|tr|figure|figcaption|table|section|article|ul|ol)>/i',
            "$0\n",
            $html
        );

        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $text);
        $text = (string) preg_replace('/ *\n */', "\n", $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }

    /**
     * Words in a block of text. Counts runs of letters and digits (with
     * inner apostrophes), which works for any script that uses spaces.
     */
    public static function wordCount(string $text): int
    {
        return (int) preg_match_all("/[\\p{L}\\p{N}]+(?:['’][\\p{L}]+)*/u", $text);
    }

    protected function config(): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig())
            // Unknown elements are unwrapped, keeping their text.
            ->defaultAction(HtmlSanitizerAction::Block)
            // The page was already capped at download; the sanitizer's own
            // 20 KB default would truncate most articles.
            ->withMaxInputLength(-1)
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowMediaSchemes(['http', 'https'])
            ->allowRelativeLinks()
            // Localized images point at this app's own image route.
            ->allowRelativeMedias()
            ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
            ->forceAttribute('a', 'target', '_blank')
            ->forceAttribute('img', 'loading', 'lazy')
            // The sanitizer checks addresses only in the attributes it knows.
            ->withAttributeSanitizer(new OriginalImageAddress());

        $config = $config->withAttributeSanitizer(new AnchorId());

        foreach (self::ALLOWED as $element => $attributes) {
            if (in_array($element, self::ANCHORS, true)) {
                $attributes[] = 'id';
            }

            $config = $config->allowElement($element, $attributes);
        }

        foreach (self::DROPPED as $element) {
            $config = $config->dropElement($element);
        }

        return $config;
    }
}
