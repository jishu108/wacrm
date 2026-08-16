<?php

namespace App\Jobs;

use App\Enums\MessageContentType;
use App\Enums\MessageStatus;
use App\Enums\ReactionActor;
use App\Enums\SenderType;
use App\Events\MessageReceived;
use App\Events\MessageStatusUpdated;
use App\Models\Account;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\WhatsAppConfig;
use App\Services\WhatsApp\BroadcastService;
use App\Services\WhatsApp\ConversationResolverService;
use App\Services\WhatsApp\MetaApiService;
use App\Services\WhatsApp\TemplateWebhookHandler;
use App\Support\PhoneUtils;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @param  array<string, mixed>  $body
     */
    public function __construct(public readonly array $body) {}

    public function handle(ConversationResolverService $resolver, MetaApiService $meta, TemplateWebhookHandler $templateWebhooks, BroadcastService $broadcasts): void
    {
        foreach ($this->body['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $this->handleChange($change, $resolver, $meta, $templateWebhooks, $broadcasts);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $change
     */
    private function handleChange(array $change, ConversationResolverService $resolver, MetaApiService $meta, TemplateWebhookHandler $templateWebhooks, BroadcastService $broadcasts): void
    {
        $value = $change['value'] ?? [];

        $field = (string) ($change['field'] ?? '');

        if (str_starts_with($field, 'message_template_')) {
            $templateWebhooks->handle($change);

            return;
        }

        if ($field !== '' && $field !== 'messages') {
            return;
        }

        $phoneNumberId = (string) ($value['metadata']['phone_number_id'] ?? '');

        if ($phoneNumberId === '') {
            return;
        }

        $config = WhatsAppConfig::query()->where('phone_number_id', $phoneNumberId)->first();

        if ($config === null) {
            return;
        }

        $account = $config->account;

        if ($account === null) {
            return;
        }

        if (! empty($value['statuses']) && is_array($value['statuses'])) {
            $this->handleStatusUpdates($account, $value['statuses'], $broadcasts);
        }

        if (empty($value['messages']) || empty($value['contacts']) || ! is_array($value['messages'])) {
            return;
        }

        $accessToken = $config->access_token;
        $mirrorMedia = $config->mirror_inbound_media;

        foreach ($value['messages'] as $index => $message) {
            $contact = $value['contacts'][$index] ?? ($value['contacts'][0] ?? null);

            if (! is_array($message) || ! is_array($contact)) {
                continue;
            }

            $this->processMessage($account, $message, $contact, $resolver, $meta, $accessToken, $mirrorMedia);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $statuses
     */
    private function handleStatusUpdates(Account $account, array $statuses, BroadcastService $broadcasts): void
    {
        foreach ($statuses as $status) {
            $messageId = (string) ($status['id'] ?? '');
            $incoming = (string) ($status['status'] ?? '');

            if ($messageId === '' || $incoming === '') {
                continue;
            }

            $messages = Message::query()
                ->where('message_id', $messageId)
                ->whereHas('conversation', fn ($q) => $q->where('account_id', $account->id))
                ->get();

            foreach ($messages as $message) {
                $message->forceFill(['status' => MessageStatus::from($incoming)])->save();

                MessageStatusUpdated::dispatch($message, $incoming);
            }

            $broadcasts->updateRecipientStatus($messageId, $incoming);
        }
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  array<string, mixed>  $contactPayload
     */
    private function processMessage(
        Account $account,
        array $message,
        array $contactPayload,
        ConversationResolverService $resolver,
        MetaApiService $meta,
        ?string $accessToken,
        bool $mirrorMedia,
    ): void {
        $type = (string) ($message['type'] ?? 'text');

        $senderPhone = PhoneUtils::normalize((string) ($message['from'] ?? ''));
        $contactName = (string) ($contactPayload['profile']['name'] ?? '');

        if ($senderPhone === '') {
            return;
        }

        $resolved = $resolver->resolve($account, $senderPhone, $contactName !== '' ? $contactName : null);

        $conversation = $resolved['conversation'];
        $contact = $resolved['contact'];

        if ($type === 'reaction') {
            $this->handleReaction($message, $conversation, $contact);

            return;
        }

        $parsed = $this->parseContent($message, $meta, $accessToken, $mirrorMedia, $account);

        $replyToInternalId = $this->resolveReplyContext($message, $conversation);

        $contentType = $this->mapContentType($type);

        $messageId = (string) ($message['id'] ?? '');

        $createdAt = isset($message['timestamp']) && is_numeric($message['timestamp'])
            ? now()->setTimestamp((int) $message['timestamp'])
            : now();

        $inserted = Message::query()->firstOrCreate(
            [
                'conversation_id' => $conversation->id,
                'message_id' => $messageId !== '' ? $messageId : null,
            ],
            [
                'sender_type' => SenderType::Customer,
                'content_type' => $contentType,
                'content_text' => $parsed['content_text'],
                'media_url' => $parsed['media_url'],
                'media_type' => $parsed['media_type'],
                'status' => MessageStatus::Delivered,
                'reply_to_message_id' => $replyToInternalId,
                'interactive_reply_id' => $parsed['interactive_reply_id'],
                'created_at' => $createdAt,
            ],
        );

        // Replayed delivery: the message already exists, acknowledge as a
        // no-op so a retry never double-bumps unread or re-fires events.
        if (! $inserted->wasRecentlyCreated) {
            return;
        }

        $conversation->bumpOnInbound($parsed['content_text'] ?? "[{$type}]");
        $conversation->reopen();

        if ($parsed['media_id'] !== null && $mirrorMedia) {
            MirrorInboundMediaJob::dispatch($inserted, $accessToken, $parsed['media_id'], $parsed['media_type']);
        }

        MessageReceived::dispatch($inserted);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function handleReaction(array $message, Conversation $conversation, Contact $contact): void
    {
        $reaction = $message['reaction'] ?? [];

        $targetMetaId = (string) ($reaction['message_id'] ?? '');
        $emoji = (string) ($reaction['emoji'] ?? '');

        if ($targetMetaId === '') {
            return;
        }

        $target = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('message_id', $targetMetaId)
            ->first();

        if ($target === null) {
            return;
        }

        if ($emoji === '') {
            MessageReaction::query()
                ->where('message_id', $target->id)
                ->where('actor_type', ReactionActor::Customer)
                ->where('actor_id', $contact->id)
                ->delete();

            return;
        }

        MessageReaction::query()->updateOrCreate(
            [
                'message_id' => $target->id,
                'actor_type' => ReactionActor::Customer,
                'actor_id' => $contact->id,
            ],
            [
                'conversation_id' => $conversation->id,
                'emoji' => $emoji,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array{content_text: ?string, media_url: ?string, media_type: ?string, media_id: ?string, interactive_reply_id: ?string}
     */
    private function parseContent(array $message, MetaApiService $meta, ?string $accessToken, bool $mirrorMedia, Account $account): array
    {
        $type = (string) ($message['type'] ?? 'text');

        $empty = [
            'content_text' => null,
            'media_url' => null,
            'media_type' => null,
            'media_id' => null,
            'interactive_reply_id' => null,
        ];

        return match ($type) {
            'text' => array_merge($empty, ['content_text' => $message['text']['body'] ?? null]),
            'image', 'video', 'audio', 'sticker', 'document' => $this->parseMediaContent($message, $empty),
            'location' => array_merge($empty, ['content_text' => $this->formatLocation($message['location'] ?? [])]),
            'interactive' => $this->parseInteractive($message, $empty),
            'button' => $this->parseButton($message, $empty),
            default => array_merge($empty, ['content_text' => "[Unsupported message type: {$type}]"]),
        };
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  array{content_text: ?string, media_url: ?string, media_type: ?string, media_id: ?string, interactive_reply_id: ?string}  $empty
     * @return array{content_text: ?string, media_url: ?string, media_type: ?string, media_id: ?string, interactive_reply_id: ?string}
     */
    private function parseMediaContent(array $message, array $empty): array
    {
        $type = (string) ($message['type'] ?? '');
        $key = $type === 'sticker' ? 'sticker' : $type;

        $media = $message[$key] ?? [];

        $mediaId = (string) ($media['id'] ?? '');

        if ($mediaId === '') {
            return $empty;
        }

        $mimeType = (string) ($media['mime_type'] ?? '');
        $caption = (string) ($media['caption'] ?? '');
        $filename = (string) ($media['filename'] ?? '');

        return array_merge($empty, [
            'content_text' => $caption !== '' ? $caption : ($filename !== '' ? $filename : null),
            'media_url' => "/api/whatsapp/media/{$mediaId}",
            'media_type' => $mimeType,
            'media_id' => $mediaId,
        ]);
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  array{content_text: ?string, media_url: ?string, media_type: ?string, media_id: ?string, interactive_reply_id: ?string}  $empty
     * @return array{content_text: ?string, media_url: ?string, media_type: ?string, media_id: ?string, interactive_reply_id: ?string}
     */
    private function parseInteractive(array $message, array $empty): array
    {
        $interactive = $message['interactive'] ?? [];
        $reply = $interactive['button_reply'] ?? ($interactive['list_reply'] ?? []);

        $id = (string) ($reply['id'] ?? '');

        if ($id !== '') {
            return array_merge($empty, [
                'content_text' => (string) ($reply['title'] ?? $id),
                'interactive_reply_id' => $id,
            ]);
        }

        return array_merge($empty, ['content_text' => '[Interactive reply]']);
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  array{content_text: ?string, media_url: ?string, media_type: ?string, media_id: ?string, interactive_reply_id: ?string}  $empty
     * @return array{content_text: ?string, media_url: ?string, media_type: ?string, media_id: ?string, interactive_reply_id: ?string}
     */
    private function parseButton(array $message, array $empty): array
    {
        $button = $message['button'] ?? [];
        $payload = (string) ($button['payload'] ?? '');
        $label = (string) ($button['text'] ?? '');

        return array_merge($empty, [
            'content_text' => $label !== '' ? $label : $payload,
            'interactive_reply_id' => $payload !== '' ? $payload : $label,
        ]);
    }

    /**
     * @param  array<string, mixed>  $location
     */
    private function formatLocation(array $location): string
    {
        $parts = array_filter([
            (string) ($location['name'] ?? ''),
            (string) ($location['address'] ?? ''),
            isset($location['latitude'], $location['longitude'])
                ? ((string) $location['latitude']).','.((string) $location['longitude'])
                : null,
        ]);

        return implode(' - ', $parts);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function resolveReplyContext(array $message, Conversation $conversation): ?string
    {
        $contextId = (string) ($message['context']['id'] ?? '');

        if ($contextId === '') {
            return null;
        }

        return Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('message_id', $contextId)
            ->value('id');
    }

    private function mapContentType(string $type): MessageContentType
    {
        $allowed = ['text', 'image', 'document', 'audio', 'video', 'location', 'template', 'interactive'];

        if (in_array($type, $allowed, true)) {
            return MessageContentType::from($type);
        }

        return match ($type) {
            'sticker' => MessageContentType::Image,
            'button' => MessageContentType::Interactive,
            default => MessageContentType::Text,
        };
    }
}
