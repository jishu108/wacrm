<?php

namespace App\Http\Resources;

use App\Models\MessageTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MessageTemplate
 */
class MessageTemplateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->category->value,
            'language' => $this->language,
            'header_type' => $this->header_type?->value,
            'header_content' => $this->header_content,
            'body_text' => $this->body_text,
            'footer_text' => $this->footer_text,
            'buttons' => $this->buttons,
            'sample_values' => $this->sample_values,
            'status' => $this->status->value,
            'meta_template_id' => $this->meta_template_id,
            'rejection_reason' => $this->rejection_reason,
            'quality_score' => $this->quality_score,
            'created_at' => $this->created_at,
        ];
    }
}
