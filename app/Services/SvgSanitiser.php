<?php

namespace App\Services;

use DOMElement;
use DOMNode;
use DOMText;
use Masterminds\HTML5;

/**
 * Rebuilds inline SVG as a new string from an allow-list, for charts that
 * can be drawn on their own. Nothing of the source markup is copied: every
 * element and attribute is written out again, and every value has to match
 * the pattern for its kind, so no script, style, link, reference or url()
 * can survive. Drawings that need any of those are refused.
 *
 * @since 0.32.0
 */
class SvgSanitiser
{
    /**
     * Largest width or height still taken for an icon.
     *
     * @since 0.32.0
     */
    private const ICON_SIZE = 64;

    /**
     * Bounds on one drawing.
     *
     * @since 0.32.0
     */
    private const MAX_NODES = 4000;

    private const MAX_DEPTH = 32;

    private const MAX_BYTES = 300_000;

    /**
     * Elements written out, apart from the root.
     *
     * @since 0.32.0
     */
    private const ELEMENTS = ['g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan', 'title', 'desc'];

    private const SHAPES = ['path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon'];

    /**
     * A drawing holding one of these would lose part of what it shows.
     *
     * @since 0.32.0
     */
    private const REFUSED = ['svg', 'use', 'image', 'foreignobject', 'style'];

    private const NUMBER = '[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?';

    private const LENGTH = '/^'.self::NUMBER.'(?:px|pt|em|ex|%)?$/D';

    private const LIST = '/^[0-9eE+\-.,\s%]*$/D';

    private const PAINT = '/^(?:none|currentColor|transparent|inherit|#[0-9a-f]{3,8}|[a-z]{3,20}|(?:rgb|rgba|hsl|hsla)\([0-9.,%\s\/]*\))$/iD';

    private const KEYWORD = '/^[a-zA-Z\- ]{1,40}$/D';

    /**
     * Attributes written out, and the pattern each value must match.
     *
     * @since 0.32.0
     */
    private const ATTRIBUTES = [
        'x' => self::LIST, 'y' => self::LIST, 'dx' => self::LIST, 'dy' => self::LIST,
        'x1' => self::LENGTH, 'y1' => self::LENGTH, 'x2' => self::LENGTH, 'y2' => self::LENGTH,
        'cx' => self::LENGTH, 'cy' => self::LENGTH, 'r' => self::LENGTH, 'rx' => self::LENGTH, 'ry' => self::LENGTH,
        'width' => self::LENGTH, 'height' => self::LENGTH,
        'd' => '/^[MmLlHhVvCcSsQqTtAaZz0-9eE+\-.,\s]*$/D',
        'points' => self::LIST,
        'transform' => '/^(?:\s*,?\s*(?:translate|scale|rotate|matrix|skewX|skewY)\s*\([0-9eE+\-.,\s]*\))*\s*$/D',
        'fill' => self::PAINT,
        'stroke' => self::PAINT,
        'stroke-width' => self::LENGTH,
        'stroke-linecap' => self::KEYWORD,
        'stroke-linejoin' => self::KEYWORD,
        'stroke-dasharray' => '/^(?:none|[0-9.,\s%]*)$/D',
        'stroke-dashoffset' => self::LENGTH,
        'stroke-miterlimit' => self::LENGTH,
        'fill-rule' => self::KEYWORD,
        'fill-opacity' => self::LENGTH,
        'stroke-opacity' => self::LENGTH,
        'opacity' => self::LENGTH,
        'font-size' => self::LENGTH,
        'font-family' => '/^[\w ,\'"\-]{1,200}$/D',
        'font-weight' => '/^(?:normal|bold|bolder|lighter|[1-9]00)$/D',
        'font-style' => self::KEYWORD,
        'text-anchor' => self::KEYWORD,
        'dominant-baseline' => self::KEYWORD,
        'vector-effect' => self::KEYWORD,
    ];

    private int $nodes = 0;

    private bool $refused = false;

    private bool $drawn = false;

    /**
     * The drawing rebuilt, or null when it cannot or should not be kept.
     *
     * @since 0.32.0
     */
    public function rebuild(DOMElement $svg): ?string
    {
        $this->nodes = 0;
        $this->refused = false;
        $this->drawn = false;

        $source = $this->attributes($svg);
        $viewBox = $this->viewBox($source);

        if ($viewBox === null || $this->isIcon($svg) || $this->isRemoved($svg) || ! $this->isChartLike($svg, $source)) {
            return null;
        }

        $attributes = ['xmlns' => 'http://www.w3.org/2000/svg', 'viewBox' => $viewBox, 'role' => 'img'];

        // Written in pixels, so a second pass measures the same drawing.
        foreach ($this->size($source) as $name => $pixels) {
            $attributes[$name] = $this->number($pixels);
        }

        if (preg_match('/^(?:none|x(?:Min|Mid|Max)Y(?:Min|Mid|Max))(?: (?:meet|slice))?$/D', $source['preserveaspectratio'] ?? '')) {
            $attributes['preserveAspectRatio'] = $source['preserveaspectratio'];
        }

        $label = trim($source['aria-label'] ?? '');

        if ($label !== '') {
            $attributes['aria-label'] = mb_substr($label, 0, 500);
        }

        // A drawing that starts transparent is waiting to fade in.
        $faded = is_numeric($source['opacity'] ?? null) && (float) $source['opacity'] === 0.0;
        $presentation = $this->presentation($source, ['width', 'height', 'x', 'y', 'transform', ...($faded ? ['opacity'] : [])]);
        $attributes += $presentation + ['fill' => 'currentColor'];

        $styled = isset($source['class']) || isset($source['style']);
        $inner = $this->children($svg, $this->paint($source, $presentation, []), $styled, false, 1);

        if ($this->refused || ! $this->drawn) {
            return null;
        }

        $result = '<svg'.$this->write($attributes).'>'.$inner.'</svg>';

        return strlen($result) <= self::MAX_BYTES && stripos($result, 'url(') === false ? $result : null;
    }

    /**
     * Whether the drawing is an icon or a hidden sprite sheet, not a chart.
     *
     * @since 0.32.0
     */
    public function isIcon(DOMElement $svg): bool
    {
        $source = $this->attributes($svg);
        $sizes = $this->size($source);
        $box = preg_split('/[\s,]+/', trim($source['viewbox'] ?? '')) ?: [];
        $box = count($box) === 4 && (float) $box[2] > 0 && (float) $box[3] > 0 ? [(float) $box[2], (float) $box[3]] : null;

        if ($sizes === []) {
            $sizes = $box ?? [];
        } elseif ($box !== null && isset($sizes['width']) !== isset($sizes['height'])) {
            // The side not given follows the drawing's shape.
            $sizes[] = isset($sizes['width']) ? $sizes['width'] * $box[1] / $box[0] : $sizes['height'] * $box[0] / $box[1];
        }

        if ($sizes === []) {
            // A sprite reference with no size of its own.
            return $svg->getElementsByTagName('use')->length > 0;
        }

        return max($sizes) <= self::ICON_SIZE;
    }

    /**
     * Whether the element is taken out of the page altogether.
     *
     * @since 0.32.0
     */
    public function isRemoved(DOMElement $element): bool
    {
        $source = $this->attributes($element);

        return strtolower(trim($source['display'] ?? '')) === 'none'
            || preg_match('/(?:^|;)\s*display\s*:\s*none\s*(?:!|;|$)/i', $source['style'] ?? '') === 1;
    }

    /**
     * Whether the element is not drawn at all.
     *
     * @since 0.32.0
     */
    public function isHidden(DOMElement $element): bool
    {
        $source = $this->attributes($element);
        $opacity = trim($source['opacity'] ?? '');

        return strtolower(trim($source['display'] ?? '')) === 'none'
            || strtolower(trim($source['visibility'] ?? '')) === 'hidden'
            || (is_numeric($opacity) && (float) $opacity === 0.0)
            || preg_match('/(?:^|;)\s*(?:display\s*:\s*none|visibility\s*:\s*hidden|opacity\s*:\s*0*\.?0+%?)\s*(?:!|;|$)/i', $source['style'] ?? '') === 1;
    }

    /**
     * The width and height given, in pixels. One relative to the page is left
     * out, for the view box to settle.
     *
     * @since 0.32.0
     *
     * @param  array<string, string>  $source
     * @return array<string, float>
     */
    private function size(array $source): array
    {
        $units = ['' => 1, 'px' => 1, 'pt' => 4 / 3, 'em' => 16, 'rem' => 16, 'ex' => 8];
        $sizes = [];

        foreach (['width', 'height'] as $name) {
            $value = strtolower(trim($source[$name] ?? ''));

            if ($value === '') {
                continue;
            }

            if (preg_match('/^(\d+(?:\.\d*)?|\.\d+)(px|pt|em|rem|ex)?$/D', $value, $match)) {
                $sizes[$name] = (float) $match[1] * $units[$match[2] ?? ''];
            }
        }

        return $sizes;
    }

    /**
     * A number as an attribute value.
     *
     * @since 0.32.0
     */
    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }

    /**
     * The paint in force on an element. Paint its style sets differently from
     * its attributes is lost in the copy, so it counts as unknown.
     *
     * @since 0.32.0
     *
     * @param  array<string, string>  $source
     * @param  array<string, string>  $attributes
     * @param  array<string, string>  $inherited
     * @return array<string, string>
     */
    private function paint(array $source, array $attributes, array $inherited): array
    {
        $paint = array_intersect_key($attributes, ['fill' => 1, 'stroke' => 1]) + $inherited;

        foreach (['fill', 'stroke'] as $name) {
            if (preg_match('/(?:^|;)\s*'.$name.'\s*:\s*([^;!]+)/i', $source['style'] ?? '', $match)
                && strcasecmp(trim($match[1]), $attributes[$name] ?? '') !== 0) {
                unset($paint[$name]);
            }
        }

        return $paint;
    }

    /**
     * Swap each drawing in article HTML for a random token, so nothing else
     * has to parse it. Drawings that cannot be kept are removed.
     *
     * @since 0.32.0
     *
     * @return array{0: string, 1: array<string, string>} the HTML and the markup for each token
     */
    public function extract(string $html): array
    {
        if (stripos($html, '<svg') === false) {
            return [$html, []];
        }

        $parser = new HTML5(['disable_html_ns' => true]);
        $fragment = $parser->loadHTMLFragment($html);
        $kept = [];
        $found = [];
        $stack = [$fragment];

        while ($stack !== []) {
            foreach (iterator_to_array(array_pop($stack)->childNodes) as $node) {
                if (! $node instanceof DOMElement) {
                    continue;
                }

                if ($this->name($node) === 'svg') {
                    $found[] = $node;
                } else {
                    $stack[] = $node;
                }
            }
        }

        $prefix = 'docketsvg'.bin2hex(random_bytes(12));

        foreach ($found as $index => $svg) {
            $markup = $this->rebuild($svg);
            $token = '';

            if ($markup !== null) {
                $token = $prefix.'n'.$index.'z';
                $kept[$token] = $markup;
            }

            $svg->parentNode?->replaceChild($svg->ownerDocument->createTextNode($token), $svg);
        }

        return [$parser->saveHTML($fragment), $kept];
    }

    /**
     * A node's name in lowercase, whatever namespace the parser gave it.
     *
     * @since 0.32.0
     */
    private function name(DOMNode $node): string
    {
        return strtolower((string) ($node->localName ?? $node->nodeName));
    }

    /**
     * The element's attributes by lowercase name; parsers differ on case.
     *
     * @since 0.32.0
     *
     * @return array<string, string>
     */
    private function attributes(DOMElement $element): array
    {
        $attributes = [];

        foreach ($element->attributes ?? [] as $attribute) {
            $attributes[strtolower($attribute->nodeName)] = (string) $attribute->nodeValue;
        }

        return $attributes;
    }

    /**
     * The view box, or one made from the width and height.
     *
     * @since 0.32.0
     *
     * @param  array<string, string>  $source
     */
    private function viewBox(array $source): ?string
    {
        $number = self::NUMBER;
        $box = trim($source['viewbox'] ?? '');

        if (preg_match("/^{$number}(?:[\s,]+{$number}){3}$/D", $box)) {
            return $box;
        }

        $sizes = $this->size($source);

        return isset($sizes['width'], $sizes['height']) ? '0 0 '.$this->number($sizes['width']).' '.$this->number($sizes['height']) : null;
    }

    /**
     * Whether it carries information: labelled, lettered or in a figure.
     *
     * @since 0.32.0
     *
     * @param  array<string, string>  $source
     */
    private function isChartLike(DOMElement $svg, array $source): bool
    {
        if (in_array($source['role'] ?? '', ['presentation', 'none'], true)) {
            return false;
        }

        if ($svg->getElementsByTagName('text')->length > 0) {
            return true;
        }

        for ($node = $svg->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
            if ($this->name($node) === 'figure') {
                return true;
            }
        }

        return ($source['aria-hidden'] ?? '') !== 'true'
            && (($source['role'] ?? '') === 'img' || trim($source['aria-label'] ?? '') !== '');
    }

    /**
     * The allowed attributes with acceptable values. A paint that points
     * elsewhere or needs the page's CSS refuses the whole drawing.
     *
     * @since 0.32.0
     *
     * @param  array<string, string>  $source
     * @param  list<string>  $skip
     * @return array<string, string>
     */
    private function presentation(array $source, array $skip = []): array
    {
        $kept = [];

        foreach (self::ATTRIBUTES as $name => $pattern) {
            if (! isset($source[$name]) || in_array($name, $skip, true)) {
                continue;
            }

            $value = trim($source[$name]);

            if (preg_match($pattern, $value)) {
                $kept[$name] = $value;
            } elseif ($name === 'fill' || $name === 'stroke') {
                $this->refused = true;
            }
        }

        return $kept;
    }

    /**
     * Write out the allowed content of an element.
     *
     * @since 0.32.0
     *
     * @param  array<string, string>  $inherited  paint set on ancestors
     * @param  bool  $styled  whether the page's CSS may paint this branch
     * @param  bool  $text  whether character data belongs here
     */
    private function children(DOMElement $element, array $inherited, bool $styled, bool $text, int $depth): string
    {
        $result = '';

        if ($depth > self::MAX_DEPTH) {
            $this->refused = true;
        }

        foreach ($element->childNodes as $child) {
            if ($this->refused || ++$this->nodes > self::MAX_NODES) {
                $this->refused = true;

                return '';
            }

            if ($child instanceof DOMText) {
                if ($text) {
                    $result .= $this->escape($child->data);
                }

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $name = $this->name($child);

            if (in_array($name, self::REFUSED, true)) {
                $this->refused = true;

                return '';
            }

            // Links and switches only wrap what is drawn.
            if (in_array($name, ['a', 'switch', 'textpath'], true)) {
                $result .= $this->children($child, $inherited, $styled, $text, $depth + 1);

                continue;
            }

            if (! in_array($name, self::ELEMENTS, true)) {
                continue;
            }

            $source = $this->attributes($child);

            if ($this->isHidden($child)) {
                continue;
            }

            $attributes = $this->presentation($source);
            $paint = $this->paint($source, $attributes, $inherited);

            $css = $styled || isset($source['class']) || isset($source['style']);

            if (in_array($name, self::SHAPES, true)) {
                $stroked = isset($paint['stroke']) && $paint['stroke'] !== 'none';
                $filled = isset($paint['fill']) && $paint['fill'] !== 'none';
                // Without a fill of its own a shape is painted solid, whatever its stroke.
                $complete = $name === 'line' ? $stroked : isset($paint['fill']) && ($filled || $stroked);

                // A lone stroke on an open path is a line chart; ancestor CSS we cannot
                // see usually turns its fill off, and without that it paints solid.
                $open = in_array($name, ['path', 'polyline'], true) && $stroked && ! isset($paint['fill']);

                if ($open || ($css && ! $complete)) {
                    $this->refused = true;

                    return '';
                }

                $this->drawn = true;
            }

            $writes = in_array($name, ['text', 'tspan', 'title', 'desc'], true);
            $inner = $this->children($child, $paint, $css, $writes, $depth + 1);

            if ($name === 'text' && trim($child->textContent) !== '') {
                $this->drawn = true;
            }

            $result .= '<'.$name.$this->write($attributes).'>'.$inner.'</'.$name.'>';
        }

        return $result;
    }

    /**
     * Attributes as markup.
     *
     * @since 0.32.0
     *
     * @param  array<string, string>  $attributes
     */
    private function write(array $attributes): string
    {
        $result = '';

        foreach ($attributes as $name => $value) {
            $result .= ' '.$name.'="'.$this->escape($value).'"';
        }

        return $result;
    }

    /**
     * Text safe in both HTML and XML.
     *
     * @since 0.32.0
     */
    private function escape(string $text): string
    {
        $text = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($text, 'UTF-8'));

        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
