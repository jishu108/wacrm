<?php

namespace App\Services\WhatsApp\Exceptions;

use RuntimeException;

class MetaApiException extends RuntimeException
{
    public static function fromResponse(int $status, string $fallback): self
    {
        return new self("Meta API error ({$status}): {$fallback}");
    }
}
