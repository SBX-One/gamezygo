<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserNotBanned
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('api') ?? auth('api')->user() ?? $request->user('sanctum') ?? $request->user();

        if ($user instanceof User && $user->status === 'banned') {
            return response()->json([
                'success' => false,
                'message' => 'Your account has been banned. Please contact support.',
            ], 403);
        }

        return $next($request);
    }
}
