<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The books are only for admins flagged with can_access_accounting.
 */
class EnsureCanAccessAccounting
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->can_access_accounting) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return $next($request);
    }
}
