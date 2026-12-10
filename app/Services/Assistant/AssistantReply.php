<?php

namespace App\Services\Assistant;

final readonly class AssistantReply
{
    public function __construct(
        public string $text,
        public string $model,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
    ) {}
}
