<?php

namespace App\Services\Ai;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\HasStructuredOutput;

/**
 * Asks for tags as a list.
 *
 * @since 0.22.0
 */
class TagAgent extends ArticleAgent implements HasStructuredOutput
{
    /**
     * @since 0.22.0
     */
    public function schema(JsonSchema $schema): array
    {
        return ['tags' => $schema->array()->items($schema->string())->required()];
    }
}
