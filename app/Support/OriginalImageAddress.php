<?php

namespace App\Support;

use App\Services\ImageLocaliser;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Lets an image keep its original address only when it is a web address.
 *
 * @since 0.23.0
 */
class OriginalImageAddress implements AttributeSanitizerInterface
{
    /**
     * @since 0.23.0
     */
    public function getSupportedElements(): ?array
    {
        return ['img'];
    }

    /**
     * @since 0.23.0
     */
    public function getSupportedAttributes(): ?array
    {
        return [ImageLocaliser::ORIGINAL];
    }

    /**
     * @since 0.23.0
     */
    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        return ImageLocaliser::isWebAddress($value) ? $value : null;
    }
}
