<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A received email waiting for the owner to say what to save from it.
 *
 * @since 0.22.0
 *
 * @property int $id
 * @property string $message_hash
 * @property string $status
 * @property string $sender
 * @property string|null $author
 * @property string $subject
 * @property list<array{url: string, title: string|null}>|null $links
 * @property string|null $html
 * @property Carbon|null $created_at
 */
class EmailCapture extends Model
{
    public const PENDING = 'pending';

    public const DONE = 'done';

    /** Captures, waiting or handled, are removed after this long. */
    public const RETENTION_DAYS = 30;

    protected $fillable = ['message_hash', 'status', 'sender', 'author', 'subject', 'links', 'html'];

    /**
     * @since 0.22.0
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['links' => 'array'];
    }

    /**
     * Drop what the message carried once it has been dealt with.
     *
     * @since 0.22.0
     */
    public function close(): void
    {
        $this->update(['status' => self::DONE, 'links' => null, 'html' => null, 'subject' => '', 'author' => null]);
    }
}
