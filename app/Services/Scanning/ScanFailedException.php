<?php

namespace App\Services\Scanning;

use RuntimeException;

/** A scan that produced no usable result. $userMessage is safe to show to the customer. */
class ScanFailedException extends RuntimeException
{
    public function __construct(
        public readonly string $userMessage,
        public readonly int $status = 503,
        ?string $detail = null,
    ) {
        // $detail is for our logs only (it may contain provider error text).
        parent::__construct($detail ?? $userMessage);
    }
}
