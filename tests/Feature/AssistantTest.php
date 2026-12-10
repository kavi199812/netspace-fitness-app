<?php

namespace Tests\Feature;

use App\Contracts\FitnessAssistant;
use App\Models\AccessRequest;
use App\Models\AssistantMessage;
use App\Models\AssistantProfile;
use App\Models\BodyEntry;
use App\Models\User;
use App\Services\Assistant\AssistantReply;
use App\Services\Assistant\MockFitnessAssistant;
use App\Services\Scanning\ScanFailedException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssistantTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<list<array>> what the fake AI was sent, one entry per call */
    private array $seen = [];

    /** @var list<string> */
    private array $told = [];

    private function approvedUser(bool $withProfile = true): User
    {
        $user = User::factory()->create();
        AccessRequest::create(['user_id' => $user->id, 'etsy_order_id' => (string) random_int(1000000000, 9999999999), 'status' => 'approved']);

        if ($withProfile) {
            AssistantProfile::create(['user_id' => $user->id] + $this->details());
        }

        return $user;
    }

    private function details(array $override = []): array
    {
        return $override + ['sex' => 'female', 'age' => 28, 'height_cm' => 162, 'weight_kg' => 68, 'goal' => 'lose', 'level' => 'beginner', 'health_notes' => null];
    }

    private function fakeAssistant(?\Throwable $fail = null): void
    {
        $test = $this;

        $this->app->instance(FitnessAssistant::class, new class($fail, $test) implements FitnessAssistant
        {
            public function __construct(private ?\Throwable $fail, private $test) {}

            public function reply(array $messages, string $about = ''): AssistantReply
            {
                $this->test->recordCall($messages, $about);

                if ($this->fail) {
                    throw $this->fail;
                }

                return new AssistantReply('Eat more protein.', 'fake-model', 100, 20);
            }
        });
    }

    public function recordCall(array $messages, string $about): void
    {
        $this->seen[] = $messages;
        $this->told[] = $about;
    }

    public function test_the_chat_cannot_start_before_the_first_time_questions(): void
    {
        $this->fakeAssistant();
        $user = $this->approvedUser(withProfile: false);

        $this->actingAs($user)->getJson('/api/assistant')->assertOk()->assertJsonPath('profile', null);
        $this->actingAs($user)->postJson('/api/assistant', ['message' => 'hi'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'profile_required');

        $this->assertSame([], $this->seen);
    }

    public function test_saving_the_questions_then_the_ai_is_told_about_the_person(): void
    {
        $this->fakeAssistant();
        $user = $this->approvedUser(withProfile: false);

        $this->actingAs($user)->putJson('/api/assistant/profile', $this->details(['health_notes' => 'Bad left knee', 'consent' => true]))
            ->assertOk()
            ->assertJsonPath('profile.age', 28)
            ->assertJsonPath('profile.health_notes', 'Bad left knee');

        $this->actingAs($user)->postJson('/api/assistant', ['message' => 'plan?'])->assertCreated();

        $about = $this->told[0];
        $this->assertStringContainsString('Sex: female', $about);
        $this->assertStringContainsString('Age: 28', $about);
        $this->assertStringContainsString('Height: 162 cm', $about);
        $this->assertStringContainsString('Weight: 68 kg', $about);
        $this->assertStringContainsString('Goal: lose weight', $about);
        $this->assertStringContainsString('"Bad left knee"', $about);
    }

    public function test_a_newer_weigh_in_replaces_the_weight_from_the_form(): void
    {
        $this->fakeAssistant();
        $user = $this->approvedUser();
        BodyEntry::create(['user_id' => $user->id, 'measured_on' => now()->addDay()->toDateString(), 'weight_kg' => 65.5]);

        $this->actingAs($user)->postJson('/api/assistant', ['message' => 'hi'])->assertCreated();

        $this->assertStringContainsString('Weight: 65.5 kg', $this->told[0]);
    }

    public function test_the_questions_are_validated_and_need_consent(): void
    {
        $user = $this->approvedUser(withProfile: false);

        $this->actingAs($user)->putJson('/api/assistant/profile', [])
            ->assertJsonValidationErrors(['sex', 'age', 'height_cm', 'weight_kg', 'goal', 'level', 'consent']);
        $this->actingAs($user)->putJson('/api/assistant/profile', $this->details(['age' => 12, 'consent' => true]))->assertJsonValidationErrors('age');
        $this->actingAs($user)->putJson('/api/assistant/profile', $this->details(['weight_kg' => 500, 'consent' => true]))->assertJsonValidationErrors('weight_kg');
        $this->actingAs($user)->putJson('/api/assistant/profile', $this->details(['consent' => false]))->assertJsonValidationErrors('consent');

        $this->assertSame(0, AssistantProfile::count());
    }

    public function test_the_form_is_prefilled_from_what_the_app_already_knows(): void
    {
        $user = $this->approvedUser(withProfile: false);
        BodyEntry::create(['user_id' => $user->id, 'measured_on' => now()->toDateString(), 'weight_kg' => 70.2]);

        $this->actingAs($user)->getJson('/api/assistant')->assertOk()->assertJsonPath('prefill.weight_kg', 70.2);
    }

    public function test_a_question_gets_an_answer_and_both_are_saved(): void
    {
        $this->fakeAssistant();
        $user = $this->approvedUser();

        $this->actingAs($user)->postJson('/api/assistant', ['message' => 'protein kiyanne mokakda?'])
            ->assertCreated()
            ->assertJsonPath('messages.0.role', 'user')
            ->assertJsonPath('messages.0.content', 'protein kiyanne mokakda?')
            ->assertJsonPath('messages.1.role', 'assistant')
            ->assertJsonPath('messages.1.content', 'Eat more protein.')
            ->assertJsonPath('remaining_today', config('fitness.assistant.daily_limit') - 1);

        $this->assertSame(2, AssistantMessage::where('user_id', $user->id)->count());
    }

    public function test_earlier_messages_are_sent_as_context_and_start_with_the_user(): void
    {
        $this->fakeAssistant();
        $user = $this->approvedUser();

        $this->actingAs($user)->postJson('/api/assistant', ['message' => 'first'])->assertCreated();
        $this->actingAs($user)->postJson('/api/assistant', ['message' => 'second'])->assertCreated();

        $this->assertSame([['role' => 'user', 'content' => 'first']], $this->seen[0]);
        $this->assertSame(
            [['role' => 'user', 'content' => 'first'], ['role' => 'assistant', 'content' => 'Eat more protein.'], ['role' => 'user', 'content' => 'second']],
            $this->seen[1],
        );
    }

    public function test_input_is_validated(): void
    {
        $this->fakeAssistant();
        $user = $this->approvedUser();

        $this->actingAs($user)->postJson('/api/assistant', [])->assertJsonValidationErrors('message');
        $this->actingAs($user)->postJson('/api/assistant', ['message' => str_repeat('a', 1001)])->assertJsonValidationErrors('message');
        $this->actingAs($user)->postJson('/api/assistant', ['message' => '   '])->assertUnprocessable();

        $this->assertSame(0, AssistantMessage::count());
        $this->assertSame([], $this->seen);
    }

    public function test_the_daily_limit_stops_more_questions(): void
    {
        config(['fitness.assistant.daily_limit' => 2]);
        $this->fakeAssistant();
        $user = $this->approvedUser();

        $this->actingAs($user)->postJson('/api/assistant', ['message' => 'one'])->assertCreated();
        $this->actingAs($user)->postJson('/api/assistant', ['message' => 'two'])->assertCreated()->assertJsonPath('remaining_today', 0);
        $this->actingAs($user)->postJson('/api/assistant', ['message' => 'three'])->assertStatus(429)->assertJsonPath('code', 'daily_limit');

        $this->assertCount(2, $this->seen);
    }

    public function test_a_failed_answer_saves_nothing_and_shows_a_friendly_message(): void
    {
        $this->fakeAssistant(new ScanFailedException('The assistant is very busy right now. Please try again in a minute.', 503, 'overloaded'));
        $user = $this->approvedUser();

        $this->actingAs($user)->postJson('/api/assistant', ['message' => 'hello'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'The assistant is very busy right now. Please try again in a minute.');

        $this->assertSame(0, AssistantMessage::count());
    }

    public function test_history_is_oldest_first_and_only_mine_and_can_be_cleared(): void
    {
        $this->fakeAssistant();
        $me = $this->approvedUser();
        $other = $this->approvedUser();

        $this->actingAs($me)->postJson('/api/assistant', ['message' => 'mine'])->assertCreated();
        $this->actingAs($other)->postJson('/api/assistant', ['message' => 'theirs'])->assertCreated();

        $this->actingAs($me)->getJson('/api/assistant')
            ->assertOk()
            ->assertJsonCount(2, 'messages')
            ->assertJsonPath('messages.0.content', 'mine')
            ->assertJsonPath('messages.1.role', 'assistant');

        $this->actingAs($me)->deleteJson('/api/assistant')->assertOk();

        $this->actingAs($me)->getJson('/api/assistant')->assertJsonCount(0, 'messages');
        $this->assertSame(2, AssistantMessage::where('user_id', $other->id)->count());
    }

    public function test_only_approved_customers_can_chat(): void
    {
        $this->fakeAssistant();

        $this->getJson('/api/assistant')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->postJson('/api/assistant', ['message' => 'hi'])->assertForbidden();
    }

    public function test_the_mock_assistant_answers_something_useful(): void
    {
        $reply = (new MockFitnessAssistant)->reply([['role' => 'user', 'content' => 'What should I eat for protein?']]);

        $this->assertStringContainsString('Eggs', $reply->text);
        $this->assertSame('mock', $reply->model);
    }
}
