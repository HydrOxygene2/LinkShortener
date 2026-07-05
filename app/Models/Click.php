<?php

namespace App\Models;

use Database\Factories\ClickFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Click extends Model
{
    /** @use HasFactory<ClickFactory> */
    use HasFactory;

    /**
     * Clicks are immutable events — they only ever have a created_at.
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'url_id',
        'ip_address',
        'user_agent',
        'referrer',
        'referrer_domain',
        'browser',
        'browser_version',
        'os',
        'device_type',
        'is_bot',
        'country',
        'city',
        'created_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'is_bot' => 'boolean',
        ];
    }

    /**
     * The link this click belongs to.
     *
     * @return BelongsTo<Url, $this>
     */
    public function url(): BelongsTo
    {
        return $this->belongsTo(Url::class);
    }
}
