<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The customer's Etsy order has been approved (or they are the shop owner). */
class EnsureAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || (! $user->is_admin && ! $user->hasAccess())) {
            abort(403, 'Your account is not unlocked yet.');
        }

        return $next($request);
    }
}
