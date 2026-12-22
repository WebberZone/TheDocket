<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $share_token
 * @property string|null $feed_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ReadingList extends Model
{
    protected $fillable = ['name'];

    protected $hidden = ['share_token', 'feed_token'];

    /**
     * @return BelongsToMany<Item, $this>
     */
    public function items(): BelongsToMany
    {
        return $this->belongsToMany(Item::class);
    }
}
