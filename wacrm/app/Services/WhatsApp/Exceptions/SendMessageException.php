<?php

namespace App\Services\WhatsApp\Exceptions;

use RuntimeException;

class SendMessageException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status,
    ) {
        parent::__construct($message);
    }
}
