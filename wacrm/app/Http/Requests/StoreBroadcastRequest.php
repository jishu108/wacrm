<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreBroadcastRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'template_name' => ['required', 'string', 'max:512'],
            'template_language' => ['nullable', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:255'],
            'contact_ids' => ['nullable', 'array'],
            'contact_ids.*' => ['string', 'uuid'],
            'tag_id' => ['nullable', 'string', 'uuid'],
            'template_params' => ['nullable', 'array'],
            'template_params.*' => ['nullable', 'string'],
            'scheduled_at' => ['nullable', 'date'],
        ];
    }
}
