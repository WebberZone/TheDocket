<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property array{state: string, max_reading_time: int|null, tag_ids: list<int>, source: string|null, list_id?: int|null, q: string} $filters
 * @property string $sort
 */
class SavedView extends Model
{
    protected $fillable = ['name', 'filters', 'sort'];

    protected function casts(): array
    {
        return ['filters' => 'array'];
    }
}
