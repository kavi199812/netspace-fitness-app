<?php

namespace App\Http\Controllers;

use App\Mail\AccessRequestSubmitted;
use App\Models\AccessRequest;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class AccessRequestController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate(['etsy_order_id' => ['required', 'string', 'max:40']]);

        $orderId = AccessRequest::normalizeOrderId($request->string('etsy_order_id')->toString());

        if (strlen($orderId) < 8 || strlen($orderId) > 16) {
            throw ValidationException::withMessages([
                'etsy_order_id' => 'Please enter the order number from your Etsy purchase (digits only, 8-16 long).',
            ]);
        }

        $user = $request->user();
        $existing = $user->accessRequest;

        if ($existing?->status === AccessRequest::APPROVED) {
            return response()->json(['message' => 'Your access is already approved.'], 409);
        }

        try {
            // A pending/rejected customer re-uses their single row (typo fixes, re-submits).
            $accessRequest = AccessRequest::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'etsy_order_id' => $orderId,
                    'status' => AccessRequest::PENDING,
                    'admin_note' => null,
                    'reviewed_at' => null,
                    'reviewed_by' => null,
                ],
            );
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'etsy_order_id' => 'This order number has already been used. If you think this is a mistake, please message us on Etsy.',
            ]);
        }

        // A failed notification email must never fail the customer's request.
        if ($adminEmail = config('fitness.admin_email')) {
            rescue(fn () => Mail::to($adminEmail)->send(new AccessRequestSubmitted($accessRequest->load('user'))));
        }

        return response()->json(['user' => $user->fresh()->toSpa()], 201);
    }
}
