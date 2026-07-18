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
     * Largest accepted upload size (KB). Generous for a photo that gets
     * downscaled to 1024px anyway, but a hard ingress ceiling so we don't
     * rely on php.ini alone: the dimension check below reads only the image
     * header, so without this a caller could still stream huge byte payloads
     * to temp disk before that guard runs (disk/bandwidth abuse).
     */
    private const MAX_UPLOAD_KILOBYTES = 10240;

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
                // Byte-size ceiling (defense-in-depth). Images within the
                // dimension cap below are still accepted and downscaled in the
                // controller — this only rejects abusively large payloads
                // before they reach storage. The dimension check reads only the
                // image header (getimagesize), so a decompression bomb is
                // rejected before it is decoded.
                'max:'.self::MAX_UPLOAD_KILOBYTES,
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
            'avatar.max' => 'The image is too large. Please use a file under '
                .(self::MAX_UPLOAD_KILOBYTES / 1024).' MB.',
        ];
    }
}
