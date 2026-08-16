<?php

namespace App\Services\WhatsApp;

use App\Enums\MessageTemplateStatus;
use App\Models\MessageTemplate;
use Illuminate\Support\Facades\Log;

/**
 * Handles Meta's template-lifecycle webhook events.
 * Ported from template-webhook.ts.
 */
class TemplateWebhookHandler
{
    /**
     * @param  array<string, mixed>  $change
     */
    public function handle(array $change): void
    {
        $field = (string) ($change['field'] ?? '');
        $value = $change['value'] ?? [];

        match ($field) {
            'message_template_status_update' => $this->handleStatusUpdate($value),
            'message_template_quality_update' => $this->handleQualityUpdate($value),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function handleStatusUpdate(array $value): void
    {
        $metaTemplateId = isset($value['message_template_id']) ? (string) $value['message_template_id'] : null;
        $event = (string) ($value['event'] ?? '');

        if ($metaTemplateId === null || $event === '') {
            Log::warning('[template-webhook] status update missing message_template_id or event.');

            return;
        }

        $status = MessageTemplateStatus::normalize($event);

        MessageTemplate::query()
            ->where('meta_template_id', $metaTemplateId)
            ->update([
                'status' => $status,
                'rejection_reason' => $status === MessageTemplateStatus::Rejected
                    ? ((string) ($value['reason'] ?? 'Rejected by Meta'))
                    : null,
                'submission_error' => null,
            ]);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function handleQualityUpdate(array $value): void
    {
        $metaTemplateId = isset($value['message_template_id']) ? (string) $value['message_template_id'] : null;

        if ($metaTemplateId === null) {
            return;
        }

        $raw = strtoupper((string) ($value['new_quality_score'] ?? ''));
        $score = in_array($raw, ['GREEN', 'YELLOW', 'RED'], true) ? $raw : null;

        MessageTemplate::query()
            ->where('meta_template_id', $metaTemplateId)
            ->update(['quality_score' => $score]);
    }
}
