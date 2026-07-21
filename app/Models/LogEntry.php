<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A persisted log record (table `logs`).
 *
 * Named LogEntry rather than Log to avoid colliding with the `Log` facade.
 * Written by App\Logging\DatabaseLogHandler and read by the log viewer/queries.
 * Only a created_at timestamp is tracked (records are never updated).
 */
class LogEntry extends Model
{
    protected $table = 'logs';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'context' => 'array',
        'created_at' => 'datetime',
    ];
}
