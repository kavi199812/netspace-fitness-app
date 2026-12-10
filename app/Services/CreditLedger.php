<?php

namespace App\Services;

use App\Models\CreditTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only place that changes users.scan_credits. Each change runs in a transaction
 * with the user row locked, and leaves a row in credit_transactions.
 */
class CreditLedger
{
    public function grant(User $user, int $amount, string $reason, array $meta = []): CreditTransaction
    {
        return DB::transaction(function () use ($user, $amount, $reason, $meta) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $locked->scan_credits += $amount;
            $locked->save();

            $user->scan_credits = $locked->scan_credits;

            return CreditTransaction::create([
                'user_id' => $locked->id,
                'amount' => $amount,
                'balance_after' => $locked->scan_credits,
                'reason' => $reason,
                'meta' => $meta ?: null,
            ]);
        });
    }

    /** Admin change of +N or -N. Returns null, changing nothing, if it would take the balance below zero. */
    public function adjust(User $user, int $delta, string $reason, array $meta = []): ?CreditTransaction
    {
        return DB::transaction(function () use ($user, $delta, $reason, $meta) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $new = $locked->scan_credits + $delta;

            return $new < 0 ? null : $this->apply($user, $locked, $new, $reason, $meta);
        });
    }

    /** Admin change to an exact balance. Returns null if the balance already was that. */
    public function setTo(User $user, int $target, string $reason, array $meta = []): ?CreditTransaction
    {
        return DB::transaction(function () use ($user, $target, $reason, $meta) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($locked->scan_credits === $target) {
                $user->scan_credits = $target;

                return null;
            }

            return $this->apply($user, $locked, $target, $reason, $meta);
        });
    }

    private function apply(User $user, User $locked, int $new, string $reason, array $meta): CreditTransaction
    {
        $delta = $new - $locked->scan_credits;
        $locked->scan_credits = $new;
        $locked->save();

        $user->scan_credits = $new;

        return CreditTransaction::create([
            'user_id' => $locked->id,
            'amount' => $delta,
            'balance_after' => $new,
            'reason' => $reason,
            'meta' => $meta ?: null,
        ]);
    }

    /** Returns null (and changes nothing) if the user doesn't have enough credits. */
    public function spend(User $user, int $amount, string $reason, array $meta = []): ?CreditTransaction
    {
        return DB::transaction(function () use ($user, $amount, $reason, $meta) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($locked->scan_credits < $amount) {
                return null;
            }

            $locked->scan_credits -= $amount;
            $locked->save();

            $user->scan_credits = $locked->scan_credits;

            return CreditTransaction::create([
                'user_id' => $locked->id,
                'amount' => -$amount,
                'balance_after' => $locked->scan_credits,
                'reason' => $reason,
                'meta' => $meta ?: null,
            ]);
        });
    }
}
