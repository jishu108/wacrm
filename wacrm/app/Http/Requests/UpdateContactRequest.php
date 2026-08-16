<?php

namespace App\Http\Requests;

use App\Support\PhoneUtils;
use Illuminate\Foundation\Http\FormRequest;

class UpdateContactRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, $fail): void {
                if (PhoneUtils::normalize((string) $value) === '') {
                    $fail('The '.$attribute.' must contain digits.');
                }
            }],
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'avatar_url' => ['nullable', 'string', 'url', 'max:2048'],
        ];
    }
}
