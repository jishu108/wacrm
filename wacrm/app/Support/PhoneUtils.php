<?php

namespace App\Support;

/**
 * Phone number helpers ported from src/lib/whatsapp/phone-utils.ts.
 */
final class PhoneUtils
{
    /**
     * Normalize a phone number by removing all non-digit characters.
     */
    public static function normalize(?string $phone): string
    {
        if ($phone === null || $phone === '') {
            return '';
        }

        $digits = preg_replace('/\D/', '', $phone);

        return $digits ?? '';
    }

    /**
     * Compare two phone numbers accounting for trunk-prefix differences.
     */
    public static function phonesMatch(string $phone1, string $phone2): bool
    {
        $n1 = self::normalize($phone1);
        $n2 = self::normalize($phone2);

        if ($n1 === $n2) {
            return true;
        }

        if (strlen($n1) >= 8 && strlen($n2) >= 8) {
            return substr($n1, -8) === substr($n2, -8);
        }

        return false;
    }

    /**
     * Validate an E.164-like phone number (7-15 digits starting with non-zero).
     */
    public static function isValidE164(string $phone): bool
    {
        return (bool) preg_match('/^\+?[1-9]\d{6,14}$/', $phone);
    }

    /**
     * Generate plausible phone-number variants for retry when Meta's sandbox
     * rejects a number with "not in allowed list". Original first.
     *
     * @return array<int, string>
     */
    public static function phoneVariants(string $sanitized): array
    {
        if ($sanitized === '') {
            return [];
        }

        $variants = [$sanitized];
        $seen = [$sanitized => true];

        foreach ([1, 2, 3] as $ccLen) {
            if (strlen($sanitized) <= $ccLen) {
                continue;
            }

            $cc = substr($sanitized, 0, $ccLen);
            $rest = substr($sanitized, $ccLen);

            if (! str_starts_with($rest, '0')) {
                $variant = $cc.'0'.$rest;
                if (! isset($seen[$variant])) {
                    $seen[$variant] = true;
                    $variants[] = $variant;
                }
            }

            if (str_starts_with($rest, '0')) {
                $variant = $cc.substr($rest, 1);
                if (! isset($seen[$variant])) {
                    $seen[$variant] = true;
                    $variants[] = $variant;
                }
            }
        }

        return $variants;
    }

    /**
     * True when a Meta API error indicates the recipient isn't in the allowed list.
     */
    public static function isRecipientNotAllowedError(string $message): bool
    {
        return (bool) preg_match('/131030|not in allowed list|not in the allowed list/i', $message);
    }
}
