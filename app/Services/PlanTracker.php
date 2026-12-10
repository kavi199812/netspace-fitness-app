<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\PlanDay;
use App\Models\Workout;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Works out where the customer is in their coach's plan: what is on today, which days this
 * week are done / missed, and how many planned days they completed in past weeks.
 *
 * "Done" = a FINISHED workout started from that plan day, anywhere in the same Monday-Sunday week
 * (so doing Monday's session on Tuesday still counts). All dates are the customer's own local dates.
 */
class PlanTracker
{
    public static function weekStart(Carbon $date): Carbon
    {
        return $date->copy()->startOfDay()->startOfWeek(Carbon::MONDAY);
    }

    /** running | not_started | finished, plus "Week 3 of 8" numbers when the plan has a start date. */
    public static function progress(Plan $plan, string $today): array
    {
        $out = ['state' => 'running', 'week' => null, 'weeks' => $plan->weeks, 'starts_on' => $plan->start_date?->toDateString()];

        if (! $plan->start_date) {
            return $out;
        }

        $start = $plan->start_date->copy()->startOfDay();
        $now = Carbon::parse($today)->startOfDay();

        if ($now->lt($start)) {
            return ['state' => 'not_started'] + $out;
        }

        $week = intdiv((int) (($now->getTimestamp() - $start->getTimestamp()) / 86400), 7) + 1;
        $out['week'] = $week;

        if ($plan->weeks && $week > $plan->weeks) {
            $out['state'] = 'finished';
        }

        return $out;
    }

    /**
     * Status of every day in the week that contains $date (default: today).
     *
     * @return array{week_start: string, days: list<array>, summary: array{planned: int, done: int}}
     */
    public function week(Plan $plan, string $today, ?string $date = null): array
    {
        $plan->loadMissing('days.exercises.exercise');

        $start = self::weekStart(Carbon::parse($date ?? $today));
        $now = Carbon::parse($today)->startOfDay();
        $byDay = $this->workoutsByDay($plan, $start, $start->copy()->addDays(6));

        $days = [];
        $planned = 0;
        $done = 0;

        /** @var PlanDay $day */
        foreach ($plan->days as $day) {
            $when = $start->copy()->addDays($day->weekday - 1);
            $training = $day->exercises->isNotEmpty();
            $finished = $byDay[$day->id]['finished'] ?? null;
            $open = $byDay[$day->id]['open'] ?? null;

            $status = match (true) {
                ! $training => 'rest',
                $finished !== null => 'done',
                $open !== null => 'in_progress',
                $when->lt($now) => 'missed',
                $when->eq($now) => 'today',
                default => 'upcoming',
            };

            if ($training) {
                $planned++;
                $done += $status === 'done' ? 1 : 0;
            }

            $days[] = [
                'id' => $day->id,
                'weekday' => $day->weekday,
                'weekday_name' => $day->weekdayName(),
                'date' => $when->toDateString(),
                'title' => $day->title,
                'notes' => $day->notes,
                'exercise_count' => $day->exercises->count(),
                'exercises' => $day->exercises->map->toSpa()->values(),
                'status' => $status,
                'workout_id' => ($finished ?? $open)?->id,
            ];
        }

        return ['week_start' => $start->toDateString(), 'days' => $days, 'summary' => ['planned' => $planned, 'done' => $done]];
    }

    /** What the Main menu shows: today's session, and whether it is to do, running or done. */
    public function today(Plan $plan, string $today): array
    {
        $progress = self::progress($plan, $today);
        $base = [
            'plan' => ['id' => $plan->id, 'name' => $plan->name, 'coach_name' => $plan->coach_name],
            'progress' => $progress,
            'day' => null,
            'status' => 'none',
            'workout_id' => null,
            'week' => null,
        ];

        if ($progress['state'] !== 'running') {
            return $base;
        }

        $week = $this->week($plan, $today);
        $day = collect($week['days'])->firstWhere('date', $today);

        return [
            'day' => [
                'id' => $day['id'],
                'weekday' => $day['weekday'],
                'weekday_name' => $day['weekday_name'],
                'title' => $day['title'],
                'notes' => $day['notes'],
                'exercise_count' => $day['exercise_count'],
            ],
            'status' => $day['status'] === 'today' ? 'todo' : $day['status'], // rest | todo | in_progress | done
            'workout_id' => $day['workout_id'],
            'week' => $week['summary'],
        ] + $base;
    }

    /**
     * Completed vs planned days for the last N weeks, oldest first. Weeks before the plan began are left out.
     *
     * @return list<array{week_start: string, planned: int, done: int}>
     */
    public function adherence(Plan $plan, string $today, int $weeks = 6): array
    {
        $plan->loadMissing('days.exercises');

        $planned = $plan->days->filter(fn (PlanDay $d) => $d->exercises->isNotEmpty())->count();
        $thisWeek = self::weekStart(Carbon::parse($today));
        $from = $thisWeek->copy()->subWeeks($weeks - 1);
        $lowerBound = ($plan->start_date ?? $plan->created_at)->copy()->startOfDay();

        $finished = Workout::query()
            ->where('user_id', $plan->user_id)
            ->whereIn('plan_day_id', $plan->days->pluck('id'))
            ->whereNotNull('finished_at')
            ->whereBetween('performed_on', [$from->toDateString(), $thisWeek->copy()->addDays(6)->toDateString()])
            ->get(['plan_day_id', 'performed_on']);

        $out = [];
        for ($i = $weeks - 1; $i >= 0; $i--) {
            $start = $thisWeek->copy()->subWeeks($i);
            $end = $start->copy()->addDays(6);

            if ($end->lt($lowerBound)) {
                continue;
            }

            $done = $finished
                ->filter(fn (Workout $w) => $w->performed_on->between($start, $end))
                ->pluck('plan_day_id')->unique()->count();

            $out[] = ['week_start' => $start->toDateString(), 'planned' => $planned, 'done' => min($done, $planned)];
        }

        return $out;
    }

    /** @return array<int, array{finished: ?Workout, open: ?Workout}> keyed by plan_day_id */
    private function workoutsByDay(Plan $plan, Carbon $from, Carbon $to): array
    {
        /** @var Collection<int, Workout> $workouts */
        $workouts = Workout::query()
            ->where('user_id', $plan->user_id)
            ->whereIn('plan_day_id', $plan->days->pluck('id'))
            ->whereBetween('performed_on', [$from->toDateString(), $to->toDateString()])
            ->orderBy('id')
            ->get(['id', 'plan_day_id', 'performed_on', 'finished_at']);

        $map = [];
        foreach ($workouts as $w) {
            $slot = $w->finished_at ? 'finished' : 'open';
            $map[$w->plan_day_id] ??= ['finished' => null, 'open' => null];
            $map[$w->plan_day_id][$slot] = $w; // the latest one wins
        }

        return $map;
    }
}
