<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpsertContactCustomValuesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'values' => ['required', 'array'],
            'values.*.custom_field_id' => ['required', 'string', 'uuid'],
            'values.*.value' => ['nullable', 'string'],
        ];
    }
}
