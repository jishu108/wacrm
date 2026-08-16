<?php

namespace App\Enums;

enum BroadcastRecipientStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Replied = 'replied';
    case Failed = 'failed';

    /**
     * The happy-path ladder — forward-only transitions.
     */
    public function ladderLevel(): int
    {
        return match ($this) {
            self::Pending => 0,
            self::Sent => 1,
            self::Delivered => 2,
            self::Read => 3,
            self::Replied => 4,
            self::Failed => -1,
        };
    }

    /**
     * Can a recipient transition from $current to $incoming?
     */
    public static function isValidTransition(self $current, self $incoming): bool
    {
        if ($incoming === self::Failed) {
            return $current === self::Pending || $current === self::Sent;
        }

        if ($current === self::Failed) {
            return false;
        }

        return $incoming->ladderLevel() > $current->ladderLevel();
    }
}
