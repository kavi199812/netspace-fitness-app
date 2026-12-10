<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Blocks suspended customers. The app reads `code: suspended` and shows the "account suspended" screen. */
class EnsureActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->is_active) {
            return response()->json([
                'message' => 'Your account has been suspended. Please contact the shop.',
                'code' => 'suspended',
            ], 403);
        }

        return $next($request);
    }
}
