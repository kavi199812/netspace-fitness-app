<?php

namespace App\Services\Assistant;

use App\Contracts\FitnessAssistant;

/** A few canned answers so the chat can be built and tried without an API key. */
class MockFitnessAssistant implements FitnessAssistant
{
    public function reply(array $messages, string $about = ''): AssistantReply
    {
        if (! app()->runningUnitTests()) {
            usleep(900_000); // feel like a real network call in local development
        }

        $question = mb_strtolower((string) (end($messages)['content'] ?? ''));

        $answer = match (true) {
            str_contains($question, 'eat') || str_contains($question, 'food') || str_contains($question, 'protein') => "Good protein choices you can find easily:\n- Eggs (about 6 g protein each)\n- Chicken breast (about 30 g per 100 g)\n- Fish, dhal, chickpeas and milk\n\nTry to have some protein with every meal. What is your goal: losing weight or building muscle?",
            str_contains($question, 'belly') || str_contains($question, 'lose') || str_contains($question, 'weight') => "You can't pick where fat comes off, but these work for the whole body:\n- Eat a little less than you burn, mostly home-cooked food\n- Walk 8,000+ steps a day\n- Lift weights 3 times a week\n- Sleep 7 to 8 hours\n\nWould you like a simple weekly plan?",
            default => "Thanks for your question! (This is a sample answer from the mock assistant.) Ask me about exercises, gym machines, food, protein or losing weight, and I will help you step by step.",
        };

        return new AssistantReply(text: $answer, model: 'mock');
    }
}
