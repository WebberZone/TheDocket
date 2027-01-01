<?php

namespace App\Services\Extraction;

use App\Services\SvgSanitiser;
use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;

/**
 * Settles every drawing while the page still has its classes and styles:
 * inline SVG that stands on its own is rebuilt, a chart that cannot be kept
 * becomes a note linking to the original, and other SVG goes.
 *
 * @since 0.32.0
 */
class Drawings
{
    /**
     * Chart services embedded as frames.
     *
     * @since 0.32.0
     */
    private const FRAMES = '#^(?:https?:)?//(?:[a-z0-9\-]+\.)*(?:datawrapper\.de|datawrapper\.dwcdn\.net|flourish\.studio|flo\.uri\.sh)(?:[/?\#]|$)#i';

    /**
     * Most notes one page gets.
     *
     * @since 0.32.0
     */
    private const MAX_NOTES = 100;

    /**
     * Class names of wrappers a note stays inside.
     *
     * @since 0.32.0
     */
    private const ASIDE_CLASS = '/comment|sidebar|footer|masthead|menu/i';

    /**
     * Class names that mark a chart, whole or as a hyphenated part.
     *
     * @since 0.32.0
     */
    private const CHART_CLASS = '/(?:^|[\s_\-])(?:chart|graph)s?(?:$|[\s_\-])|(?:^|\s)(?:highcharts-container|recharts-wrapper)(?:$|\s)/i';

    /**
     * Settle the page's drawings.
     *
     * @since 0.32.0
     *
     * @return array{0: bool, 1: array<string, string>} whether the page changed, and
     *                                                  the markup to put back for each token
     */
    public function apply(DOMDocument $dom, string $url): array
    {
        $xpath = new DOMXPath($dom);
        $sanitiser = new SvgSanitiser();
        $changed = false;
        $charts = [];
        $styled = [];
        $rebuilt = [];
        $dropped = [];

        foreach (iterator_to_array($xpath->query('//svg[not(ancestor::svg)]') ?: []) as $svg) {
            if (! $svg instanceof DOMElement) {
                continue;
            }

            $markup = $sanitiser->rebuild($svg);

            if ($markup !== null) {
                $rebuilt[spl_object_id($svg)] = [$svg, $markup];

                continue;
            }

            $dropped[] = $svg;

            if (! $sanitiser->isIcon($svg) && ! $sanitiser->isRemoved($svg) && $this->container($svg) !== null) {
                $charts[] = $svg;
            }
        }

        // A drawing made of styled elements, which only its label describes.
        foreach (iterator_to_array($xpath->query('//body//*[@role="img"]') ?: []) as $node) {
            if ($node instanceof DOMElement && $this->isStyledDrawing($node, $rebuilt, $sanitiser)) {
                $styled[] = $node;
            }
        }

        foreach ($xpath->query('//body//canvas') ?: [] as $canvas) {
            if ($canvas instanceof DOMElement && $this->isChartCanvas($canvas)) {
                $charts[] = $canvas;
            }
        }

        foreach ($xpath->query('//body//iframe') ?: [] as $frame) {
            if ($frame instanceof DOMElement && preg_match(self::FRAMES, trim($frame->getAttribute('src') ?: $frame->getAttribute('data-src')))) {
                $charts[] = $frame;
            }
        }

        // Extraction drops elements without words, and unwraps or rewrites others,
        // so kept drawings and notes both travel as tokens.
        $tokens = [];
        $kept = [];
        $prefix = 'docketdrawing'.bin2hex(random_bytes(12));

        foreach (array_values($rebuilt) as $index => [$svg, $markup]) {
            $token = $prefix.'s'.$index.'z';
            $tokens[$token] = $markup;
            $node = $dom->createTextNode($token);
            $kept[spl_object_id($node)] = $node;
            $svg->parentNode?->replaceChild($node, $svg);
            $changed = true;
        }

        $figures = $this->figuresWithPictures($xpath, $kept);
        $note = $this->note($url);
        $paragraphs = [];

        // Outermost first, so a note is not removed along with its wrapper.
        foreach ([...$styled, ...$charts] as $index => $chart) {
            // Already inside a drawing that was replaced, or shown by a picture.
            if (! $this->isAttached($chart) || $this->hasPicture($chart, $figures, $kept)) {
                continue;
            }

            // Canvases stacked on one another are layers of one chart.
            if ($chart->tagName === 'canvas' && in_array($this->before($chart), $paragraphs, true)) {
                $chart->parentNode?->removeChild($chart);

                continue;
            }

            if (count($paragraphs) === self::MAX_NOTES) {
                continue;
            }

            $token = $prefix.'c'.$index.'z';
            $tokens[$token] = $note;

            $paragraph = $dom->createElement('p');
            $paragraph->appendChild($dom->createTextNode($token));
            $chart->parentNode?->replaceChild($paragraph, $chart);
            $paragraphs[] = $paragraph;
            $changed = true;
        }

        // Only now: a wrapper is bare once every layer in it has gone.
        foreach ($paragraphs as $paragraph) {
            $this->hoist($paragraph);
        }

        foreach ($dropped as $svg) {
            if ($this->isAttached($svg)) {
                $svg->parentNode?->removeChild($svg);
                $changed = true;
            }
        }

        return [$changed, $tokens];
    }

    /**
     * Take a note out of wrappers that hold nothing else: extraction judges
     * them by their class names and would throw the note away with them.
     *
     * @since 0.32.0
     */
    private function hoist(DOMElement $note): void
    {
        while (($wrapper = $note->parentNode) instanceof DOMElement && $wrapper->parentNode !== null) {
            $names = trim($wrapper->getAttribute('class').' '.$wrapper->getAttribute('id'));

            // Extraction discards what the page never showed, note and all.
            if (! in_array($wrapper->tagName, ['div', 'section', 'span'], true)
                || $wrapper->hasAttribute('hidden')
                || $wrapper->getAttribute('aria-hidden') === 'true'
                || preg_match('/display\s*:\s*none/i', $wrapper->getAttribute('style'))
                || ($names !== '' && ! preg_match(self::CHART_CLASS, $names))
                || preg_match(self::ASIDE_CLASS, $names)) {
                return;
            }

            foreach ($wrapper->childNodes as $child) {
                if ($child !== $note && ($child instanceof DOMElement || ($child instanceof DOMText && trim($child->data) !== ''))) {
                    return;
                }
            }

            $wrapper->parentNode->replaceChild($note, $wrapper);
        }
    }

    /**
     * What sits right before the element, ignoring blank space and comments.
     *
     * @since 0.32.0
     */
    private function before(DOMElement $element): ?DOMNode
    {
        $node = $element->previousSibling;

        while ($node instanceof DOMComment || ($node instanceof DOMText && trim($node->data) === '')) {
            $node = $node->previousSibling;
        }

        return $node;
    }

    /**
     * The figures that already show something, gathered once so a page full of
     * canvases is not rescanned for each one.
     *
     * @since 0.32.0
     *
     * @param  array<int, DOMText>  $kept  stand-ins for the kept drawings
     * @return array<int, DOMElement>
     */
    private function figuresWithPictures(DOMXPath $xpath, array $kept): array
    {
        $figures = [];
        $images = iterator_to_array($xpath->query('//body//img | //body//picture | //body//video') ?: []);

        foreach ([...$images, ...array_values($kept)] as $node) {
            for ($parent = $node->parentNode; $parent instanceof DOMElement; $parent = $parent->parentNode) {
                if ($parent->tagName === 'figure') {
                    $figures[spl_object_id($parent)] = $parent;
                }
            }
        }

        return $figures;
    }

    /**
     * Whether a picture already stands for this chart: one anywhere in its
     * figure, else one right beside it. A broad wrapper's other pictures do
     * not count.
     *
     * @since 0.32.0
     *
     * @param  array<int, DOMElement>  $figures
     * @param  array<int, DOMText>  $kept
     */
    private function hasPicture(DOMElement $chart, array $figures, array $kept): bool
    {
        $container = $this->container($chart);

        if ($container?->tagName === 'figure' && isset($figures[spl_object_id($container)])) {
            return true;
        }

        foreach (['previousSibling', 'nextSibling'] as $direction) {
            $node = $chart->{$direction};

            while ($node instanceof DOMComment || ($node instanceof DOMText && trim($node->data) === '')) {
                $node = $node->{$direction};
            }

            if ($node !== null && $this->isPicture($node, $kept)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a node is a picture, a kept drawing or a link around a picture.
     *
     * @since 0.32.0
     *
     * @param  array<int, DOMText>  $kept
     */
    private function isPicture(DOMNode $node, array $kept): bool
    {
        if ($node instanceof DOMText) {
            return isset($kept[spl_object_id($node)]);
        }

        if (! $node instanceof DOMElement) {
            return false;
        }

        return in_array($node->tagName, ['img', 'picture', 'video'], true)
            || ($node->tagName === 'a' && $node->getElementsByTagName('img')->length > 0);
    }

    /**
     * The figure or chart element a drawing belongs to.
     *
     * @since 0.32.0
     */
    private function container(DOMElement $node): ?DOMElement
    {
        for ($parent = $node->parentNode; $parent instanceof DOMElement; $parent = $parent->parentNode) {
            if (in_array($parent->tagName, ['body', 'main', 'article'], true)) {
                break;
            }

            if ($parent->tagName === 'figure' || preg_match(self::CHART_CLASS, $parent->getAttribute('class'))) {
                return $parent;
            }
        }

        return null;
    }

    /**
     * Whether an element labelled as an image is a chart drawn with CSS, or
     * with SVG that cannot be kept, and has no words of its own.
     *
     * @since 0.32.0
     *
     * @param  array<int, array{0: DOMElement, 1: string}>  $rebuilt
     */
    private function isStyledDrawing(DOMElement $node, array $rebuilt, SvgSanitiser $sanitiser): bool
    {
        if (in_array($node->tagName, ['img', 'svg', 'canvas'], true)
            || $this->container($node) === null
            || $node->getElementsByTagName('*')->length === 0
            || trim($node->textContent) !== '') {
            return false;
        }

        foreach (['img', 'picture', 'video'] as $tag) {
            if ($node->getElementsByTagName($tag)->length > 0) {
                return false;
            }
        }

        $drawings = $node->getElementsByTagName('svg');

        foreach ($drawings as $svg) {
            if (isset($rebuilt[spl_object_id($svg)]) || $sanitiser->isIcon($svg)) {
                return false;
            }
        }

        return $drawings->length > 0 || $node->getElementsByTagName('*')->length > 1;
    }

    /**
     * Whether a canvas holds a chart: not a tiny or hidden one, and marked as
     * such by its figure, chart wrapper or label. Others are page decoration.
     *
     * @since 0.32.0
     */
    private function isChartCanvas(DOMElement $canvas): bool
    {
        foreach (['width', 'height'] as $name) {
            if (ctype_digit($canvas->getAttribute($name)) && (int) $canvas->getAttribute($name) <= 64) {
                return false;
            }
        }

        $role = $canvas->getAttribute('role');

        if ($canvas->getAttribute('aria-hidden') === 'true' || in_array($role, ['presentation', 'none'], true)) {
            return false;
        }

        return $role !== '' || $canvas->getAttribute('aria-label') !== '' || $this->container($canvas) !== null;
    }

    /**
     * Whether a node is still part of the page.
     *
     * @since 0.32.0
     */
    private function isAttached(DOMElement $node): bool
    {
        for ($parent = $node->parentNode; $parent !== null; $parent = $parent->parentNode) {
            if ($parent instanceof DOMDocument) {
                return true;
            }
        }

        return false;
    }

    /**
     * The note that stands where a chart was. Its link drops any fragment, so
     * it cannot be pointed at a heading of the saved copy.
     *
     * @since 0.32.0
     */
    private function note(string $url): string
    {
        $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return '<em>'.$escape(__('This chart can’t be shown in the reading copy.')).' <a href="'.$escape(explode('#', $url)[0]).'">'
            .$escape(__('See it on the original page')).'</a></em>';
    }
}
