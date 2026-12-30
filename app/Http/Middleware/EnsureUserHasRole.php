<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $request->is('api/*') || $request->expectsJson()
                ? response()->json(['message' => 'Autentikasi diperlukan. Silakan login terlebih dahulu.'], 401)
                : redirect()->route('login');
        }

        if (! in_array($user->role, $roles, true)) {
            return $request->is('api/*') || $request->expectsJson()
                ? response()->json([
                    'message' => 'Akses ditolak. Peran Anda ('.$user->role.') tidak memiliki izin untuk aksi ini.',
                ], 403)
                : abort(403, 'Akses ditolak untuk peran Anda.');
        }

        return $next($request);
    }
}
