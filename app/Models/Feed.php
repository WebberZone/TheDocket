<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An RSS or Atom subscription.
 *
 * @since 0.22.0
 *
 * @property int $id
 * @property string $url
 * @property string|null $title
 * @property string|null $site_url
 * @property string|null $etag
 * @property string|null $last_modified
 * @property list<string>|null $seen
 * @property int $backlog
 * @property int $saved
 * @property int $skipped
 * @property int $failures
 * @property string|null $last_error
 * @property Carbon|null $last_checked_at
 * @property Carbon|null $next_check_at
 */
class Feed extends Model
{
    protected $fillable = [
        'url', 'title', 'site_url', 'etag', 'last_modified', 'seen', 'backlog', 'saved', 'skipped',
        'failures', 'last_error', 'last_checked_at', 'next_check_at',
    ];

    protected function casts(): array
    {
        return [
            'seen' => 'array',
            'backlog' => 'integer',
            'saved' => 'integer',
            'skipped' => 'integer',
            'failures' => 'integer',
            'last_checked_at' => 'datetime',
            'next_check_at' => 'datetime',
        ];
    }
}
