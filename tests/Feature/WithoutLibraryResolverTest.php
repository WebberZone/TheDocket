<?php

namespace Tests\Feature;

use App\Contracts\LibraryResolver;
use App\Models\Item;
use App\Services\Libraries;
use Tests\TestCase;

class WithoutLibraryResolverTest extends TestCase
{
    public function test_nothing_changes_without_a_resolver(): void
    {
        $this->assertFalse(app()->bound(LibraryResolver::class));
        $this->assertNull(app(Libraries::class)->current());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertNull(config('queue.connections.database.connection'));
        $this->assertSame('local', Item::disk());
    }
}
