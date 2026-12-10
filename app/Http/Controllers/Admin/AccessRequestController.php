<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AccessApproved;
use App\Mail\AccessRejected;
use App\Models\AccessRequest;
use App\Services\AppSettings;
use App\Services\CreditLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class AccessRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status', AccessRequest::PENDING);

        $query = AccessRequest::query()->with('user:id,name,email')->latest();

        if (in_array($status, [AccessRequest::PENDING, AccessRequest::APPROVED, AccessRequest::REJECTED], true)) {
            $query->where('status', $status);
        }

        $rows = $query->limit(200)->get()->map(fn (AccessRequest $r) => [
            'id' => $r->id,
            'status' => $r->status,
            'etsy_order_id' => $r->etsy_order_id ?? $r->rejected_order_id,
            'admin_note' => $r->admin_note,
            'submitted_at' => $r->updated_at,
            'reviewed_at' => $r->reviewed_at,
            'user' => ['name' => $r->user->name, 'email' => $r->user->email],
        ]);

        return response()->json(['requests' => $rows]);
    }

    public function approve(Request $request, AccessRequest $accessRequest, CreditLedger $ledger, AppSettings $settings): JsonResponse
    {
        $credits = $settings->initialCredits();

        $approved = DB::transaction(function () use ($request, $accessRequest, $ledger, $credits) {
            $row = AccessRequest::query()->lockForUpdate()->findOrFail($accessRequest->id);

            if ($row->status !== AccessRequest::PENDING) {
                return null;
            }

            $row->update([
                'status' => AccessRequest::APPROVED,
                'reviewed_at' => now(),
                'reviewed_by' => $request->user()->id,
            ]);

            $ledger->grant($row->user, $credits, 'approval_grant', ['access_request_id' => $row->id]);

            return $row;
        });

        if (! $approved) {
            return response()->json(['message' => 'Only pending requests can be approved.'], 409);
        }

        $approved->load('user');
        rescue(fn () => Mail::to($approved->user->email)->send(new AccessApproved($approved, $credits)));

        return response()->json(['ok' => true]);
    }

    public function reject(Request $request, AccessRequest $accessRequest): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $rejected = DB::transaction(function () use ($request, $accessRequest, $data) {
            $row = AccessRequest::query()->lockForUpdate()->findOrFail($accessRequest->id);

            if ($row->status !== AccessRequest::PENDING) {
                return null;
            }

            // Free the order ID so its real owner can still use it.
            $row->update([
                'status' => AccessRequest::REJECTED,
                'rejected_order_id' => $row->etsy_order_id,
                'etsy_order_id' => null,
                'admin_note' => $data['note'] ?? null,
                'reviewed_at' => now(),
                'reviewed_by' => $request->user()->id,
            ]);

            return $row;
        });

        if (! $rejected) {
            return response()->json(['message' => 'Only pending requests can be rejected.'], 409);
        }

        $rejected->load('user');
        rescue(fn () => Mail::to($rejected->user->email)->send(new AccessRejected($rejected)));

        return response()->json(['ok' => true]);
    }
}
