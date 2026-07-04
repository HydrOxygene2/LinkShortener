<?php

namespace App\Http\Requests;

use App\Services\UrlShortenerService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUrlRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Authorization is handled by the `auth` middleware on the route.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'original_url' => ['required', 'url:http,https', 'max:2048'],
            'custom_slug' => [
                'nullable',
                'string',
                'alpha_dash',
                'min:3',
                'max:20',
                'unique:urls,slug',
                Rule::notIn(UrlShortenerService::RESERVED_SLUGS),
            ],
            'title' => ['nullable', 'string', 'max:255'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'password' => ['nullable', 'string', 'min:4'],
        ];
    }

    /**
     * Custom validation messages for clearer inline errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'original_url.url' => 'Please enter a valid http or https URL.',
            'custom_slug.alpha_dash' => 'The custom slug may only contain letters, numbers, dashes and underscores.',
            'custom_slug.not_in' => 'That custom slug is reserved. Please choose another.',
            'custom_slug.unique' => 'That custom slug is already taken.',
        ];
    }
}
