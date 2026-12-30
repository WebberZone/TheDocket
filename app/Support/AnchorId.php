<?php

namespace App\Support;

use App\Services\HtmlSanitiser;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Keeps an id only when it is one the extractor gave a footnote or section,
 * so article markup cannot take an id the reader itself uses.
 *
 * @since 0.28.0
 */
final class AnchorId implements AttributeSanitizerInterface
{
    /**
     * @since 0.28.0
     */
    public function getSupportedElements(): array
    {
        return HtmlSanitiser::ANCHORS;
    }

    /**
     * @since 0.28.0
     */
    public function getSupportedAttributes(): array
    {
        return ['id'];
    }

    /**
     * @since 0.28.0
     */
    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        return preg_match('/^'.HtmlSanitiser::ANCHOR_PREFIX.'[a-f0-9]{12}$/', $value) === 1 ? $value : null;
    }
}
