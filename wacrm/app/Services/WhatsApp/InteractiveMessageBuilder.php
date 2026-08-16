<?php

namespace App\Services\WhatsApp;

use App\Services\WhatsApp\Exceptions\SendMessageException;

class InteractiveMessageBuilder
{
    /**
     * @param  array<string, mixed>|null  $payload
     *
     * @throws SendMessageException
     */
    public static function validateOrThrow(?array $payload): void
    {
        if ($payload === null) {
            throw new SendMessageException('bad_request', 'Interactive message payload is required.', 400);
        }

        $body = (string) ($payload['body'] ?? '');

        if (trim($body) === '') {
            throw new SendMessageException('bad_request', 'Interactive message body text is required.', 400);
        }

        if (mb_strlen($body) > MetaApiService::INTERACTIVE_LIMITS['bodyMaxLength']) {
            throw new SendMessageException('bad_request', 'Body text exceeds the 1024-character limit.', 400);
        }

        if (($payload['header'] ?? null) !== null && mb_strlen((string) $payload['header']) > MetaApiService::INTERACTIVE_LIMITS['headerTextMaxLength']) {
            throw new SendMessageException('bad_request', 'Header exceeds the 60-character limit.', 400);
        }

        if (($payload['footer'] ?? null) !== null && mb_strlen((string) $payload['footer']) > MetaApiService::INTERACTIVE_LIMITS['footerMaxLength']) {
            throw new SendMessageException('bad_request', 'Footer exceeds the 60-character limit.', 400);
        }

        match ($payload['kind'] ?? null) {
            'buttons' => self::validateButtons($payload),
            'list' => self::validateList($payload),
            default => throw new SendMessageException('bad_request', 'Interactive message must be reply buttons or a list.', 400),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{messageId: string}
     *
     * @throws SendMessageException
     */
    public static function send(MetaApiService $meta, string $phoneNumberId, string $accessToken, string $to, array $payload, ?string $contextMessageId = null): array
    {
        if (($payload['kind'] ?? null) === 'buttons') {
            return $meta->sendInteractiveButtons(
                $phoneNumberId,
                $accessToken,
                $to,
                (string) $payload['body'],
                $payload['buttons'],
                isset($payload['header']) ? (string) $payload['header'] : null,
                isset($payload['footer']) ? (string) $payload['footer'] : null,
                $contextMessageId,
            );
        }

        return $meta->sendInteractiveList(
            $phoneNumberId,
            $accessToken,
            $to,
            (string) $payload['body'],
            (string) ($payload['button_label'] ?? ''),
            $payload['sections'],
            isset($payload['header']) ? (string) $payload['header'] : null,
            isset($payload['footer']) ? (string) $payload['footer'] : null,
            $contextMessageId,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function previewText(array $payload): string
    {
        $body = trim((string) ($payload['body'] ?? ''));

        return $body !== '' ? $body : (($payload['kind'] ?? '') === 'buttons' ? '[buttons]' : '[list]');
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws SendMessageException
     */
    private static function validateButtons(array $payload): void
    {
        $buttons = $payload['buttons'] ?? [];

        if (! is_array($buttons) || count($buttons) < 1) {
            throw new SendMessageException('bad_request', 'Add at least one reply button.', 400);
        }

        if (count($buttons) > MetaApiService::INTERACTIVE_LIMITS['maxButtons']) {
            throw new SendMessageException('bad_request', 'A reply-button message allows at most 3 buttons.', 400);
        }

        $seen = [];

        foreach ($buttons as $button) {
            $id = (string) ($button['id'] ?? '');
            $title = (string) ($button['title'] ?? '');

            if ($id === '') {
                throw new SendMessageException('bad_request', 'Every button needs an id.', 400);
            }

            if (isset($seen[$id])) {
                throw new SendMessageException('bad_request', "Duplicate button id \"{$id}\".", 400);
            }

            $seen[$id] = true;

            if ($title === '') {
                throw new SendMessageException('bad_request', 'Every button needs a label.', 400);
            }

            if (mb_strlen($title) > MetaApiService::INTERACTIVE_LIMITS['buttonTitleMaxLength']) {
                throw new SendMessageException('bad_request', "Button label \"{$title}\" exceeds the 20-character limit.", 400);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws SendMessageException
     */
    private static function validateList(array $payload): void
    {
        $buttonLabel = (string) ($payload['button_label'] ?? '');

        if ($buttonLabel === '') {
            throw new SendMessageException('bad_request', 'The list needs a button label.', 400);
        }

        if (mb_strlen($buttonLabel) > MetaApiService::INTERACTIVE_LIMITS['buttonTitleMaxLength']) {
            throw new SendMessageException('bad_request', 'List button label exceeds the 20-character limit.', 400);
        }

        $sections = $payload['sections'] ?? [];

        if (! is_array($sections) || count($sections) < 1) {
            throw new SendMessageException('bad_request', 'Add at least one list section.', 400);
        }

        $seen = [];
        $total = 0;

        foreach ($sections as $section) {
            $rows = $section['rows'] ?? [];

            if (! is_array($rows)) {
                throw new SendMessageException('bad_request', 'Every list section needs rows.', 400);
            }

            foreach ($rows as $row) {
                $total++;
                $id = (string) ($row['id'] ?? '');
                $title = (string) ($row['title'] ?? '');

                if ($id === '') {
                    throw new SendMessageException('bad_request', 'Every list row needs an id.', 400);
                }

                if (isset($seen[$id])) {
                    throw new SendMessageException('bad_request', "Duplicate list row id \"{$id}\".", 400);
                }

                $seen[$id] = true;

                if ($title === '') {
                    throw new SendMessageException('bad_request', 'Every list row needs a title.', 400);
                }

                if (mb_strlen($title) > MetaApiService::INTERACTIVE_LIMITS['listRowTitleMaxLength']) {
                    throw new SendMessageException('bad_request', "List row title \"{$title}\" exceeds the 24-character limit.", 400);
                }
            }
        }

        if ($total < 1) {
            throw new SendMessageException('bad_request', 'Add at least one list row.', 400);
        }

        if ($total > MetaApiService::INTERACTIVE_LIMITS['maxListRowsTotal']) {
            throw new SendMessageException('bad_request', 'A list allows at most 10 rows in total.', 400);
        }
    }
}
