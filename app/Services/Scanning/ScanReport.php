<?php

namespace App\Services\Scanning;

final readonly class ScanReport
{
    /**
     * @param  array  $result  normalised result, see ScanResult::normalize()
     */
    public function __construct(
        public array $result,
        public string $model,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
    ) {}
}
