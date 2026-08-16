<?php

namespace App\Services\WhatsApp;

/**
 * Translate a local template payload into the Meta `components` array
 * for POST /{waba_id}/message_templates. Ported from template-components.ts.
 */
class TemplateComponentAssembler
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{name: string, category: string, language: string, components: array<int, array<string, mixed>>}
     */
    public static function buildMetaTemplatePayload(array $payload): array
    {
        $components = [];

        $header = self::buildHeaderComponent($payload);

        if ($header !== null) {
            $components[] = $header;
        }

        $components[] = self::buildBodyComponent($payload);

        $footer = self::buildFooterComponent($payload);

        if ($footer !== null) {
            $components[] = $footer;
        }

        $buttons = self::buildButtonsComponent($payload);

        if ($buttons !== null) {
            $components[] = $buttons;
        }

        return [
            'name' => (string) $payload['name'],
            'category' => strtoupper((string) $payload['category']),
            'language' => (string) $payload['language'],
            'components' => $components,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private static function buildHeaderComponent(array $payload): ?array
    {
        $headerType = $payload['header_type'] ?? null;

        if ($headerType === null || $headerType === '') {
            return null;
        }

        if ($headerType === 'text') {
            $component = [
                'type' => 'HEADER',
                'format' => 'TEXT',
                'text' => (string) $payload['header_content'],
            ];

            $sample = $payload['sample_values']['header'] ?? [];

            if (is_array($sample) && $sample !== []) {
                $component['example'] = ['header_text' => $sample];
            }

            return $component;
        }

        $format = strtoupper((string) $headerType);

        $component = ['type' => 'HEADER', 'format' => $format];

        if (! empty($payload['header_handle'])) {
            $component['example'] = ['header_handle' => [(string) $payload['header_handle']]];
        } elseif (! empty($payload['header_media_url'])) {
            $component['example'] = ['header_url' => [(string) $payload['header_media_url']]];
        }

        return $component;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private static function buildBodyComponent(array $payload): array
    {
        $component = ['type' => 'BODY', 'text' => (string) $payload['body_text']];

        $sample = $payload['sample_values']['body'] ?? [];

        if (is_array($sample) && $sample !== []) {
            $component['example'] = ['body_text' => [$sample]];
        }

        return $component;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private static function buildFooterComponent(array $payload): ?array
    {
        if (trim((string) ($payload['footer_text'] ?? '')) === '') {
            return null;
        }

        return ['type' => 'FOOTER', 'text' => (string) $payload['footer_text']];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private static function buildButtonsComponent(array $payload): ?array
    {
        $buttons = $payload['buttons'] ?? null;

        if (! is_array($buttons) || $buttons === []) {
            return null;
        }

        return [
            'type' => 'BUTTONS',
            'buttons' => array_map(fn ($b) => self::buildButtonPayload($b), $buttons),
        ];
    }

    /**
     * @param  array<string, mixed>  $b
     * @return array<string, mixed>
     */
    private static function buildButtonPayload(array $b): array
    {
        return match ($b['type'] ?? '') {
            'URL' => array_filter([
                'type' => 'URL',
                'text' => (string) ($b['text'] ?? ''),
                'url' => (string) ($b['url'] ?? ''),
                'example' => isset($b['example']) ? [(string) $b['example']] : null,
            ], fn ($v) => $v !== null),
            'PHONE_NUMBER' => [
                'type' => 'PHONE_NUMBER',
                'text' => (string) ($b['text'] ?? ''),
                'phone_number' => (string) ($b['phone_number'] ?? ''),
            ],
            'COPY_CODE' => [
                'type' => 'COPY_CODE',
                'text' => (string) ($b['text'] ?? ''),
                'example' => [(string) ($b['example'] ?? '')],
            ],
            default => [
                'type' => 'QUICK_REPLY',
                'text' => (string) ($b['text'] ?? ''),
            ],
        };
    }
}
