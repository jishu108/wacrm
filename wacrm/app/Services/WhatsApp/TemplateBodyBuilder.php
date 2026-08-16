<?php

namespace App\Services\WhatsApp;

use App\Models\Account;
use App\Models\MessageTemplate;

/**
 * Template body resolution + rendering. Ported from template-body.ts.
 */
class TemplateBodyBuilder
{
    /**
     * Substitute positional {{1}}, {{2}}… placeholders in a template body.
     * A placeholder with no corresponding param is left as-is.
     *
     * @param  array<int, string>  $params
     */
    public static function renderTemplateBody(string $body, array $params): string
    {
        return preg_replace_callback('/\{\{(\d+)\}\}/', function ($m) use ($params) {
            $idx = (int) $m[1] - 1;

            return $params[$idx] ?? $m[0];
        }, $body) ?? $body;
    }

    /**
     * Positional body values out of either the structured or flat param shape.
     *
     * @param  array<int, string>|null  $templateParams
     * @param  array<string, mixed>|null  $templateMessageParams
     * @return array<int, string>
     */
    public static function templateBodyParams(?array $templateParams, ?array $templateMessageParams): array
    {
        $structured = $templateMessageParams['body'] ?? null;

        if (is_array($structured) && $structured !== []) {
            return array_values(array_filter($structured, fn ($v) => is_string($v)));
        }

        return is_array($templateParams) ? array_values($templateParams) : [];
    }

    private static function baseLanguage(string $language): string
    {
        return strtolower(preg_split('/[_-]/', $language)[0] ?? '');
    }

    /**
     * Resolve the local template row for a send, tolerant of the en / en_US split.
     */
    public static function resolveTemplateRow(Account $account, string $name, ?string $language = null): ?MessageTemplate
    {
        $rows = $account->messageTemplates()
            ->where('name', $name)
            ->orderBy('language')
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $pick = function () use ($rows, $language) {
            if ($language !== null) {
                $wanted = strtolower($language);
                $exact = $rows->first(fn ($r) => strtolower($r->language ?? '') === $wanted);

                if ($exact !== null) {
                    return $exact;
                }

                $wantedBase = self::baseLanguage($language);

                return $rows->first(fn ($r) => self::baseLanguage($r->language ?? '') === $wantedBase);
            }

            return $rows->first(fn ($r) => $r->language === 'en_US')
                ?? $rows->first(fn ($r) => $r->language === 'en')
                ?? $rows->first();
        };

        return $pick();
    }

    /**
     * The text to persist as messages.content_text for a template send.
     *
     * @param  array<int, string>  $params
     */
    public static function templateContentText(?MessageTemplate $row, array $params, ?string $callerText = null): ?string
    {
        if ($callerText !== null && $callerText !== '') {
            return $callerText;
        }

        if ($row === null) {
            return null;
        }

        return self::renderTemplateBody($row->body_text, $params);
    }
}
