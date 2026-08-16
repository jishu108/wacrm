<?php

namespace App\Http\Requests;

use App\Enums\TemplateCategory;
use App\Enums\TemplateHeaderType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMessageTemplateRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'regex:/^[a-z0-9_]{1,512}$/'],
            'category' => ['required', Rule::enum(TemplateCategory::class)],
            'language' => ['required', 'string', 'max:20'],
            'header_type' => ['nullable', Rule::enum(TemplateHeaderType::class)],
            'header_content' => ['nullable', 'string'],
            'header_handle' => ['nullable', 'string'],
            'header_media_url' => ['nullable', 'string', 'url'],
            'body_text' => ['required', 'string'],
            'footer_text' => ['nullable', 'string'],
            'buttons' => ['nullable', 'array'],
            'sample_values' => ['nullable', 'array'],
        ];
    }
}
