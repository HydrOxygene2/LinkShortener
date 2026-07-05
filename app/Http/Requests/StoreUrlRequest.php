<?php

namespace App\Http\Requests;

use App\Services\UrlShortenerService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreUrlRequest extends FormRequest
{
    /**
     * Authenticated users may always shorten; guests only when guest
     * shortening is enabled.
     */
    public function authorize(): bool
    {
        return $this->user() !== null || (bool) config('shortener.guest.enabled', true);
    }

    /**
     * Guests only submit the URL; authenticated users get the advanced fields.
     *
     * @return array<string, ValidationRule|array<mixed>|string|Closure>
     */
    public function rules(): array
    {
        $rules = [
            'original_url' => ['required', 'url:http,https', 'max:2048'],
        ];

        if ($this->user() === null) {
            return $rules;
        }

        return array_merge($rules, [
            'custom_slug' => [
                'nullable',
                'string',
                'min:3',
                'max:20',
                // Letters, numbers and hyphens only; must start and end with an
                // alphanumeric character (no leading/trailing hyphen, no underscores).
                'regex:/^[a-zA-Z0-9]([a-zA-Z0-9-]*[a-zA-Z0-9])?$/',
                'unique:urls,slug',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (app(UrlShortenerService::class)->isSlugReserved((string) $value)) {
                        $fail('This slug is reserved.');
                    }
                },
            ],
            'title' => ['nullable', 'string', 'max:255'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'password' => ['nullable', 'string', 'min:4'],
        ]);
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
            'custom_slug.regex' => 'The slug may only contain letters, numbers and hyphens, and must start and end with a letter or number.',
            'custom_slug.unique' => 'This slug is already taken.',
        ];
    }
}
