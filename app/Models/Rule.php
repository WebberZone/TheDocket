<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "If the domain, title or address matches, add this tag or list."
 *
 * @since 0.22.0
 *
 * @property int $id
 * @property string $field
 * @property string $value
 * @property string|null $tag
 * @property int|null $reading_list_id
 * @property-read ReadingList|null $readingList
 */
class Rule extends Model
{
    public const DOMAIN = 'domain';

    public const TITLE = 'title';

    public const URL = 'url';

    public const FIELDS = [self::DOMAIN, self::TITLE, self::URL];

    /** How many rules an account may have. */
    public const MAX = 100;

    protected $fillable = ['field', 'value', 'tag', 'reading_list_id'];

    /**
     * @since 0.22.0
     *
     * @return BelongsTo<ReadingList, $this>
     */
    public function readingList(): BelongsTo
    {
        return $this->belongsTo(ReadingList::class);
    }

    /**
     * @since 0.22.0
     */
    public function matches(Item $item): bool
    {
        if ($this->field === self::DOMAIN) {
            $host = mb_strtolower((string) parse_url($item->url, PHP_URL_HOST));

            return $host === $this->value || str_ends_with($host, '.'.$this->value);
        }

        $text = $this->field === self::TITLE ? (string) $item->title : $item->url;

        return mb_stripos($text, $this->value) !== false;
    }
}
