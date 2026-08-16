<?php

namespace App\Http\Resources;

use App\Models\Broadcast;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Broadcast
 */
class BroadcastResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'template_name' => $this->template_name,
            'template_language' => $this->template_language,
            'status' => $this->status->value,
            'total_recipients' => $this->total_recipients,
            'sent_count' => $this->sent_count,
            'delivered_count' => $this->delivered_count,
            'read_count' => $this->read_count,
            'replied_count' => $this->replied_count,
            'failed_count' => $this->failed_count,
            'created_at' => $this->created_at,
        ];
    }
}
