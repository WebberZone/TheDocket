<?php

namespace App\Services\Extraction;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Puts the real address on images a page loads late, before either
 * extraction path reads the page.
 *
 * @since 0.32.0
 */
class LazyImages
{
    /**
     * The widest srcset candidate worth downloading.
     *
     * @since 0.32.0
     */
    private const MAX_WIDTH = 1600;

    /**
     * Attributes that could otherwise override the chosen address.
     *
     * @since 0.32.0
     */
    private const LAZY_ATTRIBUTES = ['data-src', 'data-lazy-src', 'data-srcset', 'data-lazy-srcset', 'srcset', 'sizes'];

    /**
     * Addresses of the images under each parent of a noscript, read once.
     *
     * @since 0.32.0
     *
     * @var array<int, array{0: DOMElement, 1: array<string, true>}>
     */
    private array $held = [];

    /**
     * Resolve every image in the page.
     *
     * @since 0.32.0
     *
     * @return bool whether the page changed
     */
    public function apply(DOMDocument $dom): bool
    {
        $xpath = new DOMXPath($dom);
        $changed = false;
        $resolved = [];
        $this->held = [];

        foreach (iterator_to_array($xpath->query('//img[not(ancestor::noscript)]') ?: []) as $img) {
            if ($img instanceof DOMElement && $this->resolve($img)) {
                $resolved[spl_object_id($img)] = $img;
                $changed = true;
            }
        }

        foreach (iterator_to_array($xpath->query('//body//noscript') ?: []) as $noscript) {
            if ($noscript instanceof DOMElement) {
                $changed = $this->noscript($noscript, $resolved) || $changed;
            }
        }

        return $changed;
    }

    /**
     * Give one image its real address.
     *
     * @since 0.32.0
     */
    private function resolve(DOMElement $img): bool
    {
        $address = null;

        foreach (['data-src', 'data-lazy-src'] as $name) {
            if ($this->isImageAddress($img->getAttribute($name))) {
                $address = trim($img->getAttribute($name));
                break;
            }
        }

        if ($address === null && $this->isPlaceholder($img->getAttribute('src'))) {
            $address = $this->candidate($img);
        }

        if ($address === null) {
            return false;
        }

        $img->setAttribute('src', $address);

        foreach (self::LAZY_ATTRIBUTES as $name) {
            $img->removeAttribute($name);
        }

        if (stripos($img->getAttribute('class'), 'lazy') !== false) {
            $img->removeAttribute('class');
        }

        return true;
    }

    /**
     * The best address in the image's own srcsets, else its picture's sources.
     *
     * @since 0.32.0
     */
    private function candidate(DOMElement $img): ?string
    {
        $sets = [$img->getAttribute('data-srcset'), $img->getAttribute('data-lazy-srcset'), $img->getAttribute('srcset')];
        $parent = $img->parentNode;

        if ($parent instanceof DOMElement && $parent->tagName === 'picture') {
            foreach ($parent->getElementsByTagName('source') as $source) {
                array_push($sets, $source->getAttribute('data-srcset'), $source->getAttribute('srcset'));
            }
        }

        foreach ($sets as $set) {
            $address = $this->fromSrcset($set);

            if ($address !== null) {
                return $address;
            }
        }

        return null;
    }

    /**
     * Read a srcset the way a browser does (an address may hold commas) and
     * take the widest candidate up to the limit, else the smallest above it.
     *
     * @since 0.32.0
     */
    private function fromSrcset(string $set): ?string
    {
        $widths = [];
        $densities = [];
        $length = strlen($set);
        $at = 0;

        while ($at < $length) {
            $at += strspn($set, " \t\n\r\f,", $at);
            $size = strcspn($set, " \t\n\r\f", $at);

            if ($size === 0) {
                break;
            }

            $address = substr($set, $at, $size);
            $at += $size;
            $descriptor = '';

            if (str_ends_with($address, ',')) {
                $address = rtrim($address, ',');
            } else {
                $size = strcspn($set, ',', $at);
                $descriptor = trim(substr($set, $at, $size));
                $at += $size;
            }

            if (! $this->isAddress($address) || $this->isPlaceholder($address)) {
                continue;
            }

            if (preg_match('/^(\d+)w\b/', $descriptor, $match)) {
                $widths[(int) $match[1]] ??= $address;
            } else {
                $density = preg_match('/^([\d.]+)x$/', $descriptor, $match) ? (float) $match[1] : 1.0;
                $densities[(string) $density] ??= $address;
            }
        }

        if ($widths !== []) {
            ksort($widths);
            $fitting = array_filter($widths, static fn (int $width): bool => $width <= self::MAX_WIDTH, ARRAY_FILTER_USE_KEY);

            return $fitting !== [] ? end($fitting) : reset($widths);
        }

        if ($densities !== []) {
            uksort($densities, static fn ($a, $b): int => (float) $a <=> (float) $b);
            $fitting = array_filter($densities, static fn ($density): bool => (float) $density <= 2, ARRAY_FILTER_USE_KEY);

            return $fitting !== [] ? end($fitting) : reset($densities);
        }

        return null;
    }

    /**
     * Use the picture a noscript holds for its placeholder, without doubling it.
     *
     * @since 0.32.0
     *
     * @param  array<int, DOMElement>  $resolved  images that loaded late, by object id
     */
    private function noscript(DOMElement $noscript, array $resolved): bool
    {
        $image = $this->onlyImage($noscript);
        $parent = $noscript->parentNode;

        if ($image === null || ! $parent instanceof DOMElement) {
            return false;
        }

        $address = $image->getAttribute('src');
        $sibling = null;

        foreach ([$noscript->previousElementSibling, $noscript->nextElementSibling] as $element) {
            $found = $element === null ? null : $this->onlyImage($element);

            // A neighbor that is a picture of its own is not this noscript's twin.
            // A late-loading image is followed, not preceded, by its noscript.
            if ($found !== null && ($this->isPlaceholder($found->getAttribute('src')) || $found->getAttribute('src') === $address
                || ($element === $noscript->previousElementSibling && isset($resolved[spl_object_id($found)])))) {
                $sibling = $found;
                break;
            }
        }

        if ($this->isTrackingPixel($image)) {
            $parent->removeChild($noscript);

            return true;
        }

        if ($sibling !== null) {
            if ($this->isPlaceholder($sibling->getAttribute('src')) && $this->isAddress($address)) {
                $sibling->setAttribute('src', $address);
                $sibling->removeAttribute('class');

                if (isset($this->held[spl_object_id($parent)])) {
                    $this->held[spl_object_id($parent)][1][$address] = true;
                }

                if ($sibling->getAttribute('alt') === '') {
                    $sibling->setAttribute('alt', $image->getAttribute('alt'));
                }
            }
        } elseif ($this->isAddress($address) && ! $this->holds($parent, $address)) {
            $parent->insertBefore($image, $noscript);
            $this->held[spl_object_id($parent)][1][$address] = true;
        }

        $parent->removeChild($noscript);

        return true;
    }

    /**
     * The one image an element is or wraps, if it holds nothing else to read.
     *
     * @since 0.32.0
     */
    private function onlyImage(DOMElement $element): ?DOMElement
    {
        if ($element->tagName === 'img') {
            return $element;
        }

        $images = $element->getElementsByTagName('img');

        return $images->length === 1 && trim($element->textContent) === '' ? $images->item(0) : null;
    }

    /**
     * Whether an image with this address is already beside the noscript.
     *
     * @since 0.32.0
     */
    private function holds(DOMElement $parent, string $address): bool
    {
        $key = spl_object_id($parent);

        if (! isset($this->held[$key])) {
            $xpath = new DOMXPath($parent->ownerDocument);
            $addresses = [];

            foreach ($xpath->query('.//img[not(ancestor::noscript)]', $parent) ?: [] as $img) {
                if ($img instanceof DOMElement) {
                    $addresses[$img->getAttribute('src')] = true;
                }
            }

            $this->held[$key] = [$parent, $addresses];
        }

        return isset($this->held[$key][1][$address]);
    }

    /**
     * Whether an image is a counter that only a browser without scripts loads.
     *
     * @since 0.32.0
     */
    private function isTrackingPixel(DOMElement $img): bool
    {
        $src = $img->getAttribute('src');

        return in_array($img->getAttribute('width'), ['0', '1'], true)
            || in_array($img->getAttribute('height'), ['0', '1'], true)
            || preg_match('/display\s*:\s*none/i', $img->getAttribute('style')) === 1
            || preg_match('/matomo|piwik/i', $src) === 1
            // No description, size or picture file name: nothing says it is a picture.
            || ($img->getAttribute('alt') === '' && ! $img->hasAttribute('width') && ! $img->hasAttribute('height')
                && preg_match('/\.(?:jpe?g|png|gif|webp|avif|svg)\b/i', $src) !== 1);
    }

    /**
     * Whether a value is a web address, absolute or relative.
     *
     * @since 0.32.0
     */
    private function isAddress(string $value): bool
    {
        $value = trim($value);

        return $value !== ''
            && ! str_contains($value, '{')
            && (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $value) !== 1 || preg_match('#^https?:#i', $value) === 1);
    }

    /**
     * Whether a lazy attribute names a picture, not a flag or a number.
     *
     * @since 0.32.0
     */
    private function isImageAddress(string $value): bool
    {
        return $this->isAddress($value) && preg_match('#/|\.(?:jpe?g|png|gif|webp|avif|svg)(?:$|\?)#i', trim($value)) === 1;
    }

    /**
     * Whether a src is missing or stands in for the real picture.
     *
     * @since 0.32.0
     */
    private function isPlaceholder(string $src): bool
    {
        $src = trim($src);

        return $src === ''
            || stripos($src, 'data:') === 0
            || preg_match('#(?:^|[/_\-])(?:blank|spacer|placeholder)(?:[_\-.][\w\-]*)?\.(?:gif|png|jpe?g|svg|webp)(?:$|\?)#i', $src) === 1
            // These words are common in real file names, so only as the whole name.
            || preg_match('#(?:^|/)(?:(?:lazy|img|image)[_\-])?(?:1x1|transparent|loading|lazy)(?:[_\-](?:placeholder|image|img|pixel|spinner|loader|\d+x\d+|\d+))?\.(?:gif|png|jpe?g|svg|webp)(?:$|\?)#i', $src) === 1;
    }
}
