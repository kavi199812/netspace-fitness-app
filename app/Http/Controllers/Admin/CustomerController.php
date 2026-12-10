<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessRequest;
use App\Models\CreditTransaction;
use App\Models\FoodLogEntry;
use App\Models\FoodScan;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workout;
use App\Services\CreditLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The shop owner's view of the customers: find them, suspend them, change their credits. */
class CustomerController extends Controller
{
    public function stats(): JsonResponse
    {
        $customers = fn () => User::query()->where('is_admin', false);

        return response()->json([
            'customers' => $customers()->count(),
            'active' => $customers()->where('is_active', true)->count(),
            'suspended' => $customers()->where('is_active', false)->count(),
            'pending_requests' => AccessRequest::where('status', AccessRequest::PENDING)->count(),
            'scans_30d' => FoodScan::where('created_at', '>=', now()->subDays(30))->count(),
            'credits_outstanding' => (int) $customers()->sum('scan_credits'),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,active,suspended,pending,approved,rejected,none'],
        ]);

        $query = User::query()
            ->where('is_admin', false)
            ->with('accessRequest')
            ->withCount('foodScans')
            ->latest('id');

        if (! empty($data['search'])) {
            $like = '%'.addcslashes($data['search'], '%_\\').'%';
            $query->where(fn (Builder $w) => $w
                ->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhereHas('accessRequest', fn (Builder $r) => $r->where('etsy_order_id', 'like', $like)));
        }

        match ($data['status'] ?? 'all') {
            'active' => $query->where('is_active', true),
            'suspended' => $query->where('is_active', false),
            'none' => $query->whereDoesntHave('accessRequest'),
            'pending', 'approved', 'rejected' => $query->whereHas('accessRequest', fn (Builder $r) => $r->where('status', $data['status'])),
            default => null,
        };

        $page = $query->simplePaginate(20);

        return response()->json([
            'customers' => collect($page->items())->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'is_active' => $u->is_active,
                'access_status' => $u->accessStatus(),
                'scan_credits' => $u->scan_credits,
                'scans_total' => (int) $u->food_scans_count,
                'last_login_at' => $u->last_login_at?->toIso8601String(),
                'created_at' => $u->created_at->toIso8601String(),
            ])->values(),
            'has_more' => $page->hasMorePages(),
        ]);
    }

    public function show(User $customer): JsonResponse
    {
        $this->ensureCustomer($customer);
        $customer->load('accessRequest');
        $request = $customer->accessRequest;

        return response()->json([
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'is_active' => $customer->is_active,
                'scan_credits' => $customer->scan_credits,
                'admin_note' => $customer->admin_note,
                'created_at' => $customer->created_at->toIso8601String(),
                'last_login_at' => $customer->last_login_at?->toIso8601String(),
                'access' => [
                    'status' => $customer->accessStatus(),
                    'etsy_order_id' => $request?->etsy_order_id ?? $request?->rejected_order_id,
                    'reviewed_at' => $request?->reviewed_at?->toIso8601String(),
                ],
                'usage' => [
                    'scans' => FoodScan::where('user_id', $customer->id)->count(),
                    'food_entries' => FoodLogEntry::where('user_id', $customer->id)->count(),
                    'workouts' => Workout::where('user_id', $customer->id)->count(),
                    'plans' => Plan::where('user_id', $customer->id)->count(),
                ],
            ],
            'transactions' => CreditTransaction::where('user_id', $customer->id)->latest('id')->limit(20)->get()
                ->map(fn (CreditTransaction $t) => $this->transaction($t))->values(),
        ]);
    }

    /** Suspend or reactivate, and keep a private note. */
    public function update(Request $request, User $customer): JsonResponse
    {
        $this->ensureCustomer($customer);

        $data = $request->validate([
            'is_active' => ['sometimes', 'boolean'],
            'admin_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        if (array_key_exists('is_active', $data)) {
            $customer->is_active = $data['is_active'];

            if (! $data['is_active']) {
                // Sign them out everywhere right now (their "remember me" cookie stops working too).
                DB::table('sessions')->where('user_id', $customer->id)->delete();
                $customer->setRememberToken(str()->random(60));
            }
        }
        if (array_key_exists('admin_note', $data)) {
            $note = $data['admin_note'] === null ? null : trim($data['admin_note']);
            $customer->admin_note = $note === '' ? null : $note;
        }

        $customer->save();

        return response()->json(['customer' => ['id' => $customer->id, 'is_active' => $customer->is_active, 'admin_note' => $customer->admin_note]]);
    }

    /** Add, remove or set the scan credits. Every change is written to the customer's ledger with who and why. */
    public function credits(Request $request, User $customer, CreditLedger $ledger): JsonResponse
    {
        $this->ensureCustomer($customer);

        $data = $request->validate([
            'mode' => ['required', 'in:add,remove,set'],
            'amount' => ['required', 'integer', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        if ($data['mode'] !== 'set' && $data['amount'] < 1) {
            throw ValidationException::withMessages(['amount' => 'Enter at least 1.']);
        }

        $meta = array_filter(['by_admin' => $request->user()->id, 'note' => trim((string) ($data['note'] ?? '')) ?: null]);
        $amount = (int) $data['amount'];

        $transaction = match ($data['mode']) {
            'add' => $ledger->adjust($customer, $amount, 'admin_adjust', $meta),
            'remove' => $ledger->adjust($customer, -$amount, 'admin_adjust', $meta),
            'set' => $ledger->setTo($customer, $amount, 'admin_adjust', $meta),
        };

        if ($data['mode'] === 'remove' && $transaction === null) {
            throw ValidationException::withMessages(['amount' => "This customer only has {$customer->fresh()->scan_credits} credits."]);
        }

        return response()->json([
            'changed' => $transaction !== null,
            'scan_credits' => $customer->fresh()->scan_credits,
            'transaction' => $transaction ? $this->transaction($transaction) : null,
        ]);
    }

    /** Permanently delete a customer and everything they logged (for a privacy request). Needs their email typed in. */
    public function destroy(Request $request, User $customer): JsonResponse
    {
        $this->ensureCustomer($customer);

        $request->validate(['confirm_email' => ['required', 'string']]);

        if (strcasecmp(trim($request->string('confirm_email')->toString()), $customer->email) !== 0) {
            throw ValidationException::withMessages(['confirm_email' => 'That does not match the customer\'s email.']);
        }

        DB::transaction(function () use ($customer) {
            DB::table('sessions')->where('user_id', $customer->id)->delete();
            $customer->delete(); // their logs, scans, plans and workouts go with them
        });

        return response()->json(['ok' => true]);
    }

    /** The shop owner's own account is never managed here. */
    private function ensureCustomer(User $customer): void
    {
        abort_if($customer->is_admin, 404);
    }

    private function transaction(CreditTransaction $t): array
    {
        return [
            'id' => $t->id,
            'amount' => $t->amount,
            'balance_after' => $t->balance_after,
            'reason' => $t->reason,
            'note' => $t->meta['note'] ?? null,
            'by_admin' => isset($t->meta['by_admin']),
            'created_at' => $t->created_at->toIso8601String(),
        ];
    }
}
