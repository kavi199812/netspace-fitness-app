<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Services\PlanPresenter;
use App\Services\PlanTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlanController extends Controller
{
    public function __construct(private readonly PlanPresenter $presenter, private readonly PlanTracker $tracker) {}

    /** Rules shared by create and update; $sometimes lets update send only what changed. */
    private function rules(bool $sometimes): array
    {
        $req = $sometimes ? 'sometimes' : 'required';

        return [
            'name' => [$req, 'string', 'max:80'],
            'coach_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:-1 year', 'before_or_equal:+2 years'],
            'weeks' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:52'],
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $plans = Plan::where('user_id', $request->user()->id)->with('days.exercises')->orderByDesc('is_active')->orderByDesc('id')->get();

        return response()->json(['plans' => $plans->map(fn (Plan $p) => $this->presenter->summary($p))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate($this->rules(false));

        if (Plan::where('user_id', $user->id)->count() >= Plan::MAX_PER_USER) {
            throw ValidationException::withMessages(['name' => 'You have reached the limit of saved plans. Delete an old one first.']);
        }

        $plan = DB::transaction(function () use ($user, $data) {
            $plan = Plan::create([
                'user_id' => $user->id,
                'name' => trim($data['name']),
                'coach_name' => $this->clean($data['coach_name'] ?? null),
                'notes' => $this->clean($data['notes'] ?? null),
                'start_date' => $data['start_date'] ?? null,
                'weeks' => $data['weeks'] ?? null,
                // The first plan becomes the active one automatically.
                'is_active' => ! Plan::where('user_id', $user->id)->where('is_active', true)->exists(),
            ]);
            $plan->createDays();

            return $plan;
        });

        return response()->json(['plan' => $this->presenter->full($plan)], 201);
    }

    public function show(Request $request, Plan $plan): JsonResponse
    {
        $this->authorizeOwner($request, $plan);

        return response()->json(['plan' => $this->presenter->full($plan)]);
    }

    public function update(Request $request, Plan $plan): JsonResponse
    {
        $this->authorizeOwner($request, $plan);

        $data = $request->validate($this->rules(true) + ['is_active' => ['sometimes', 'boolean']]);

        DB::transaction(function () use ($request, $plan, $data) {
            foreach (['coach_name', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $plan->{$field} = $this->clean($data[$field]);
                }
            }
            if (isset($data['name'])) {
                $plan->name = trim($data['name']);
            }
            foreach (['start_date', 'weeks'] as $field) {
                if (array_key_exists($field, $data)) {
                    $plan->{$field} = $data[$field];
                }
            }
            if (array_key_exists('is_active', $data)) {
                if ($data['is_active']) {
                    // Only one active plan: switching deactivates the others.
                    Plan::where('user_id', $request->user()->id)->where('id', '!=', $plan->id)->update(['is_active' => false]);
                }
                $plan->is_active = $data['is_active'];
            }

            $plan->save();
        });

        return response()->json(['plan' => $this->presenter->full($plan)]);
    }

    public function destroy(Request $request, Plan $plan): JsonResponse
    {
        $this->authorizeOwner($request, $plan);

        $plan->delete(); // days and their exercises go with it; workouts already done are kept

        return response()->json(['ok' => true]);
    }

    /** What is on today (the customer's local date), for the Main menu. */
    public function today(Request $request): JsonResponse
    {
        $data = $request->validate(['today' => ['nullable', 'date_format:Y-m-d']]);
        $today = $data['today'] ?? now()->toDateString();

        $plan = Plan::where('user_id', $request->user()->id)->where('is_active', true)->first();

        return response()->json($plan ? $this->tracker->today($plan, $today) : ['plan' => null]);
    }

    public function week(Request $request, Plan $plan): JsonResponse
    {
        $this->authorizeOwner($request, $plan);

        $data = $request->validate([
            'today' => ['nullable', 'date_format:Y-m-d'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $today = $data['today'] ?? now()->toDateString();

        return response()->json($this->tracker->week($plan, $today, $data['date'] ?? null) + [
            'progress' => PlanTracker::progress($plan, $today),
        ]);
    }

    public function adherence(Request $request, Plan $plan): JsonResponse
    {
        $this->authorizeOwner($request, $plan);

        $data = $request->validate([
            'today' => ['nullable', 'date_format:Y-m-d'],
            'weeks' => ['nullable', 'integer', 'min:1', 'max:26'],
        ]);

        return response()->json([
            'weeks' => $this->tracker->adherence($plan, $data['today'] ?? now()->toDateString(), (int) ($data['weeks'] ?? 6)),
        ]);
    }

    private function authorizeOwner(Request $request, Plan $plan): void
    {
        abort_unless($plan->user_id === $request->user()->id, 404);
    }

    private function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
