<?php

namespace App\Services;

use App\Models\AccessRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * "Free access" mode, used while the shop does not ask for an Etsy order ID: a customer is approved
 * straight away and gets the free credits, exactly once. The owner switches it off in
 * Admin > Settings to go back to manual approval.
 */
class OpenAccess
{
    public const NOTE = 'Approved automatically: no order ID was asked for.';

    public const CREDIT_REASON = 'free_signup';

    public function __construct(
        private readonly AppSettings $settings,
        private readonly CreditLedger $ledger,
    ) {}

    public function grantIfOpen(User $user): void
    {
        if ($this->settings->requireOrderId() || $user->is_admin || ! $user->is_active) {
            return;
        }

        if ($this->isDecided(AccessRequest::where('user_id', $user->id)->first())) {
            return; // already approved (credits were given then), or the owner rejected them
        }

        $credits = $this->settings->initialCredits();

        DB::transaction(function () use ($user, $credits) {
            // Lock the customer, then look again: two requests at once must not give the credits twice.
            User::query()->lockForUpdate()->findOrFail($user->id);
            $row = AccessRequest::query()->where('user_id', $user->id)->lockForUpdate()->first();

            if ($this->isDecided($row)) {
                return;
            }

            $row ??= new AccessRequest(['user_id' => $user->id]);
            $row->fill(['status' => AccessRequest::APPROVED, 'admin_note' => self::NOTE, 'reviewed_at' => now()])->save();

            if ($credits > 0) {
                $this->ledger->grant($user, $credits, self::CREDIT_REASON, ['access_request_id' => $row->id]);
            }
        });

        $user->unsetRelation('accessRequest');
    }

    private function isDecided(?AccessRequest $row): bool
    {
        return in_array($row?->status, [AccessRequest::APPROVED, AccessRequest::REJECTED], true);
    }
}
