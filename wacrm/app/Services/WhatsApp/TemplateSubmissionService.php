<?php

namespace App\Services\WhatsApp;

use App\Enums\MessageTemplateStatus;
use App\Models\MessageTemplate;
use App\Models\WhatsAppConfig;
use App\Services\WhatsApp\Exceptions\MetaApiException;

class TemplateSubmissionService
{
    public function __construct(private readonly MetaApiService $meta) {}

    /**
     * Submit a template to Meta for approval. On success the local row is
     * flipped to PENDING and stamped with Meta's template id.
     *
     * @throws MetaApiException
     */
    public function submit(WhatsAppConfig $config, MessageTemplate $template): void
    {
        $wabaId = $config->waba_id;
        $accessToken = $config->access_token;

        if ($wabaId === null || $wabaId === '') {
            throw new MetaApiException('WABA id is missing from the WhatsApp config.');
        }

        if ($accessToken === null || $accessToken === '') {
            throw new MetaApiException('Access token is missing from the WhatsApp config.');
        }

        $payload = TemplateComponentAssembler::buildMetaTemplatePayload([
            'name' => $template->name,
            'category' => $template->category->value,
            'language' => $template->language,
            'header_type' => $template->header_type?->value,
            'header_content' => $template->header_content,
            'header_handle' => $template->header_handle,
            'header_media_url' => $template->header_media_url,
            'body_text' => $template->body_text,
            'footer_text' => $template->footer_text,
            'buttons' => $template->buttons,
            'sample_values' => $template->sample_values,
        ]);

        $result = $this->meta->submitMessageTemplate($wabaId, $accessToken, $payload);

        $template->forceFill([
            'status' => MessageTemplateStatus::Pending,
            'meta_template_id' => $result['id'],
            'submission_error' => null,
            'rejection_reason' => null,
            'last_submitted_at' => now(),
        ])->save();
    }
}
