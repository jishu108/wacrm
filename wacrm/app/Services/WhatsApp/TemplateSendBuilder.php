<?php

namespace App\Services\WhatsApp;

use App\Models\MessageTemplate;

/**
 * Build the per-send Meta `components` array for sending an APPROVED
 * template. Ported from template-send-builder.ts.
 */
class TemplateSendBuilder
{
    /**
     * @param  array<string, mixed>  $params  body, header_text, header_media_url, header_media_id, button_params
     * @return array<int, array<string, mixed>>
     */
    public static function buildSendComponents(MessageTemplate $template, array $params = []): array
    {
        $out = [];

        $header = self::buildHeaderComponent($template, $params);

        if ($header !== null) {
            $out[] = $header;
        }

        $body = self::buildBodyComponent($template, $params);

        if ($body !== null) {
            $out[] = $body;
        }

        foreach (($template->buttons ?? []) as $i => $button) {
            $override = $params['button_params'][$i] ?? null;
            $component = self::buildButtonComponent($button, $i, $override);

            if ($component !== null) {
                $out[] = $component;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>|null
     */
    private static function buildHeaderComponent(MessageTemplate $template, array $params): ?array
    {
        $headerType = $template->header_type?->value;

        if ($headerType === null) {
            return null;
        }

        if ($headerType === 'text') {
            $varCount = count(TemplateValidatorService::extractVariableIndices((string) $template->header_content));

            if ($varCount === 0) {
                return null;
            }

            $value = $params['header_text'] ?? null;

            if ($value === null || trim((string) $value) === '') {
                throw new \InvalidArgumentException('Header text variable {{1}} requires a value — pass header_text.');
            }

            return [
                'type' => 'header',
                'parameters' => [['type' => 'text', 'text' => (string) $value]],
            ];
        }

        $link = $params['header_media_url'] ?? $template->header_media_url;
        $id = $params['header_media_id'] ?? null;

        if ($link === null && $id === null) {
            throw new \InvalidArgumentException("{$headerType} header requires a media link or id at send time — set header_media_url on the template or pass header_media_url/header_media_id.");
        }

        $mediaPayload = $id !== null ? ['id' => $id] : ['link' => $link];

        return [
            'type' => 'header',
            'parameters' => [[
                'type' => $headerType,
                $headerType => $mediaPayload,
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>|null
     */
    private static function buildBodyComponent(MessageTemplate $template, array $params): ?array
    {
        $varCount = count(TemplateValidatorService::extractVariableIndices($template->body_text));
        $body = $params['body'] ?? [];

        if ($varCount === 0 && count($body) === 0) {
            return null;
        }

        if (count($body) < $varCount) {
            throw new \InvalidArgumentException("Body has {$varCount} variable(s) but only ".count($body).' value(s) were supplied.');
        }

        $values = array_slice($body, 0, $varCount);

        return [
            'type' => 'body',
            'parameters' => array_map(fn ($text) => ['type' => 'text', 'text' => (string) $text], $values),
        ];
    }

    /**
     * @param  array<string, mixed>  $button
     * @return array<string, mixed>|null
     */
    private static function buildButtonComponent(array $button, int $index, ?string $override): ?array
    {
        $type = $button['type'] ?? '';

        $needsParam = match ($type) {
            'URL' => count(TemplateValidatorService::extractVariableIndices((string) ($button['url'] ?? ''))) > 0,
            'COPY_CODE' => true,
            'QUICK_REPLY', 'PHONE_NUMBER' => $override !== null,
            default => false,
        };

        if (! $needsParam) {
            return null;
        }

        return match ($type) {
            'URL' => [
                'type' => 'button',
                'sub_type' => 'url',
                'index' => (string) $index,
                'parameters' => [['type' => 'text', 'text' => (string) $override]],
            ],
            'COPY_CODE' => [
                'type' => 'button',
                'sub_type' => 'copy_code',
                'index' => (string) $index,
                'parameters' => [['type' => 'coupon_code', 'coupon_code' => trim((string) $override) !== '' ? $override : ($button['example'] ?? '')]],
            ],
            'QUICK_REPLY' => [
                'type' => 'button',
                'sub_type' => 'quick_reply',
                'index' => (string) $index,
                'parameters' => [['type' => 'payload', 'payload' => (string) $override]],
            ],
            default => null,
        };
    }
}
