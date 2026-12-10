<?php

namespace App\Contracts;

use App\Services\Assistant\AssistantReply;
use App\Services\Scanning\ScanFailedException;

interface FitnessAssistant
{
    /**
     * Answer the last message of a conversation.
     *
     * @param  list<array{role: 'user'|'assistant', content: string}>  $messages  oldest first; starts and ends with the user
     * @param  string  $about  facts about the person (sex, age, height, weight, goal...), one per line
     *
     * @throws ScanFailedException when no usable answer could be produced
     */
    public function reply(array $messages, string $about = ''): AssistantReply;
}
