<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A passage kept from a saved article, with an optional note. It is anchored
 * by its text, not by a position, so it survives the article being fetched
 * again.
 *
 * @since 0.22.0
 *
 * @property int $id
 * @property int $item_id
 * @property string $quote
 * @property string $prefix
 * @property string $suffix
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Highlight extends Model
{
    public const MAX_QUOTE = 5000;

    public const MAX_CONTEXT = 100;

    public const MAX_NOTE = 10000;

    /** Highlights one article may hold. */
    public const MAX_PER_ITEM = 1000;

    protected $fillable = ['quote', 'prefix', 'suffix', 'note', 'created_at'];

    /**
     * @since 0.22.0
     *
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
