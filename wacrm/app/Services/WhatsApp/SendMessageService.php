<?php

namespace App\Services\WhatsApp;

use App\Enums\MessageContentType;
use App\Enums\MessageStatus;
use App\Enums\SenderType;
use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppConfig;
use App\Services\WhatsApp\Exceptions\MetaApiException;
use App\Services\WhatsApp\Exceptions\SendMessageException;
use App\Support\PhoneUtils;

class SendMessageService
{
    public const MEDIA_KINDS = ['image', 'video', 'document', 'audio'];

    public const VALID_MESSAGE_TYPES = ['text', 'template', 'interactive', ...self::MEDIA_KINDS];

    public function __construct(private readonly MetaApiService $meta) {}

    /**
     * @param  array<string, mixed>  $params
     * @return array{message_id: string, whatsapp_message_id: string}
     *
     * @throws SendMessageException
     */
    public function sendToConversation(Conversation $conversation, array $params): array
    {
        $messageType = (string) ($params['message_type'] ?? '');
        $contentText = $params['content_text'] ?? null;
        $mediaUrl = $params['media_url'] ?? null;
        $filename = $params['filename'] ?? null;
        $templateName = $params['template_name'] ?? null;
        $templateLanguage = $params['template_language'] ?? 'en_US';
        $templateParams = $params['template_params'] ?? [];
        $interactivePayload = $params['interactive_payload'] ?? null;
        $replyToMessageId = $params['reply_to_message_id'] ?? null;

        $this->validateParams($messageType, $contentText, $mediaUrl, $templateName, $interactivePayload);

        $contact = $conversation->contact;

        if ($contact === null || $contact->phone === '') {
            throw new SendMessageException('bad_request', 'Contact phone number not found.', 400);
        }

        $sanitizedPhone = PhoneUtils::normalize($contact->phone);

        if (! PhoneUtils::isValidE164($sanitizedPhone)) {
            throw new SendMessageException('bad_request', 'Invalid phone number format.', 400);
        }

        $config = WhatsAppConfig::query()->where('account_id', $conversation->account_id)->first();

        if ($config === null) {
            throw new SendMessageException('whatsapp_not_configured', 'WhatsApp not configured. Please set up your WhatsApp integration first.', 400);
        }

        $accessToken = $config->access_token;

        if ($accessToken === null || $accessToken === '') {
            throw new SendMessageException('whatsapp_not_configured', 'WhatsApp access token is missing.', 400);
        }

        $contextMessageId = $this->resolveContextMessageId($conversation, $replyToMessageId);

        [$whatsappMessageId, $workingPhone] = $this->attemptSend(
            $config,
            $accessToken,
            $sanitizedPhone,
            $messageType,
            $contentText,
            $mediaUrl,
            $filename,
            $templateName,
            $templateLanguage,
            $templateParams,
            $interactivePayload,
            $contextMessageId,
        );

        if ($workingPhone !== $sanitizedPhone) {
            $contact->forceFill(['phone' => $workingPhone])->save();
        }

        $persistedText = $this->persistedText($messageType, $contentText, $interactivePayload);

        $message = $conversation->messages()->create([
            'sender_type' => SenderType::Agent,
            'content_type' => $this->mapContentType($messageType),
            'content_text' => $persistedText,
            'media_url' => $mediaUrl,
            'template_name' => $templateName,
            'interactive_payload' => $messageType === 'interactive' ? $interactivePayload : null,
            'message_id' => $whatsappMessageId,
            'status' => MessageStatus::Sent,
            'reply_to_message_id' => $replyToMessageId,
        ]);

        $conversation->forceFill([
            'last_message_text' => $this->lastMessagePreview($messageType, $persistedText, $interactivePayload),
            'last_message_at' => now(),
        ])->save();

        MessageSent::dispatch($message);

        return [
            'message_id' => $message->id,
            'whatsapp_message_id' => $whatsappMessageId,
        ];
    }

    /**
     * @throws SendMessageException
     */
    public function validateParams(string $messageType, mixed $contentText, mixed $mediaUrl, mixed $templateName, mixed $interactivePayload): void
    {
        if ($messageType === '') {
            throw new SendMessageException('bad_request', 'message_type is required.', 400);
        }

        if (! in_array($messageType, self::VALID_MESSAGE_TYPES, true)) {
            throw new SendMessageException('bad_request', "Unsupported message_type \"{$messageType}\".", 400);
        }

        if ($messageType === 'text' && ! is_string($contentText)) {
            throw new SendMessageException('bad_request', 'content_text is required for text messages.', 400);
        }

        if ($messageType === 'template' && ! is_string($templateName)) {
            throw new SendMessageException('bad_request', 'template_name is required for template messages.', 400);
        }

        if (in_array($messageType, self::MEDIA_KINDS, true) && ! is_string($mediaUrl)) {
            throw new SendMessageException('bad_request', "media_url is required for {$messageType} messages.", 400);
        }

        if (in_array($messageType, self::MEDIA_KINDS, true) && $messageType !== 'audio' && is_string($contentText) && mb_strlen($contentText) > 1024) {
            throw new SendMessageException('bad_request', 'Caption exceeds the 1024-character limit.', 400);
        }

        if ($messageType === 'interactive') {
            InteractiveMessageBuilder::validateOrThrow($interactivePayload);
        }
    }

    private function mapContentType(string $messageType): MessageContentType
    {
        return MessageContentType::tryFrom($messageType) ?? MessageContentType::Text;
    }

    private function resolveContextMessageId(Conversation $conversation, mixed $replyToMessageId): ?string
    {
        if (! is_string($replyToMessageId) || $replyToMessageId === '') {
            return null;
        }

        $parent = Message::query()
            ->where('conversation_id', $conversation->id)
            ->whereKey($replyToMessageId)
            ->first();

        if ($parent === null) {
            throw new SendMessageException('bad_request', 'reply_to_message_id not found in this conversation.', 400);
        }

        return $parent->message_id;
    }

    /**
     * @param  array<int, string>  $templateParams
     * @param  array<string, mixed>|null  $interactivePayload
     * @return array{0: string, 1: string} [whatsappMessageId, workingPhone]
     *
     * @throws SendMessageException
     */
    private function attemptSend(
        WhatsAppConfig $config,
        string $accessToken,
        string $sanitizedPhone,
        string $messageType,
        mixed $contentText,
        mixed $mediaUrl,
        mixed $filename,
        mixed $templateName,
        string $templateLanguage,
        array $templateParams,
        ?array $interactivePayload,
        ?string $contextMessageId,
    ): array {
        $variants = PhoneUtils::phoneVariants($sanitizedPhone);
        $lastError = null;

        foreach ($variants as $variant) {
            try {
                $messageId = $this->dispatch(
                    $config->phone_number_id,
                    $accessToken,
                    $variant,
                    $messageType,
                    (string) $contentText,
                    (string) $mediaUrl,
                    (string) $filename,
                    (string) $templateName,
                    $templateLanguage,
                    $templateParams,
                    $interactivePayload,
                    $contextMessageId,
                );

                return [$messageId, $variant];
            } catch (MetaApiException $e) {
                if (! PhoneUtils::isRecipientNotAllowedError($e->getMessage())) {
                    throw new SendMessageException('meta_error', "Meta API error: {$e->getMessage()}", 502);
                }

                $lastError = $e;
            }
        }

        if ($lastError !== null) {
            throw new SendMessageException('meta_error', "Meta API error: {$lastError->getMessage()}", 502);
        }

        throw new SendMessageException('meta_error', 'Meta API error: no phone variants to try.', 502);
    }

    /**
     * @param  array<int, string>  $templateParams
     * @param  array<string, mixed>|null  $interactivePayload
     *
     * @throws MetaApiException
     */
    private function dispatch(
        string $phoneNumberId,
        string $accessToken,
        string $to,
        string $messageType,
        string $contentText,
        string $mediaUrl,
        string $filename,
        string $templateName,
        string $templateLanguage,
        array $templateParams,
        ?array $interactivePayload,
        ?string $contextMessageId,
    ): string {
        $result = match (true) {
            $messageType === 'template' => $this->meta->sendTemplateMessage($phoneNumberId, $accessToken, $to, $templateName, $templateParams, $templateLanguage, $contextMessageId),
            in_array($messageType, self::MEDIA_KINDS, true) => $this->meta->sendMediaMessage($phoneNumberId, $accessToken, $to, $messageType, $mediaUrl, $contentText !== '' ? $contentText : null, $filename !== '' ? $filename : null, $contextMessageId),
            $messageType === 'interactive' => InteractiveMessageBuilder::send($this->meta, $phoneNumberId, $accessToken, $to, $interactivePayload ?? [], $contextMessageId),
            default => $this->meta->sendTextMessage($phoneNumberId, $accessToken, $to, $contentText, $contextMessageId),
        };

        return $result['messageId'];
    }

    /**
     * @param  array<string, mixed>|null  $interactivePayload
     */
    private function persistedText(string $messageType, mixed $contentText, ?array $interactivePayload): ?string
    {
        if ($messageType === 'interactive') {
            return is_array($interactivePayload) ? (string) ($interactivePayload['body'] ?? '') : null;
        }

        return is_string($contentText) ? $contentText : null;
    }

    /**
     * @param  array<string, mixed>|null  $interactivePayload
     */
    private function lastMessagePreview(string $messageType, ?string $persistedText, ?array $interactivePayload): string
    {
        if ($messageType === 'interactive') {
            return InteractiveMessageBuilder::previewText($interactivePayload ?? []);
        }

        return $persistedText !== null && $persistedText !== '' ? $persistedText : "[{$messageType}]";
    }
}
