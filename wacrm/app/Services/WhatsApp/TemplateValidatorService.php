<?php

namespace App\Services\WhatsApp;

use InvalidArgumentException;

/**
 * Pure validators for message templates, run before the Meta submit call.
 * Ported from src/lib/whatsapp/template-validators.ts.
 */
class TemplateValidatorService
{
    public const LIMITS = [
        'bodyMaxLength' => 1024,
        'footerMaxLength' => 60,
        'headerTextMaxLength' => 60,
        'buttonTextMaxLength' => 25,
        'maxButtonsTotal' => 10,
        'maxUrlButtons' => 2,
        'maxPhoneButtons' => 1,
        'maxCopyCodeButtons' => 1,
    ];

    public static function validateName(string $name): void
    {
        if ($name === '') {
            throw new InvalidArgumentException('Template name is required.');
        }

        if (! preg_match('/^[a-z0-9_]{1,512}$/', $name)) {
            throw new InvalidArgumentException('Template name must use only lowercase letters, digits, and underscores (1-512 chars).');
        }
    }

    /**
     * @return array<int, int>
     */
    public static function extractVariableIndices(string $text): array
    {
        preg_match_all('/\{\{(\d+)\}\}/', $text, $matches);

        $indices = [];

        foreach ($matches[1] as $raw) {
            $n = (int) $raw;

            if ($n >= 1 && ! in_array($n, $indices, true)) {
                $indices[] = $n;
            }
        }

        sort($indices);

        return $indices;
    }

    /**
     * @param  array<int, int>  $indices
     */
    private static function assertContiguous(array $indices, string $where): void
    {
        foreach ($indices as $i => $n) {
            if ($n !== $i + 1) {
                $list = implode(', ', array_map(fn ($n) => "{{{$n}}}", $indices));

                throw new InvalidArgumentException("{$where} variables must be contiguous starting at {{1}} — found {$list}.");
            }
        }
    }

    /**
     * @return array<int, int>
     */
    public static function validateBody(string $bodyText): array
    {
        if (trim($bodyText) === '') {
            throw new InvalidArgumentException('Body text is required.');
        }

        if (mb_strlen($bodyText) > self::LIMITS['bodyMaxLength']) {
            throw new InvalidArgumentException('Body text exceeds '.self::LIMITS['bodyMaxLength'].' chars (got '.mb_strlen($bodyText).').');
        }

        $indices = self::extractVariableIndices($bodyText);
        self::assertContiguous($indices, 'Body');

        return $indices;
    }

    public static function validateFooter(?string $footerText): void
    {
        if ($footerText === null || $footerText === '') {
            return;
        }

        if (mb_strlen($footerText) > self::LIMITS['footerMaxLength']) {
            throw new InvalidArgumentException('Footer text exceeds '.self::LIMITS['footerMaxLength'].' chars (got '.mb_strlen($footerText).').');
        }

        if (self::extractVariableIndices($footerText) !== []) {
            throw new InvalidArgumentException('Footer text cannot contain {{N}} variables (Meta rule).');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function validateHeader(array $payload): int
    {
        $headerType = $payload['header_type'] ?? null;
        $headerContent = $payload['header_content'] ?? null;
        $headerMediaUrl = $payload['header_media_url'] ?? null;
        $headerHandle = $payload['header_handle'] ?? null;

        if ($headerType === null || $headerType === '') {
            return 0;
        }

        if ($headerType === 'text') {
            if ($headerContent === null || trim((string) $headerContent) === '') {
                throw new InvalidArgumentException('Text header requires header_content.');
            }

            if (mb_strlen((string) $headerContent) > self::LIMITS['headerTextMaxLength']) {
                throw new InvalidArgumentException('Header text exceeds '.self::LIMITS['headerTextMaxLength'].' chars (got '.mb_strlen((string) $headerContent).').');
            }

            $indices = self::extractVariableIndices((string) $headerContent);

            if (count($indices) > 1) {
                throw new InvalidArgumentException('Text header supports at most one variable — found '.count($indices).' (Meta rule).');
            }

            if (count($indices) === 1 && $indices[0] !== 1) {
                throw new InvalidArgumentException('Text header variable must be {{1}} (Meta rule).');
            }

            return count($indices);
        }

        if ($headerMediaUrl === null && $headerHandle === null) {
            throw new InvalidArgumentException("{$headerType} header requires either a public sample URL (header_media_url) or a Resumable Upload handle (header_handle).");
        }

        if ($headerMediaUrl !== null && ! filter_var($headerMediaUrl, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException('header_media_url must be a valid URL.');
        }

        return 0;
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $buttons
     */
    public static function validateButtons(?array $buttons): void
    {
        if ($buttons === null || $buttons === []) {
            return;
        }

        if (count($buttons) > self::LIMITS['maxButtonsTotal']) {
            throw new InvalidArgumentException('Templates can have at most '.self::LIMITS['maxButtonsTotal'].' buttons (got '.count($buttons).').');
        }

        $counts = ['QUICK_REPLY' => 0, 'URL' => 0, 'PHONE_NUMBER' => 0, 'COPY_CODE' => 0];

        foreach ($buttons as $b) {
            $counts[$b['type'] ?? ''] = ($counts[$b['type'] ?? ''] ?? 0) + 1;
        }

        if ($counts['URL'] > self::LIMITS['maxUrlButtons']) {
            throw new InvalidArgumentException('At most '.self::LIMITS['maxUrlButtons'].' URL buttons allowed (got '.$counts['URL'].').');
        }

        if ($counts['PHONE_NUMBER'] > self::LIMITS['maxPhoneButtons']) {
            throw new InvalidArgumentException('At most '.self::LIMITS['maxPhoneButtons'].' PHONE_NUMBER button allowed (got '.$counts['PHONE_NUMBER'].').');
        }

        if ($counts['COPY_CODE'] > self::LIMITS['maxCopyCodeButtons']) {
            throw new InvalidArgumentException('At most '.self::LIMITS['maxCopyCodeButtons'].' COPY_CODE button allowed (got '.$counts['COPY_CODE'].').');
        }

        $sawNonQuickReply = false;

        foreach ($buttons as $b) {
            $type = $b['type'] ?? '';

            if ($type === 'QUICK_REPLY') {
                if ($sawNonQuickReply) {
                    throw new InvalidArgumentException('QUICK_REPLY buttons cannot be interleaved with URL / PHONE_NUMBER / COPY_CODE buttons — group them at the start.');
                }
            } else {
                $sawNonQuickReply = true;
            }
        }

        foreach ($buttons as $i => $b) {
            $type = $b['type'] ?? '';
            $text = (string) ($b['text'] ?? '');

            if (trim($text) === '') {
                throw new InvalidArgumentException('Button #'.($i + 1)." ({$type}) is missing text.");
            }

            if (mb_strlen($text) > self::LIMITS['buttonTextMaxLength']) {
                throw new InvalidArgumentException('Button #'.($i + 1).' text exceeds '.self::LIMITS['buttonTextMaxLength'].' chars.');
            }

            switch ($type) {
                case 'URL':
                    if (trim((string) ($b['url'] ?? '')) === '') {
                        throw new InvalidArgumentException('URL button #'.($i + 1).' is missing url.');
                    }

                    $urlVars = self::extractVariableIndices((string) $b['url']);

                    if (count($urlVars) > 1) {
                        throw new InvalidArgumentException('URL button #'.($i + 1).' can have at most one variable (Meta rule).');
                    }

                    if (count($urlVars) === 1) {
                        if ($urlVars[0] !== 1) {
                            throw new InvalidArgumentException('URL button #'.($i + 1).' variable must be {{1}} (Meta rule).');
                        }

                        if (trim((string) ($b['example'] ?? '')) === '') {
                            throw new InvalidArgumentException('URL button #'.($i + 1).' uses {{1}} — Meta requires an example value.');
                        }
                    }
                    break;

                case 'PHONE_NUMBER':
                    if (trim((string) ($b['phone_number'] ?? '')) === '') {
                        throw new InvalidArgumentException('PHONE_NUMBER button #'.($i + 1).' is missing phone_number.');
                    }
                    break;

                case 'COPY_CODE':
                    if (trim((string) ($b['example'] ?? '')) === '') {
                        throw new InvalidArgumentException('COPY_CODE button #'.($i + 1).' is missing example value.');
                    }
                    break;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function validateSampleValues(array $payload, int $bodyVarCount, int $headerVarCount): void
    {
        $samples = $payload['sample_values'] ?? [];
        $body = $samples['body'] ?? [];
        $header = $samples['header'] ?? [];

        if (count($body) !== $bodyVarCount) {
            throw new InvalidArgumentException("Body has {$bodyVarCount} variable(s) — supply exactly {$bodyVarCount} sample value(s) (got ".count($body).').');
        }

        if (count($header) !== $headerVarCount) {
            throw new InvalidArgumentException("Header has {$headerVarCount} variable(s) — supply exactly {$headerVarCount} sample value(s) (got ".count($header).').');
        }

        foreach ($body as $i => $value) {
            if (trim((string) $value) === '') {
                throw new InvalidArgumentException('Body sample value #'.($i + 1).' is empty.');
            }
        }

        foreach ($header as $i => $value) {
            if (trim((string) $value) === '') {
                throw new InvalidArgumentException('Header sample value #'.($i + 1).' is empty.');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{body_var_count: int, header_var_count: int}
     */
    public static function validateTemplatePayload(array $payload): array
    {
        self::validateName((string) ($payload['name'] ?? ''));

        if (trim((string) ($payload['language'] ?? '')) === '') {
            throw new InvalidArgumentException('Language is required.');
        }

        $bodyVars = self::validateBody((string) ($payload['body_text'] ?? ''));
        self::validateFooter(isset($payload['footer_text']) ? (string) $payload['footer_text'] : null);
        $headerVarCount = self::validateHeader($payload);
        self::validateButtons($payload['buttons'] ?? null);
        self::validateSampleValues($payload, count($bodyVars), $headerVarCount);

        return [
            'body_var_count' => count($bodyVars),
            'header_var_count' => $headerVarCount,
        ];
    }
}
