<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use Illuminate\View\ComponentAttributeBag;
use InvalidArgumentException;

/**
 * The outline icons bundled in resources/icons.
 *
 * @since 0.23.0
 */
class Icon
{
    /**
     * The icon as inline SVG, decorative unless an attribute says otherwise.
     *
     * @since 0.23.0
     *
     * @throws InvalidArgumentException for a name with no file
     */
    public static function render(string $name, ?ComponentAttributeBag $attributes = null): HtmlString
    {
        $path = resource_path("icons/{$name}.svg");

        if (preg_match('/\A[a-z0-9-]+\z/', $name) !== 1 || ! is_file($path)) {
            throw new InvalidArgumentException("Unknown icon [{$name}].");
        }

        $attributes ??= new ComponentAttributeBag();

        if (! $attributes->has('class')) {
            $attributes = $attributes->merge(['class' => 'h-5 w-5']);
        }

        $attributes = $attributes->merge(['aria-hidden' => 'true']);

        return new HtmlString(substr_replace(trim((string) file_get_contents($path)), '<svg '.$attributes->toHtml(), 0, 4));
    }
}
