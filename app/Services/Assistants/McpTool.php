<?php

namespace App\Services\Assistants;

use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

/**
 * Adapt the existing tool schema and handler to Laravel MCP without duplicating either.
 *
 * @since 0.28.0
 */
class McpTool extends Tool
{
    /**
     * @since 0.28.0
     *
     * @param  array<string, mixed>  $definition
     */
    public function __construct(private readonly array $definition, private readonly LibraryTools|OrganizingTools $handler) {}

    /**
     * @since 0.28.0
     */
    public function name(): string
    {
        return (string) $this->definition['name'];
    }

    /**
     * @since 0.28.0
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->definition;
    }

    /**
     * @since 0.28.0
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        try {
            $data = $this->handler->call($this->name(), $request->all());

            return $data === null
                ? Response::error('There is no saved link with that id.')
                : Response::structured($data);
        } catch (InvalidArgumentException $e) {
            return Response::error($e->getMessage());
        }
    }
}
