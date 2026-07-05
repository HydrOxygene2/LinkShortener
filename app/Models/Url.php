<?php

namespace App\Models;

use Database\Factories\UrlFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Url extends Model
{
    /** @use HasFactory<UrlFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'original_url',
        'slug',
        'title',
        'is_custom_slug',
        'password',
        'expires_at',
        'max_clicks',
        'is_active',
        'click_count',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
            'is_custom_slug' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /**
     * The user who owns this link (null for guest-created links).
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * All click events recorded for this link.
     *
     * @return HasMany<Click, $this>
     */
    public function clicks(): HasMany
    {
        return $this->hasMany(Click::class);
    }

    /**
     * Scope to links that are enabled and not expired.
     *
     * @param  Builder<Url>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(function (Builder $query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    /**
     * Scope to links whose expiration date has passed.
     *
     * @param  Builder<Url>  $query
     */
    public function scopeExpired(Builder $query): void
    {
        $query->whereNotNull('expires_at')
            ->where('expires_at', '<=', now());
    }

    /**
     * Scope to links that have not expired (no expiry, or expiry in the future).
     *
     * @param  Builder<Url>  $query
     */
    public function scopeNotExpired(Builder $query): void
    {
        $query->where(function (Builder $query) {
            $query->whereNull('expires_at')
                ->orWhere('expires_at', '>', now());
        });
    }

    /**
     * Whether this link's expiration date has passed.
     */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * Scope to links owned by a given user (accepts a User or an id).
     *
     * @param  Builder<Url>  $query
     */
    public function scopeBelongingTo(Builder $query, User|int $user): void
    {
        $query->where('user_id', $user instanceof User ? $user->getKey() : $user);
    }

    /**
     * The full shortened URL, e.g. "https://app.test/abc123".
     *
     * @return Attribute<string, never>
     */
    protected function shortUrl(): Attribute
    {
        return Attribute::make(
            get: fn (): string => rtrim(config('app.url'), '/').'/'.$this->slug,
        );
    }
}
