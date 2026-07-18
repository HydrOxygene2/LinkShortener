<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AvatarUpdateRequest extends FormRequest
{
    /**
     * Largest accepted edge (px) — ~12 MP (4000×3000), the default full-size
     * output of a typical phone camera and far more than an avatar needs.
     * Anything within this is accepted and downscaled by the controller; larger
     * images are rejected before being decoded, which also keeps GD's memory use
     * low (a 4000×4000 decode is ~64 MB).
     */
    private const MAX_UPLOAD_DIMENSION = 4000;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'avatar' => [
                'required',
                'image',
                'mimes:jpeg,png,webp',
                // No file-size cap: oversized images are accepted and downscaled
                // in the controller. PHP's upload_max_filesize/post_max_size
                // (php.ini) remain the only hard byte ceiling. The dimension
                // check below reads only the image header (getimagesize), so a
                // decompression bomb is rejected before it is decoded.
                Rule::dimensions()
                    ->maxWidth(self::MAX_UPLOAD_DIMENSION)
                    ->maxHeight(self::MAX_UPLOAD_DIMENSION),
            ],
        ];
    }

    /**
     * Custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'avatar.dimensions' => 'The image is too large. Please use one no bigger than '
                .self::MAX_UPLOAD_DIMENSION.'×'.self::MAX_UPLOAD_DIMENSION.' pixels.',
        ];
    }
}
