<?php

namespace App\Services\WhatsApp;

use App\Services\WhatsApp\Exceptions\MetaApiException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Meta WhatsApp Cloud API client. Ported from src/lib/whatsapp/meta-api.ts.
 */
class MetaApiService
{
    public const INTERACTIVE_LIMITS = [
        'maxButtons' => 3,
        'buttonTitleMaxLength' => 20,
        'maxListSections' => 10,
        'maxListRowsTotal' => 10,
        'listRowTitleMaxLength' => 24,
        'listRowDescriptionMaxLength' => 72,
        'bodyMaxLength' => 1024,
        'footerMaxLength' => 60,
        'headerTextMaxLength' => 60,
    ];

    private function baseUrl(): string
    {
        $version = config('services.meta.api_version', 'v21.0');

        return "https://graph.facebook.com/{$version}";
    }

    /**
     * @throws MetaApiException
     */
    private function error(Response $response, string $fallback): never
    {
        $message = $response->json('error.message', $fallback);

        throw new MetaApiException((string) $message);
    }

    /**
     * @return array{id: string, display_phone_number: string, verified_name: ?string, quality_rating: ?string}
     *
     * @throws MetaApiException
     */
    public function verifyPhoneNumber(string $phoneNumberId, string $accessToken): array
    {
        $response = Http::withToken($accessToken)
            ->get($this->baseUrl()."/{$phoneNumberId}", [
                'fields' => 'id,display_phone_number,verified_name,quality_rating',
            ]);

        if ($response->failed()) {
            $this->error($response, "Meta API error: {$response->status()}");
        }

        return $response->json() ?: [];
    }

    /**
     * @return array{success: bool, already_registered: bool}
     *
     * @throws MetaApiException
     */
    public function registerPhoneNumber(string $phoneNumberId, string $accessToken, string $pin): array
    {
        $response = Http::withToken($accessToken)
            ->post($this->baseUrl()."/{$phoneNumberId}/register", [
                'messaging_product' => 'whatsapp',
                'pin' => $pin,
            ]);

        if ($response->successful()) {
            return ['success' => true, 'already_registered' => false];
        }

        $message = (string) $response->json('error.message', "Meta API error: {$response->status()}");

        if (preg_match('/already.*registered/i', $message)) {
            return ['success' => true, 'already_registered' => true];
        }

        throw new MetaApiException($message);
    }

    /**
     * @throws MetaApiException
     */
    public function subscribeWabaToApp(string $wabaId, string $accessToken): void
    {
        $response = Http::withToken($accessToken)
            ->post($this->baseUrl()."/{$wabaId}/subscribed_apps");

        if ($response->failed()) {
            $this->error($response, "Meta API error: {$response->status()}");
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     *
     * @throws MetaApiException
     */
    public function getSubscribedApps(string $wabaId, string $accessToken): array
    {
        $response = Http::withToken($accessToken)
            ->get($this->baseUrl()."/{$wabaId}/subscribed_apps");

        if ($response->failed()) {
            $this->error($response, "Meta API error: {$response->status()}");
        }

        return $response->json('data', []);
    }

    /**
     * @return array{messageId: string}
     *
     * @throws MetaApiException
     */
    public function sendTextMessage(string $phoneNumberId, string $accessToken, string $to, string $text, ?string $contextMessageId = null): array
    {
        $body = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'text',
            'text' => ['body' => $text],
        ];

        if ($contextMessageId !== null) {
            $body['context'] = ['message_id' => $contextMessageId];
        }

        return $this->send($phoneNumberId, $accessToken, $body);
    }

    /**
     * @return array{messageId: string}
     *
     * @throws MetaApiException
     */
    public function sendMediaMessage(
        string $phoneNumberId,
        string $accessToken,
        string $to,
        string $kind,
        string $link,
        ?string $caption = null,
        ?string $filename = null,
        ?string $contextMessageId = null,
    ): array {
        $media = ['link' => $link];

        if ($caption !== null && $kind !== 'audio') {
            $media['caption'] = $caption;
        }

        if ($kind === 'document' && $filename !== null) {
            $media['filename'] = $filename;
        }

        $body = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => $kind,
            $kind => $media,
        ];

        if ($contextMessageId !== null) {
            $body['context'] = ['message_id' => $contextMessageId];
        }

        return $this->send($phoneNumberId, $accessToken, $body);
    }

    /**
     * @param  array<int, string>  $params
     * @param  array<int, array<string, mixed>>|null  $components
     * @return array{messageId: string}
     *
     * @throws MetaApiException
     */
    public function sendTemplateMessage(
        string $phoneNumberId,
        string $accessToken,
        string $to,
        string $templateName,
        array $params = [],
        string $language = 'en_US',
        ?string $contextMessageId = null,
        ?array $components = null,
    ): array {
        $template = [
            'name' => $templateName,
            'language' => ['code' => $language],
        ];

        if ($components !== null && $components !== []) {
            $template['components'] = $components;
        } elseif ($params !== []) {
            $template['components'] = [
                [
                    'type' => 'body',
                    'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => (string) $p], $params),
                ],
            ];
        }

        $body = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => $template,
        ];

        if ($contextMessageId !== null) {
            $body['context'] = ['message_id' => $contextMessageId];
        }

        return $this->send($phoneNumberId, $accessToken, $body);
    }

    /**
     * @param  array<int, array{id: string, title: string}>  $buttons
     * @return array{messageId: string}
     *
     * @throws MetaApiException
     */
    public function sendInteractiveButtons(
        string $phoneNumberId,
        string $accessToken,
        string $to,
        string $bodyText,
        array $buttons,
        ?string $headerText = null,
        ?string $footerText = null,
        ?string $contextMessageId = null,
    ): array {
        $interactive = [
            'type' => 'button',
            'body' => ['text' => $bodyText],
            'action' => [
                'buttons' => array_map(fn ($b) => [
                    'type' => 'reply',
                    'reply' => ['id' => $b['id'], 'title' => $b['title']],
                ], $buttons),
            ],
        ];

        if ($headerText !== null) {
            $interactive['header'] = ['type' => 'text', 'text' => $headerText];
        }

        if ($footerText !== null) {
            $interactive['footer'] = ['text' => $footerText];
        }

        $body = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'interactive',
            'interactive' => $interactive,
        ];

        if ($contextMessageId !== null) {
            $body['context'] = ['message_id' => $contextMessageId];
        }

        return $this->send($phoneNumberId, $accessToken, $body);
    }

    /**
     * @param  array<int, array{title?: string, rows: array<int, array{id: string, title: string, description?: string}>}>  $sections
     * @return array{messageId: string}
     *
     * @throws MetaApiException
     */
    public function sendInteractiveList(
        string $phoneNumberId,
        string $accessToken,
        string $to,
        string $bodyText,
        string $buttonLabel,
        array $sections,
        ?string $headerText = null,
        ?string $footerText = null,
        ?string $contextMessageId = null,
    ): array {
        $interactive = [
            'type' => 'list',
            'body' => ['text' => $bodyText],
            'action' => [
                'button' => $buttonLabel,
                'sections' => array_map(fn ($s) => array_filter([
                    'title' => $s['title'] ?? null,
                    'rows' => array_map(fn ($r) => array_filter([
                        'id' => $r['id'],
                        'title' => $r['title'],
                        'description' => $r['description'] ?? null,
                    ]), $s['rows']),
                ]), $sections),
            ],
        ];

        if ($headerText !== null) {
            $interactive['header'] = ['type' => 'text', 'text' => $headerText];
        }

        if ($footerText !== null) {
            $interactive['footer'] = ['text' => $footerText];
        }

        $body = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'interactive',
            'interactive' => $interactive,
        ];

        if ($contextMessageId !== null) {
            $body['context'] = ['message_id' => $contextMessageId];
        }

        return $this->send($phoneNumberId, $accessToken, $body);
    }

    /**
     * @return array{messageId: string}
     *
     * @throws MetaApiException
     */
    public function sendReactionMessage(string $phoneNumberId, string $accessToken, string $to, string $targetMessageId, string $emoji): array
    {
        $body = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'reaction',
            'reaction' => ['message_id' => $targetMessageId, 'emoji' => $emoji],
        ];

        return $this->send($phoneNumberId, $accessToken, $body);
    }

    /**
     * @return array{url: string, mimeType: string, fileSize: ?int}
     *
     * @throws MetaApiException
     */
    public function getMediaUrl(string $mediaId, string $accessToken): array
    {
        $response = Http::withToken($accessToken)
            ->get($this->baseUrl()."/{$mediaId}");

        if ($response->failed()) {
            $this->error($response, "Media fetch failed: {$response->status()}");
        }

        $url = $response->json('url');

        if (! is_string($url)) {
            throw new MetaApiException('Media URL not found in Meta response.');
        }

        $size = $response->json('file_size');

        return [
            'url' => $url,
            'mimeType' => (string) ($response->json('mime_type') ?: 'application/octet-stream'),
            'fileSize' => is_numeric($size) ? (int) $size : null,
        ];
    }

    /**
     * @return array{buffer: string, contentType: string}
     *
     * @throws MetaApiException
     */
    public function downloadMedia(string $downloadUrl, string $accessToken): array
    {
        $response = Http::withToken($accessToken)->get($downloadUrl);

        if ($response->failed()) {
            throw new MetaApiException("Media download failed: {$response->status()}");
        }

        return [
            'buffer' => $response->body(),
            'contentType' => (string) $response->header('Content-Type'),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{id: string, status: string, category: ?string}
     *
     * @throws MetaApiException
     */
    public function submitMessageTemplate(string $wabaId, string $accessToken, array $payload): array
    {
        $response = Http::withToken($accessToken)
            ->post($this->baseUrl()."/{$wabaId}/message_templates", $payload);

        if ($response->failed()) {
            $this->error($response, "Meta API error: {$response->status()}");
        }

        $id = $response->json('id');

        if (! is_string($id) && ! is_int($id)) {
            throw new MetaApiException('Meta accepted the template but returned no id.');
        }

        return [
            'id' => (string) $id,
            'status' => (string) ($response->json('status') ?: 'PENDING'),
            'category' => is_string($response->json('category')) ? (string) $response->json('category') : null,
        ];
    }

    /**
     * Resumable upload for media headers — returns the handle to use as
     * example.header_handle when creating a template with a media header.
     *
     * @return array{handle: string}
     *
     * @throws MetaApiException
     */
    public function uploadResumableMedia(string $appId, string $accessToken, string $fileName, string $mimeType, string $bytes): array
    {
        $start = Http::post($this->baseUrl()."/{$appId}/uploads", [
            'file_name' => $fileName,
            'file_length' => (string) strlen($bytes),
            'file_type' => $mimeType,
            'access_token' => $accessToken,
        ]);

        if ($start->failed()) {
            $this->error($start, "Resumable upload start failed: {$start->status()}");
        }

        $sessionId = $start->json('id');

        if (! is_string($sessionId)) {
            throw new MetaApiException('Resumable upload did not return a session id.');
        }

        $upload = Http::withHeaders([
            'Authorization' => "OAuth {$accessToken}",
            'file_offset' => '0',
        ])->withBody($bytes, 'application/octet-stream')
            ->post($this->baseUrl()."/{$sessionId}");

        if ($upload->failed()) {
            $this->error($upload, "Resumable upload failed: {$upload->status()}");
        }

        $handle = $upload->json('h');

        if (! is_string($handle)) {
            throw new MetaApiException('Resumable upload did not return a file handle.');
        }

        return ['handle' => $handle];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{messageId: string}
     *
     * @throws MetaApiException
     */
    private function send(string $phoneNumberId, string $accessToken, array $body): array
    {
        $response = Http::withToken($accessToken)
            ->post($this->baseUrl()."/{$phoneNumberId}/messages", $body);

        if ($response->failed()) {
            $this->error($response, "Meta API error: {$response->status()}");
        }

        $messageId = $response->json('messages.0.id');

        if (! is_string($messageId)) {
            throw new MetaApiException('Meta accepted the message but returned no id.');
        }

        return ['messageId' => $messageId];
    }
}
