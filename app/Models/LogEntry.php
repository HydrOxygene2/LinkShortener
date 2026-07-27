<?php

namespace App\Models;

use Database\Factories\LogEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A persisted log record (table `logs`).
 *
 * Named LogEntry rather than Log to avoid colliding with the `Log` facade.
 * Written by App\Logging\DatabaseLogHandler and read by the log viewer/queries.
 * Only a created_at timestamp is tracked (records are never updated).
 */
class LogEntry extends Model
{
    /** @use HasFactory<LogEntryFactory> */
    use HasFactory;

    protected $table = 'logs';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'context' => 'array',
        'created_at' => 'datetime',
    ];

    /**
     * The user who was authenticated when the record was written.
     *
     * There is no foreign key behind this column (a log must survive deletion
     * of the user it references), so this relation legitimately resolves to
     * null even when user_id is set — callers must treat that as "deleted
     * account" rather than "no user".
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
