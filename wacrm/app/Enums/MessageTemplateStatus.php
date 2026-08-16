<?php

namespace App\Enums;

enum MessageTemplateStatus: string
{
    case Draft = 'DRAFT';
    case Pending = 'PENDING';
    case Approved = 'APPROVED';
    case Rejected = 'REJECTED';
    case Paused = 'PAUSED';
    case Disabled = 'DISABLED';
    case InAppeal = 'IN_APPEAL';
    case PendingDeletion = 'PENDING_DELETION';

    /**
     * Normalize an upstream status string into this enum (PENDING_REVIEW → PENDING).
     */
    public static function normalize(string $raw): self
    {
        $upper = strtoupper(trim($raw));

        if ($upper === 'PENDING_REVIEW') {
            return self::Pending;
        }

        return self::tryFrom($upper) ?? self::Pending;
    }
}
