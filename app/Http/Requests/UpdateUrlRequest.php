<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUrlRequest extends FormRequest
{
    /**
     * Authorization is enforced in the controller via the UrlPolicy.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only mutable properties are editable — the original URL and slug are
     * fixed once a link is created.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:255'],
            'expires_at' => ['nullable', 'date'],
            'password' => ['nullable', 'string', 'min:4'],
            'remove_password' => ['sometimes', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'max_clicks' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
