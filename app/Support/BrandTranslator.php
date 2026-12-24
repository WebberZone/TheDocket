<?php

namespace App\Support;

use Illuminate\Translation\Translator;

/**
 * Fills in :app, the product name, in every line of interface text.
 *
 * @since 0.23.0
 */
class BrandTranslator extends Translator
{
    /**
     * @since 0.23.0
     *
     * @param  string  $line
     * @param  array<string, mixed>  $replace
     * @return string
     */
    protected function makeReplacements($line, array $replace)
    {
        if (str_contains($line, ':app')) {
            $replace += ['app' => Branding::name()];
        }

        return parent::makeReplacements($line, $replace);
    }
}
