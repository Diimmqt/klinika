<?php

namespace App\Services\Satusehat;

use RuntimeException;

class SatusehatException extends RuntimeException
{
    /**
     * @param  array<string, mixed>|null  $operationOutcome
     */
    public function __construct(
        string $message,
        public readonly int $statusCode = 0,
        public readonly ?array $operationOutcome = null,
    ) {
        parent::__construct($message, $statusCode);
    }
}
