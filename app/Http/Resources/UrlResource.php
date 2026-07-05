<?php

namespace App\Http\Resources;

use App\Models\Url;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Url
 */
class UrlResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'short_url' => $this->short_url,
            'slug' => $this->slug,
            'original_url' => $this->original_url,
            'title' => $this->title,
            'is_custom_slug' => (bool) $this->is_custom_slug,
            'has_password' => $this->password !== null,
            'expires_at' => optional($this->expires_at)->toIso8601String(),
            'max_clicks' => $this->max_clicks,
            'click_count' => $this->click_count,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
