<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomFieldRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'field_name' => ['required', 'string', 'max:255'],
            'field_type' => ['nullable', 'string', 'max:50', Rule::in(['text', 'number', 'date', 'select', 'boolean'])],
            'field_options' => ['nullable', 'array'],
        ];
    }
}
