<?php

namespace App\Http\Resources;

use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Contact
 */
class ContactResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'phone' => $this->phone,
            'phone_normalized' => $this->phone_normalized,
            'name' => $this->name,
            'email' => $this->email,
            'company' => $this->company,
            'avatar_url' => $this->avatar_url,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'tags' => TagResource::collection($this->whenLoaded('tags')),
            'custom_values' => $this->whenLoaded('customValues', fn () => $this->customValues->map(fn ($value) => [
                'custom_field_id' => $value->custom_field_id,
                'value' => $value->value,
            ])->values()),
        ];
    }
}
